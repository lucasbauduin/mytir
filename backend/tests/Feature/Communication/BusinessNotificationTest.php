<?php

use App\Enums\CompetitionStatus;
use App\Enums\EmailStatus;
use App\Enums\EmailType;
use App\Jobs\DeliverEmail;
use App\Mail\BusinessNotificationMail;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\EmailLog;
use App\Models\Registration;
use App\Models\Series;
use App\Models\ShootingRange;
use App\Models\SportSeason;
use App\Models\User;
use App\Services\Mail\EmailOutbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->manager = User::factory()->manager()->create();
    $this->otherManager = User::factory()->manager()->create();
    $this->competitor = User::factory()->create();
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $this->competition = Competition::factory()->status(CompetitionStatus::RegistrationsOpen)->create([
        'shooting_range_id' => ShootingRange::factory()->create()->id, 'sport_season_id' => $season->id,
        'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
    ]);
    $this->link = CompetitionDiscipline::create(['competition_id' => $this->competition->id, 'discipline_id' => Discipline::factory()->create()->id]);
    $this->series = fn (string $start = '09:00', string $end = '10:00') => Series::factory()->create([
        'competition_discipline_id' => $this->link->id, 'created_by' => $this->manager->id,
        'date' => '2027-03-06', 'start_time' => $start, 'end_time' => $end, 'capacity' => 5,
    ]);
    $this->reg = fn (Series $s, ?User $u = null) => Registration::factory()->create(['user_id' => ($u ?? $this->competitor)->id, 'series_id' => $s->id]);
    $this->notified = fn (string $type) => DB::table('notifications')->where('type', $type)->pluck('notifiable_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    $this->emailed = fn (EmailType $type) => EmailLog::where('type', $type)->orderBy('user_id')->pluck('user_id')->all();
});

it('notifies the competitor registered by sports management, never a self-registration', function () {
    Queue::fake();
    $series = ($this->series)();

    $this->actingAs($this->competitor)->postJson("/api/v1/series/{$series->uuid}/registrations")->assertCreated();
    expect(DB::table('notifications')->count())->toBe(0)->and(EmailLog::count())->toBe(0);

    $other = User::factory()->create();
    $this->actingAs($this->manager)->postJson("/api/v1/series/{$series->uuid}/registrations", ['user_id' => $other->uuid])->assertCreated();

    expect(($this->notified)('REGISTRATION_CREATED_BY_MANAGEMENT'))->toBe([$other->id])
        ->and(($this->emailed)(EmailType::RegistrationCreatedByManagement))->toBe([$other->id])
        ->and(EmailLog::sole()->registration_id)->toBe(Registration::where('user_id', $other->id)->value('id'));
    Queue::assertPushed(DeliverEmail::class, 1);
});

it('notifies every active manager but the author when a competitor cancels', function () {
    User::factory()->manager()->disabled()->create();
    $registration = ($this->reg)(($this->series)());
    $expected = User::where('role', 'SPORTS_MANAGEMENT')->where('status', 'ACTIVE')->orderBy('id')->pluck('id')->all();

    $this->actingAs($this->competitor)->postJson("/api/v1/registrations/{$registration->uuid}/cancel")->assertOk();

    expect($expected)->toContain($this->manager->id, $this->otherManager->id)
        ->and(($this->notified)('REGISTRATION_CANCELLED_BY_COMPETITOR'))->toBe($expected)
        ->and(($this->emailed)(EmailType::RegistrationCancelledByCompetitor))->toBe($expected);
    $body = json_decode(DB::table('notifications')->where('notifiable_id', $this->manager->id)->value('data'), true)['message'];
    expect($body)->toContain($this->competitor->last_name)->toContain($this->competition->name)->toContain('09:00');
});

it('notifies the competitor when management cancels, excluding an inactive account', function () {
    $registration = ($this->reg)(($this->series)());
    $inactive = User::factory()->disabled()->create();
    $inactiveRegistration = ($this->reg)(($this->series)('11:00', '12:00'), $inactive);

    $this->actingAs($this->manager)->postJson("/api/v1/registrations/{$registration->uuid}/cancel")->assertOk();
    $this->actingAs($this->manager)->postJson("/api/v1/registrations/{$inactiveRegistration->uuid}/cancel")->assertOk();

    expect(($this->notified)('REGISTRATION_CANCELLED_BY_MANAGEMENT'))->toBe([$this->competitor->id])
        ->and(($this->emailed)(EmailType::RegistrationCancelledByManagement))->toBe([$this->competitor->id]);
});

it('confirms a series change to the competitor, whoever makes it', function () {
    $from = ($this->series)();
    $to = ($this->series)('11:00', '12:00');
    $registration = ($this->reg)($from);

    $this->actingAs($this->competitor)->postJson("/api/v1/registrations/{$registration->uuid}/change", ['series_id' => $to->uuid])->assertCreated();
    $new = Registration::where('previous_registration_id', $registration->id)->sole();
    $this->actingAs($this->manager)->postJson("/api/v1/registrations/{$new->uuid}/change", ['series_id' => $from->uuid])->assertCreated();

    expect(($this->notified)('REGISTRATION_SERIES_CHANGED'))->toBe([$this->competitor->id, $this->competitor->id])
        ->and(EmailLog::where('type', EmailType::RegistrationSeriesChanged)->count())->toBe(2);
    $messages = DB::table('notifications')->orderBy('created_at')->orderBy('id')->pluck('data')->map(fn ($d) => json_decode($d, true)['message']);
    expect($messages->contains(fn ($m) => str_contains($m, 'La gestion sportive a changé votre série')))->toBeTrue()
        ->and($messages->contains(fn ($m) => str_contains($m, 'Votre changement de série est confirmé')))->toBeTrue();
});

