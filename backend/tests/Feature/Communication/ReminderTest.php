<?php

use App\Enums\CompetitionStatus;
use App\Enums\EmailType;
use App\Enums\ReminderType;
use App\Jobs\DeliverEmail;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\EmailLog;
use App\Models\Registration;
use App\Models\Series;
use App\Models\ShootingRange;
use App\Models\SportSeason;
use App\Models\User;
use App\Services\Reminder\ReminderDispatcher;
use App\Services\Reminder\ReminderSchedule;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->manager = User::factory()->manager()->create();
    $this->competitor = User::factory()->create();
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $this->competition = Competition::factory()->status(CompetitionStatus::RegistrationsOpen)->create([
        'shooting_range_id' => ShootingRange::factory()->create()->id, 'sport_season_id' => $season->id,
        'start_date' => '2027-03-01', 'end_date' => '2027-03-31',
    ]);
    $this->link = CompetitionDiscipline::create(['competition_id' => $this->competition->id, 'discipline_id' => Discipline::factory()->create()->id]);
    $this->series = fn (string $date = '2027-03-10', string $start = '14:00', string $end = '15:00') => Series::factory()->create([
        'competition_discipline_id' => $this->link->id, 'created_by' => $this->manager->id,
        'date' => $date, 'start_time' => $start, 'end_time' => $end, 'capacity' => 5,
    ]);
    // Inscription créée à une date donnée (Paris), avant l'exécution du scheduler.
    $this->reg = function (Series $s, string $createdAt = '2027-02-01 10:00', ?User $u = null) {
        $r = Registration::factory()->create(['user_id' => ($u ?? $this->competitor)->id, 'series_id' => $s->id]);
        DB::table('registrations')->where('id', $r->id)->update(['created_at' => Carbon::parse($createdAt, 'Europe/Paris')->utc()]);

        return $r->fresh();
    };
    $this->run = function (string $now) {
        Carbon::setTestNow(Carbon::parse($now, 'Europe/Paris'));

        return app(ReminderDispatcher::class)->dispatchDue();
    };
    $this->types = fn () => DB::table('reminder_deliveries')->orderBy('id')->pluck('type')->all();
});

afterEach(fn () => Carbon::setTestNow());

it('computes the three due dates in Europe/Paris', function () {
    $schedule = app(ReminderSchedule::class);
    $series = ($this->series)('2027-03-10', '14:00');

    expect($schedule->dueAt($series, ReminderType::SevenDays)->format('Y-m-d H:i'))->toBe('2027-03-03 14:00')
        ->and($schedule->dueAt($series, ReminderType::FortyEightHours)->format('Y-m-d H:i'))->toBe('2027-03-08 14:00')
        ->and($schedule->dueAt($series, ReminderType::EveningBefore)->format('Y-m-d H:i'))->toBe('2027-03-09 18:00');
});

it('sends each reminder once per type with a notification and an e-mail', function () {
    $registration = ($this->reg)(($this->series)());

    expect(($this->run)('2027-03-03 14:00'))->toBe(1)
        ->and(($this->run)('2027-03-03 14:01'))->toBe(0)
        ->and(($this->run)('2027-03-08 14:00'))->toBe(1)
        ->and(($this->run)('2027-03-09 18:30'))->toBe(1)
        ->and(($this->run)('2027-03-09 18:31'))->toBe(0)
        ->and(($this->types)())->toBe(['SEVEN_DAYS', 'FORTY_EIGHT_HOURS', 'EVENING_BEFORE']);

    expect(DB::table('notifications')->where('notifiable_id', $this->competitor->id)->pluck('type')->all())
        ->toBe(['REMINDER_7_DAYS', 'REMINDER_48_HOURS', 'REMINDER_EVENING_BEFORE'])
        ->and(EmailLog::where('registration_id', $registration->id)->orderBy('id')->get()->pluck('type')->map->value->all())
        ->toBe(['REMINDER_7_DAYS', 'REMINDER_48_HOURS', 'REMINDER_EVENING_BEFORE']);
    Queue::assertPushed(DeliverEmail::class, 3);
    $body = json_decode(DB::table('notifications')->latest('created_at')->value('data'), true);
    expect($body['message'])->toContain($this->competition->name)->toContain('14:00')->and($body['link'])->toBe('/mes-inscriptions');
});

it('never duplicates on repeated runs', function () {
    ($this->reg)(($this->series)());

    foreach (range(0, 5) as $i) {
        ($this->run)('2027-03-03 14:0'.$i);
    }

    expect(DB::table('reminder_deliveries')->count())->toBe(1)->and(EmailLog::count())->toBe(1);
});

it('catches up within the tolerance window and not beyond', function () {
    ($this->reg)(($this->series)());

    expect(($this->run)('2027-03-03 19:59'))->toBe(1);
    DB::table('reminder_deliveries')->delete();
    DB::table('notifications')->delete();
    expect(($this->run)('2027-03-03 20:00'))->toBe(0);
});

it('does not send retroactive reminders for a registration created after the due date', function () {
    ($this->reg)(($this->series)(), '2027-03-05 09:00');

    expect(($this->run)('2027-03-05 09:05'))->toBe(0)
        ->and(($this->run)('2027-03-08 14:00'))->toBe(1)
        ->and(($this->types)())->toBe(['FORTY_EIGHT_HOURS']);
});

