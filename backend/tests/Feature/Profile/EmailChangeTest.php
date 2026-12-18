<?php

use App\Mail\EmailChangedNoticeMail;
use App\Mail\EmailChangeMail;
use App\Models\AuditLog;
use App\Models\EmailChangeRequest;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
});

function requestChange(User $user, string $email)
{
    return test()->withSession(['reauthenticated_at' => now()->timestamp])->actingAs($user)
        ->postJson('/api/v1/me/email-change', ['email' => $email]);
}

function changeToken(): string
{
    $url = null;
    Mail::assertSent(EmailChangeMail::class, function (EmailChangeMail $mail) use (&$url) {
        $url = $mail->url;

        return true;
    });
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query['token'];
}

function confirmChange(string $token)
{
    return test()->postJson('/api/v1/auth/confirm-email-change', ['token' => $token]);
}

it('keeps the current email until the new address is validated, then switches and notifies the old one', function () {
    Mail::fake();
    $user = User::factory()->create(['email' => 'ancien@example.test', 'email_verified_at' => null]);

    requestChange($user, ' Nouveau@Example.test ')->assertStatus(202);

    expect($user->refresh()->email)->toBe('ancien@example.test');
    Mail::assertSent(EmailChangeMail::class, fn ($mail) => $mail->hasTo('nouveau@example.test'));
    $this->actingAs($user)->getJson('/api/v1/me')->assertJsonPath('data.pending_email', 'nouveau@example.test');

    $token = changeToken();
    confirmChange($token)->assertOk();

    $user->refresh();
    expect($user->email)->toBe('nouveau@example.test')->and($user->email_verified_at)->not->toBeNull();
    Mail::assertQueued(EmailChangedNoticeMail::class, fn ($mail) => $mail->hasTo('ancien@example.test'));
    expect(AuditLog::whereIn('action', ['EMAIL_CHANGE_REQUESTED', 'EMAIL_CHANGED'])->count())->toBe(2);
    expect(json_encode(AuditLog::all()->toArray()))->not->toContain($token);

    confirmChange($token)->assertUnprocessable()->assertJsonPath('code', 'EMAIL_CHANGE_INVALID');
});

it('stores only a hash of the token', function () {
    Mail::fake();
    $user = User::factory()->create();
    requestChange($user, 'nouveau@example.test');
    $token = changeToken();

    expect(EmailChangeRequest::sole()->token_hash)->not->toBe($token)->toHaveLength(64);
});

it('answers identically and sends nothing when the address belongs to another account', function () {
    Mail::fake();
    $user = User::factory()->create();
    $taken = User::factory()->create();

    $free = requestChange($user, 'libre@example.test')->assertStatus(202)->getContent();
    Mail::fake();
    $busy = requestChange($user, $taken->email)->assertStatus(202)->getContent();

    expect($busy)->toBe($free);
    Mail::assertNothingSent();
});

it('rejects the current address and invalid addresses', function () {
    $user = User::factory()->create();
    requestChange($user, $user->email)->assertUnprocessable()->assertJsonValidationErrors('email');
    requestChange($user, 'pas-un-email')->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('invalidates a previous request when a new one is made', function () {
    Mail::fake();
    $user = User::factory()->create();
    requestChange($user, 'un@example.test');
    $first = changeToken();
    Mail::fake();
    requestChange($user, 'deux@example.test');
    $second = changeToken();

    confirmChange($first)->assertUnprocessable();
    confirmChange($second)->assertOk();
    expect($user->refresh()->email)->toBe('deux@example.test');
});

it('refuses expired, unknown tokens and addresses taken in the meantime or inactive accounts', function () {
    Mail::fake();
    $user = User::factory()->create();
    requestChange($user, 'un@example.test');
    $token = changeToken();

    confirmChange('faux')->assertUnprocessable();

    User::factory()->create(['email' => 'un@example.test']);
    confirmChange($token)->assertUnprocessable();
    expect($user->refresh()->email)->not->toBe('un@example.test');

    Mail::fake();
    requestChange($user, 'deux@example.test');
    $second = changeToken();
    $this->travel(25)->hours();
    confirmChange($second)->assertUnprocessable();

    $this->travelBack();
    Mail::fake();
    requestChange($user, 'trois@example.test');
    $third = changeToken();
    $user->update(['status' => 'DISABLED']);
    confirmChange($third)->assertUnprocessable();
});

it('keeps the change when the notification to the old address cannot be queued', function () {
    Mail::fake();
    $user = User::factory()->create();
    requestChange($user, 'nouveau@example.test');
    $token = changeToken();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp'));

    confirmChange($token)->assertOk();
    expect($user->refresh()->email)->toBe('nouveau@example.test');
});

it('does not require a session to confirm but throttles the endpoint', function () {
    foreach (range(1, 10) as $_) {
        confirmChange('faux')->assertUnprocessable();
    }
    confirmChange('faux')->assertStatus(429);
});

it('never lets the same address be claimed by two accounts, even when both confirm', function () {
    Mail::fake();
    $a = User::factory()->create();
    $b = User::factory()->create();
    requestChange($a, 'partage@example.test');
    $tokenA = changeToken();
    Mail::fake();
    requestChange($b, 'partage@example.test');
    $tokenB = changeToken();

    confirmChange($tokenA)->assertOk();
    confirmChange($tokenB)->assertUnprocessable();
    expect(User::where('email', 'partage@example.test')->count())->toBe(1);
});
