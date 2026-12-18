<?php

use App\Jobs\DeliverEmail;
use App\Mail\PasswordResetMail;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\Mail\EmailDelivery;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
});

function requestReset(string $email)
{
    return test()->postJson('/api/v1/auth/forgot-password', ['email' => $email]);
}

function resetToken(): string
{
    $url = null;
    Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use (&$url) {
        $url = $mail->url;

        return true;
    });
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query['token'];
}

function resetPassword(string $email, string $token, string $password = 'nouveau-mot-de-passe-long')
{
    return test()->postJson('/api/v1/auth/reset-password', [
        'email' => $email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password,
    ]);
}

it('answers identically whether or not the account exists and only mails active accounts', function () {
    Mail::fake();
    $active = User::factory()->create();
    $invited = User::factory()->invited()->create();
    $disabled = User::factory()->disabled()->create();

    $bodies = collect([$active->email, $invited->email, $disabled->email, 'inconnu@example.test'])
        ->map(fn ($email) => requestReset($email)->assertStatus(202)->getContent());

    expect($bodies->unique())->toHaveCount(1);
    Mail::assertSent(PasswordResetMail::class, 1);
    Mail::assertSent(PasswordResetMail::class, fn ($mail) => $mail->hasTo($active->email));
});

it('resets the password once and revokes every session of the user', function () {
    Mail::fake();
    $user = User::factory()->create();
    $other = User::factory()->create();
    foreach ([[$user, 's1'], [$user, 's2'], [$other, 's3']] as [$owner, $id]) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
    }

    requestReset($user->email);
    $token = resetToken();

    resetPassword($user->email, $token)->assertOk();

    expect(DB::table('sessions')->pluck('id')->all())->toBe(['s3']);
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'nouveau-mot-de-passe-long'])->assertOk();

    resetPassword($user->email, $token, 'encore-un-autre-mot-de-passe')->assertUnprocessable()->assertJsonPath('code', 'RESET_INVALID');
});

it('refuses invalid, expired and superseded tokens with the same response', function () {
    Mail::fake();
    $user = User::factory()->create();

    requestReset($user->email);
    $first = resetToken();
    $this->travel(61)->seconds();
    Mail::fake();
    requestReset($user->email);
    $second = resetToken();

    $this->travel(2)->hours();
    resetPassword($user->email, $second)->assertUnprocessable()->assertJsonPath('code', 'RESET_INVALID');
    resetPassword($user->email, $first)->assertUnprocessable()->assertJsonPath('code', 'RESET_INVALID');
    resetPassword($user->email, 'faux')->assertUnprocessable()->assertJsonPath('code', 'RESET_INVALID');
    resetPassword('inconnu@example.test', 'faux')->assertUnprocessable()->assertJsonPath('code', 'RESET_INVALID');
});

it('invalidates the previous token when a new reset is requested', function () {
    Mail::fake();
    $user = User::factory()->create();
    requestReset($user->email);
    $first = resetToken();
    $this->travel(61)->seconds();
    Mail::fake();
    requestReset($user->email);
    $second = resetToken();

    resetPassword($user->email, $first)->assertUnprocessable();
    resetPassword($user->email, $second)->assertOk();
});

it('does not reset a disabled account with a token issued while active', function () {
    Mail::fake();
    $user = User::factory()->create();
    requestReset($user->email);
    $token = resetToken();
    $user->update(['status' => 'DISABLED']);

    resetPassword($user->email, $token)->assertUnprocessable();
});

it('enforces 12 characters minimum on reset', function () {
    resetPassword('a@example.test', 'x', 'court')->assertUnprocessable()->assertJsonValidationErrors('password');
});

it('queues an encrypted reset job that is idempotent', function () {
    Queue::fake();
    $user = User::factory()->create();
    requestReset($user->email);
    Queue::assertPushed(DeliverEmail::class, fn ($job) => $job instanceof ShouldBeEncrypted);

    Mail::fake();
    (new DeliverEmail(EmailLog::first()->id, ['user_id' => $user->id, 'token' => 'jeton-inexistant']))->handle(app(EmailDelivery::class));
    Mail::assertNothingSent();
});

it('throttles public reset requests per email and per IP', function () {
    config(['account.throttle.password_reset_per_email_per_minute' => 2]);
    Mail::fake();

    requestReset('a@example.test')->assertStatus(202);
    requestReset('a@example.test')->assertStatus(202);
    requestReset('a@example.test')->assertStatus(429);
    requestReset('b@example.test')->assertStatus(202);
});

it('does not fail the reset request when the mail transport fails', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));
    $user = User::factory()->create();

    requestReset($user->email)->assertStatus(202);
});
