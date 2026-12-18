<?php

use App\Enums\UserStatus;
use App\Jobs\DeliverEmail;
use App\Mail\InvitationMail;
use App\Models\AuditLog;
use App\Models\EmailLog;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Account\InvitationToken;
use App\Services\Mail\EmailDelivery;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
});

function competitorPayload(array $overrides = []): array
{
    return array_merge([
        'last_name' => 'Durand', 'first_name' => 'Alice', 'email' => 'Alice@Example.test',
        'role' => 'COMPETITOR', 'license_number' => '12345678', 'birth_date' => '1990-05-04', 'sex' => 'F',
    ], $overrides);
}

/** Capture le jeton en clair tel qu'envoyé par e-mail. */
function invitedToken(): string
{
    $url = null;
    Mail::assertSent(InvitationMail::class, function (InvitationMail $mail) use (&$url) {
        $url = $mail->url;

        return true;
    });
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query['token'];
}

it('lets a manager invite a competitor and sends a queued French email', function () {
    Mail::fake();
    $manager = User::factory()->manager()->create();

    $this->actingAs($manager)->postJson('/api/v1/invitations', competitorPayload())
        ->assertCreated()
        ->assertJsonPath('data.email', 'alice@example.test')
        ->assertJsonPath('data.status', 'INVITED')
        ->assertJsonMissingPath('data.password');

    $user = User::where('email', 'alice@example.test')->first();
    expect($user->password)->toBeNull()->and($user->status)->toBe(UserStatus::Invited);

    $token = invitedToken();
    $invitation = UserInvitation::first();
    expect($invitation->token_hash)->toBe(InvitationToken::hash($token))->not->toBe($token)
        ->and($invitation->created_by)->toBe($manager->id)
        ->and((int) round(now()->diffInHours($invitation->expires_at, true)))->toBe(168);

    Mail::assertSent(InvitationMail::class, fn ($mail) => $mail->hasTo('alice@example.test')
        && $mail->hasReplyTo(config('mail.reply_to.address'))
        && $mail->envelope()->subject === 'Invitation à rejoindre MyTir');
});

it('lets a manager invite another manager without sporting data', function () {
    Mail::fake();

    $this->actingAs(User::factory()->manager()->create())
        ->postJson('/api/v1/invitations', ['last_name' => 'Martin', 'first_name' => 'Paul', 'email' => 'paul@example.test', 'role' => 'SPORTS_MANAGEMENT'])
        ->assertCreated()->assertJsonPath('data.role', 'SPORTS_MANAGEMENT');
});

it('requires license, birth date and sex for a competitor only', function (string $field) {
    $this->actingAs(User::factory()->manager()->create())
        ->postJson('/api/v1/invitations', competitorPayload([$field => null]))
        ->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(User::where('email', 'alice@example.test')->exists())->toBeFalse();
})->with(['license_number', 'birth_date', 'sex']);

it('rejects invalid role, sex, future birth date and email', function () {
    $this->actingAs(User::factory()->manager()->create())
        ->postJson('/api/v1/invitations', competitorPayload(['role' => 'ADMIN', 'email' => 'pas-un-email']))
        ->assertJsonValidationErrors(['role', 'email']);
    $this->postJson('/api/v1/invitations', competitorPayload(['sex' => 'X', 'birth_date' => now()->addDay()->toDateString()]))
        ->assertJsonValidationErrors(['sex', 'birth_date']);
});

it('forbids a competitor from inviting and requires authentication', function () {
    Mail::fake();
    $this->postJson('/api/v1/invitations', competitorPayload())->assertUnauthorized();
    $this->actingAs(User::factory()->create())->postJson('/api/v1/invitations', competitorPayload())->assertForbidden();

    expect(User::where('email', 'alice@example.test')->exists())->toBeFalse();
    Mail::assertNothingSent();
});

