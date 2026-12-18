<?php

use App\Enums\EmailStatus;
use App\Enums\EmailType;
use App\Exceptions\ImmutableRecordException;
use App\Jobs\DeliverEmail;
use App\Mail\InvitationMail;
use App\Models\AuditLog;
use App\Models\EmailLog;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Mail\EmailDelivery;
use App\Services\Mail\EmailOutbox;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
});

function failedInvitationLog(): array
{
    $user = User::factory()->invited()->create();
    $invitation = UserInvitation::create(['user_id' => $user->id, 'token_hash' => 'h', 'created_by' => $user->id, 'expires_at' => now()->addDay()]);
    $log = EmailLog::create([
        'user_id' => $user->id, 'recipient' => $user->email, 'subject' => EmailType::Invitation->subject(),
        'type' => EmailType::Invitation, 'status' => EmailStatus::Pending, 'attempt_count' => 0,
    ]);

    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('smtp down https://user:secret@smtp.example/x'));
    $job = new DeliverEmail($log->id, ['invitation_id' => $invitation->id, 'token' => 'tok'], 1);
    try {
        $job->handle(app(EmailDelivery::class));
    } catch (RuntimeException) {
    }

    return [$user, $invitation, $log->refresh()];
}

it('derives status and attempt count from attempts and hides secrets', function () {
    [, , $log] = failedInvitationLog();

    expect($log->status)->toBe(EmailStatus::Failed)->and($log->attempt_count)->toBe(1)
        ->and($log->attempts)->toHaveCount(1)
        ->and($log->error_message)->toContain('smtp down')->not->toContain('secret')->not->toContain('https://');
});

it('is replayable: a SENT email is never sent twice', function () {
    $user = User::factory()->invited()->create();
    $invitation = UserInvitation::create(['user_id' => $user->id, 'token_hash' => 'h', 'created_by' => $user->id, 'expires_at' => now()->addDay()]);
    $log = EmailLog::create(['user_id' => $user->id, 'recipient' => $user->email, 'subject' => 's', 'type' => EmailType::Invitation, 'status' => EmailStatus::Pending, 'attempt_count' => 0]);
    $job = new DeliverEmail($log->id, ['invitation_id' => $invitation->id, 'token' => 't']);

    Mail::fake();
    $job->handle(app(EmailDelivery::class));
    $job->handle(app(EmailDelivery::class));

    Mail::assertSent(InvitationMail::class, 1);
    expect($log->refresh()->status)->toBe(EmailStatus::Sent)->and($log->attempt_count)->toBe(1)->and($log->sent_at)->not->toBeNull();
});

it('does not fail the business operation when the queue is unavailable', function () {
    Queue::shouldReceive('push')->andThrow(new RuntimeException('queue down'));
    $log = app(EmailOutbox::class)->enqueue(EmailType::PasswordReset, 'a@example.test', null, ['user_id' => 1, 'token' => 't']);

    expect($log->refresh()->status)->toBe(EmailStatus::Failed)->and($log->attempts)->toHaveCount(1);
});

it('lets sports management list and read the journal, and refuses competitors', function () {
    [, , $log] = failedInvitationLog();
    $manager = User::factory()->manager()->create();

    $this->actingAs($manager)->getJson('/api/v1/email-logs?status=FAILED')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'FAILED')->assertJsonPath('data.0.attempt_count', 1);
    $this->actingAs($manager)->getJson('/api/v1/email-logs/'.$log->uuid)->assertOk()->assertJsonCount(1, 'data.attempts');
    $this->actingAs($manager)->getJson('/api/v1/email-logs?status=BAD')->assertUnprocessable();

    $competitor = User::factory()->create();
    $this->actingAs($competitor)->getJson('/api/v1/email-logs')->assertForbidden();
    $this->actingAs($competitor)->getJson('/api/v1/email-logs/'.$log->uuid)->assertForbidden();
    $this->actingAs($competitor)->postJson('/api/v1/email-logs/'.$log->uuid.'/retry')->assertForbidden();
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/email-logs')->assertUnauthorized();
});

it('retries a FAILED email on the same log with a fresh token, audited, without duplicate', function () {
    [$user, $invitation, $log] = failedInvitationLog();
    config(['queue.default' => 'database']);
    $manager = User::factory()->manager()->create();

    $this->actingAs($manager)->postJson('/api/v1/email-logs/'.$log->uuid.'/retry')
        ->assertOk()->assertJsonPath('data.status', 'PENDING');

    expect(EmailLog::count())->toBe(1)
        ->and(UserInvitation::count())->toBe(2)
        ->and($invitation->refresh()->expires_at->isPast())->toBeTrue()
        ->and(AuditLog::where('action', 'EMAIL_RETRIED')->where('entity_id', $log->uuid)->where('actor_id', $manager->id)->count())->toBe(1);

    $this->actingAs($manager)->postJson('/api/v1/email-logs/'.$log->uuid.'/retry')
        ->assertUnprocessable()->assertJsonPath('code', 'EMAIL_NOT_RETRYABLE');
});

it('delivers the retry as a new attempt on the same log', function () {
    [, , $log] = failedInvitationLog();
    $manager = User::factory()->manager()->create();
    Queue::fake();

    $this->actingAs($manager)->postJson('/api/v1/email-logs/'.$log->uuid.'/retry')->assertOk();
    Queue::assertPushed(DeliverEmail::class, 1);

    app()->forgetInstance('mail.manager');
    Mail::clearResolvedInstances();
    Mail::fake();
    Queue::assertPushed(DeliverEmail::class, function (DeliverEmail $job) {
        $job->handle(app(EmailDelivery::class));

        return true;
    });

    Mail::assertSent(InvitationMail::class, 1);
    $log->refresh();
    expect($log->status)->toBe(EmailStatus::Sent)->and($log->attempt_count)->toBe(2)->and($log->attempts->pluck('status')->all())->toBe(['FAILED', 'SENT']);
});

it('refuses to retry SENT and PENDING emails', function () {
    $manager = User::factory()->manager()->create();
    foreach ([EmailStatus::Sent, EmailStatus::Pending] as $status) {
        $log = EmailLog::create(['recipient' => 'a@example.test', 'subject' => 's', 'type' => EmailType::PasswordReset, 'status' => $status, 'attempt_count' => 1]);
        $this->actingAs($manager)->postJson('/api/v1/email-logs/'.$log->uuid.'/retry')
            ->assertUnprocessable()->assertJsonPath('code', 'EMAIL_NOT_RETRYABLE');
    }
});

it('refuses a retry whose original request is no longer applicable', function () {
    [$user, , $log] = failedInvitationLog();
    $user->update(['status' => 'ACTIVE']);

    $this->actingAs(User::factory()->manager()->create())->postJson('/api/v1/email-logs/'.$log->uuid.'/retry')
        ->assertUnprocessable()->assertJsonPath('code', 'EMAIL_RETRY_UNAVAILABLE');
    expect($log->refresh()->status)->toBe(EmailStatus::Failed);
});

it('keeps email attempts immutable', function () {
    [, , $log] = failedInvitationLog();

    expect(fn () => $log->attempts()->first()->delete())->toThrow(ImmutableRecordException::class);
});