it('notifies each registrant of a cancelled series once, active accounts only', function () {
    $series = ($this->series)();
    $second = User::factory()->create();
    $inactive = User::factory()->disabled()->create();
    ($this->reg)($series);
    ($this->reg)($series, $second);
    ($this->reg)($series, $inactive);

    $this->actingAs($this->manager)->postJson("/api/v1/series/{$series->uuid}/cancel")->assertOk();

    expect(($this->notified)('SERIES_CANCELLED'))->toBe([$this->competitor->id, $second->id])
        ->and(($this->emailed)(EmailType::SeriesCancelled))->toBe([$this->competitor->id, $second->id]);
});

it('sends one message per competitor when a competition is cancelled', function () {
    $second = User::factory()->create();
    ($this->reg)(($this->series)());
    ($this->reg)(($this->series)('11:00', '12:00'));
    ($this->reg)(($this->series)('13:00', '14:00'), $second);

    $this->actingAs($this->manager)->postJson("/api/v1/competitions/{$this->competition->uuid}/status", ['status' => 'CANCELLED'])->assertOk();

    expect(($this->notified)('COMPETITION_CANCELLED'))->toBe([$this->competitor->id, $second->id])
        ->and(($this->emailed)(EmailType::CompetitionCancelled))->toBe([$this->competitor->id, $second->id])
        ->and(DB::table('notifications')->where('type', 'SERIES_CANCELLED')->count())->toBe(0);
    $message = json_decode(DB::table('notifications')->where('notifiable_id', $this->competitor->id)->value('data'), true)['message'];
    expect($message)->toContain('09:00')->toContain('11:00');
});

it('notifies active managers but the author once when a competitor is deactivated', function () {
    User::factory()->manager()->disabled()->create();
    $series = ($this->series)();
    $series->forceFill(['date' => now()->addMonth()->toDateString()])->save();
    ($this->reg)($series);
    $this->competition->forceFill(['start_date' => now()->addMonth()->toDateString(), 'end_date' => now()->addMonth()->toDateString()])->save();

    $expected = User::where('role', 'SPORTS_MANAGEMENT')->where('status', 'ACTIVE')->where('id', '!=', $this->manager->id)->orderBy('id')->pluck('id')->all();

    $this->actingAs($this->manager)->postJson("/api/v1/users/{$this->competitor->uuid}/deactivate")->assertOk();

    expect($expected)->toContain($this->otherManager->id)
        ->and(($this->notified)('COMPETITOR_DEACTIVATED'))->toBe($expected)
        ->and(($this->emailed)(EmailType::CompetitorDeactivated))->toBe($expected)
        ->and(EmailLog::first()->cancelled_count)->toBe(1)
        ->and(DB::table('notifications')->where('notifiable_id', $this->competitor->id)->count())->toBe(0);
});

it('never rolls back the business operation when notifying or mailing fails', function () {
    $this->mock(EmailOutbox::class, fn ($mock) => $mock->shouldReceive('enqueue')->andThrow(new RuntimeException('boom')));
    $registration = ($this->reg)(($this->series)());

    $this->actingAs($this->competitor)->postJson("/api/v1/registrations/{$registration->uuid}/cancel")->assertOk();

    expect($registration->fresh()->status->value)->toBe('CANCELLED')
        ->and(DB::table('notifications')->count())->toBe(0);
});

it('renders the predefined email and refuses it once the recipient is inactive', function () {
    Mail::fake();
    $registration = ($this->reg)(($this->series)());

    $this->actingAs($this->manager)->postJson("/api/v1/registrations/{$registration->uuid}/cancel")->assertOk();

    Mail::assertSent(BusinessNotificationMail::class, function (BusinessNotificationMail $mail) {
        return $mail->hasTo($this->competitor->email) && str_contains($mail->render(), '/mes-inscriptions');
    });
    expect(EmailLog::sole()->status)->toBe(EmailStatus::Sent);

    $registration2 = ($this->reg)(($this->series)('11:00', '12:00'));
    $this->competitor->forceFill(['status' => 'DISABLED'])->save();
    Mail::fake();
    $this->actingAs($this->manager)->postJson("/api/v1/registrations/{$registration2->uuid}/cancel")->assertOk();
    Mail::assertNothingSent();
});

it('retries a failed business email from its references, without duplicate, unless the recipient is inactive', function () {
    $registration = ($this->reg)(($this->series)());
    $this->actingAs($this->manager)->postJson("/api/v1/registrations/{$registration->uuid}/cancel")->assertOk();
    $log = EmailLog::sole();
    $log->forceFill(['status' => EmailStatus::Failed])->save();
    Queue::fake();

    $this->actingAs($this->manager)->postJson("/api/v1/email-logs/{$log->uuid}/retry")->assertOk()->assertJsonPath('data.status', 'PENDING');
    expect(EmailLog::count())->toBe(1);
    Queue::assertPushed(DeliverEmail::class, 1);

    $log->forceFill(['status' => EmailStatus::Failed])->save();
    $this->competitor->forceFill(['status' => 'DISABLED'])->save();
    $this->actingAs($this->manager)->postJson("/api/v1/email-logs/{$log->uuid}/retry")->assertUnprocessable();
});