it('skips cancelled registrations, cancelled series, inactive accounts and non running competitions', function () {
    $series = ($this->series)();
    $registration = ($this->reg)($series);
    DB::table('registrations')->where('id', $registration->id)->update(['status' => 'CANCELLED']);
    expect(($this->run)('2027-03-03 14:00'))->toBe(0);
    DB::table('registrations')->where('id', $registration->id)->update(['status' => 'CONFIRMED']);

    DB::table('series')->where('id', $series->id)->update(['is_cancelled' => true]);
    expect(($this->run)('2027-03-03 14:00'))->toBe(0);
    DB::table('series')->where('id', $series->id)->update(['is_cancelled' => false]);

    foreach (['CANCELLED', 'FINISHED', 'DRAFT'] as $status) {
        DB::table('competitions')->where('id', $this->competition->id)->update(['status' => $status]);
        expect(($this->run)('2027-03-03 14:00'))->toBe(0);
    }
    DB::table('competitions')->where('id', $this->competition->id)->update(['status' => 'REGISTRATIONS_OPEN']);

    DB::table('users')->where('id', $this->competitor->id)->update(['status' => 'DISABLED']);
    expect(($this->run)('2027-03-03 14:00'))->toBe(0)->and(DB::table('reminder_deliveries')->count())->toBe(0);

    DB::table('users')->where('id', $this->competitor->id)->update(['status' => 'ACTIVE']);
    expect(($this->run)('2027-03-03 14:00'))->toBe(1);
});

it('does not remind once the series has started', function () {
    ($this->reg)(($this->series)('2027-03-10', '14:00'));

    expect(($this->run)('2027-03-10 14:00'))->toBe(0);
});

it('reminds the new series after a series change and never the old one', function () {
    $old = ($this->series)('2027-03-10', '14:00', '15:00');
    $new = ($this->series)('2027-03-12', '14:00', '15:00');
    $registration = ($this->reg)($old);
    DB::table('registrations')->where('id', $registration->id)->update(['status' => 'CANCELLED']);
    ($this->reg)($new);

    expect(($this->run)('2027-03-03 14:00'))->toBe(0)
        ->and(($this->run)('2027-03-05 14:00'))->toBe(1)
        ->and(DB::table('reminder_deliveries')->value('series_id'))->toBe($new->id);
});

it('does not duplicate when the competitor re-registers to the same series', function () {
    $series = ($this->series)();
    $first = ($this->reg)($series);
    expect(($this->run)('2027-03-03 14:00'))->toBe(1);
    DB::table('registrations')->where('id', $first->id)->update(['status' => 'CANCELLED', 'cancelled_at' => now()]);
    DB::table('registrations')->where('id', $first->id)->update(['cancelled_at' => now()]);
    // Une nouvelle inscription active ne peut coexister qu'après l'annulation (index unique partiel).
    ($this->reg)($series, '2027-02-01 10:00');

    expect(($this->run)('2027-03-03 14:30'))->toBe(0)->and(DB::table('reminder_deliveries')->count())->toBe(1);
});

it('handles midnight series: the evening reminder is the day before at 18:00', function () {
    ($this->reg)(($this->series)('2027-03-10', '00:00', '01:00'));

    expect(($this->run)('2027-03-09 18:00'))->toBe(1)->and(($this->types)())->toBe(['EVENING_BEFORE']);
});

it('keeps local wall-clock times across the spring DST change', function () {
    $schedule = app(ReminderSchedule::class);
    // Bascule le 28/03/2027 à 02:00 → 03:00 : 48 h écoulées = 47 h locales de moins.
    $series = ($this->series)('2027-03-29', '10:00', '11:00');

    expect($schedule->dueAt($series, ReminderType::SevenDays)->format('Y-m-d H:i'))->toBe('2027-03-22 10:00')
        ->and($schedule->dueAt($series, ReminderType::FortyEightHours)->format('Y-m-d H:i'))->toBe('2027-03-27 09:00')
        ->and($schedule->dueAt($series, ReminderType::EveningBefore)->format('Y-m-d H:i'))->toBe('2027-03-28 18:00');
});

it('keeps local wall-clock times across the autumn DST change', function () {
    $schedule = app(ReminderSchedule::class);
    // Bascule le 31/10/2027 à 03:00 → 02:00 : 48 h écoulées = 49 h locales de moins.
    $series = ($this->series)('2027-11-01', '10:00', '11:00');

    expect($schedule->dueAt($series, ReminderType::SevenDays)->format('Y-m-d H:i'))->toBe('2027-10-25 10:00')
        ->and($schedule->dueAt($series, ReminderType::FortyEightHours)->format('Y-m-d H:i'))->toBe('2027-10-30 11:00')
        ->and($schedule->dueAt($series, ReminderType::EveningBefore)->format('Y-m-d H:i'))->toBe('2027-10-31 18:00');
});

it('runs through the artisan command and is scheduled every minute', function () {
    ($this->reg)(($this->series)());
    Carbon::setTestNow(Carbon::parse('2027-03-03 14:00', 'Europe/Paris'));

    $this->artisan('reminders:send')->expectsOutput('1 rappel(s) créé(s).')->assertSuccessful();

    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'reminders:send'));
    expect($event)->not->toBeNull()->and($event->expression)->toBe('* * * * *')->and($event->withoutOverlapping)->toBeTrue();
});

it('refuses to retry a failed reminder e-mail once the registration is cancelled', function () {
    $registration = ($this->reg)(($this->series)());
    ($this->run)('2027-03-03 14:00');
    $log = EmailLog::where('type', EmailType::Reminder7Days)->sole();
    DB::table('email_logs')->where('id', $log->id)->update(['status' => 'FAILED']);
    DB::table('registrations')->where('id', $registration->id)->update(['status' => 'CANCELLED']);

    $this->withHeaders(['Referer' => 'http://localhost'])->actingAs($this->manager)
        ->postJson("/api/v1/email-logs/{$log->uuid}/retry")->assertStatus(422)->assertJsonPath('code', 'EMAIL_RETRY_UNAVAILABLE');
});