it('refuses an email already used by an active or disabled account', function (string $state) {
    Mail::fake();
    User::factory()->{$state}()->create(['email' => 'alice@example.test']);

    $this->actingAs(User::factory()->manager()->create())
        ->postJson('/api/v1/invitations', competitorPayload())
        ->assertUnprocessable()->assertJsonValidationErrors('email');

    expect(UserInvitation::count())->toBe(0);
})->with(['disabled', 'manager']);

it('re-invites an INVITED account: reuses it and invalidates previous tokens', function () {
    Mail::fake();
    $manager = User::factory()->manager()->create();

    $this->actingAs($manager)->postJson('/api/v1/invitations', competitorPayload())->assertCreated();
    $first = invitedToken();
    Mail::fake();
    $this->postJson('/api/v1/invitations', competitorPayload(['first_name' => 'Alicia']))->assertCreated();
    $second = invitedToken();

    expect(User::where('email', 'alice@example.test')->count())->toBe(1)
        ->and(User::first()->where('email', 'alice@example.test')->first()->first_name)->toBe('Alicia')
        ->and($second)->not->toBe($first)
        ->and(UserInvitation::count())->toBe(2);

    $this->postJson('/api/v1/auth/activate', ['token' => $first, 'password' => 'un-mot-de-passe-long', 'password_confirmation' => 'un-mot-de-passe-long'])
        ->assertUnprocessable()->assertJsonPath('code', 'INVITATION_EXPIRED');
    $this->postJson('/api/v1/auth/activate', ['token' => $second, 'password' => 'un-mot-de-passe-long', 'password_confirmation' => 'un-mot-de-passe-long'])
        ->assertOk();
});

it('audits invitations without any token', function () {
    Mail::fake();
    $this->actingAs(User::factory()->manager()->create())->postJson('/api/v1/invitations', competitorPayload())->assertCreated();
    $token = invitedToken();

    $log = AuditLog::where('action', 'USER_INVITED')->first();
    expect($log)->not->toBeNull()->and(json_encode($log->toArray()))->not->toContain($token)->not->toContain(InvitationToken::hash($token));
});

it('queues the invitation job with an encrypted payload and skips stale invitations', function () {
    Queue::fake();
    $this->actingAs(User::factory()->manager()->create())->postJson('/api/v1/invitations', competitorPayload())->assertCreated();

    Queue::assertPushed(DeliverEmail::class, fn ($job) => $job instanceof ShouldBeEncrypted);

    $payload = ['invitation_id' => UserInvitation::first()->id, 'token' => 'x'];
    $log = EmailLog::first();

    Mail::fake();
    UserInvitation::first()->update(['expires_at' => now()->subMinute()]);
    (new DeliverEmail($log->id, $payload))->handle(app(EmailDelivery::class));
    Mail::assertNothingSent();
    expect($log->refresh()->status->value)->toBe('FAILED');

    UserInvitation::first()->update(['expires_at' => now()->addDay()]);
    $log->update(['status' => 'PENDING']);
    (new DeliverEmail($log->id, $payload))->handle(app(EmailDelivery::class));
    Mail::assertSent(InvitationMail::class, 1);
});

it('survives a mail transport failure and traces the failed attempt', function () {
    config(['queue.default' => 'database']);
    $this->actingAs(User::factory()->manager()->create())
        ->postJson('/api/v1/invitations', competitorPayload())->assertCreated();

    expect(UserInvitation::count())->toBe(1)->and(User::where('email', 'alice@example.test')->exists())->toBeTrue();

    $log = EmailLog::first();
    expect($log->status->value)->toBe('PENDING')->and($log->attempt_count)->toBe(0);

    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));
    $job = new DeliverEmail($log->id, ['invitation_id' => UserInvitation::first()->id, 'token' => 'x']);
    expect(fn () => $job->handle(app(EmailDelivery::class)))->toThrow(RuntimeException::class);

    $log->refresh();
    expect($log->attempt_count)->toBe(1)->and($log->attempts)->toHaveCount(1)
        ->and($log->attempts[0]->failure_reason)->toContain('smtp down');
});
