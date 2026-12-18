<?php

use App\Enums\CompetitionStatus;
use App\Models\AuditLog;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\Registration;
use App\Models\Result;
use App\Models\Series;
use App\Models\ShootingRange;
use App\Models\SportSeason;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

// Annulations concurrentes sur MariaDB (REGLES_METIER §7.6) : processus PHP parallèles, hors transaction de test.
uses(TestCase::class);

beforeEach(function () {
    Artisan::call('migrate:fresh');
    $this->manager = User::factory()->manager()->create();
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $competition = Competition::factory()->status(CompetitionStatus::RegistrationsOpen)->create([
        'shooting_range_id' => ShootingRange::factory()->create()->id, 'sport_season_id' => $season->id,
        'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
    ]);
    $link = CompetitionDiscipline::create(['competition_id' => $competition->id, 'discipline_id' => Discipline::factory()->create()->id]);
    $this->series = Series::factory()->create([
        'competition_discipline_id' => $link->id, 'created_by' => $this->manager->id,
        'date' => '2027-03-06', 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 1,
    ]);

    /** @param  list<array{string, string, string, string}>  $jobs  [worker, kind-or-series, uuid, actor_uuid] */
    $this->race = function (array $jobs): array {
        $startAt = microtime(true) + 3.0;
        $processes = [];
        foreach ($jobs as $i => $job) {
            $worker = ['register' => 'register-worker.php', 'change' => 'change-worker.php', 'attendance' => 'attendance-worker.php', 'result' => 'result-worker.php'][$job[0]] ?? 'cancel-worker.php';
            $cmd = [PHP_BINARY, __DIR__.'/'.$worker, (string) $startAt, $job[1], $job[2], $job[3], ...array_slice($job, 4)];
            $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            $processes[$i] = [$process, $pipes];
        }
        $results = [];
        foreach ($processes as $i => [$process, $pipes]) {
            $results[$i] = trim(stream_get_contents($pipes[1]).stream_get_contents($pipes[2]));
            proc_close($process);
        }

        return $results;
    };
});

afterEach(fn () => Artisan::call('migrate:fresh'));

it('cancels a registration only once under simultaneous cancellations', function () {
    $user = User::factory()->create();
    $registration = Registration::factory()->create(['user_id' => $user->id, 'series_id' => $this->series->id]);

    $results = ($this->race)([
        ['cancel', 'registration', $registration->uuid, $user->uuid],
        ['cancel', 'registration', $registration->uuid, $user->uuid],
        ['cancel', 'registration', $registration->uuid, $this->manager->uuid],
    ]);

    $counts = array_count_values($results);
    expect($counts['OK'])->toBe(1)->and($counts['REGISTRATION_ALREADY_CANCELLED'])->toBe(2)
        ->and(Registration::where('status', 'CANCELLED')->count())->toBe(1);
});

it('never exceeds the capacity when a cancellation and registrations race for the same place', function () {
    $holder = User::factory()->create();
    $registration = Registration::factory()->create(['user_id' => $holder->id, 'series_id' => $this->series->id]);
    $others = User::factory()->count(3)->create();

    $results = ($this->race)([
        ['cancel', 'registration', $registration->uuid, $holder->uuid],
        ...$others->map(fn ($u) => ['register', $this->series->uuid, $u->uuid, $u->uuid])->all(),
    ]);

    // Une inscription concurrente peut précéder l'annulation (série pleine) : seule la capacité est garantie.
    $registered = count(array_filter(array_slice($results, 1), fn ($r) => $r === 'OK'));
    expect($results[0])->toBe('OK')
        ->and(Registration::where('series_id', $this->series->id)->where('status', 'CONFIRMED')->count())->toBe($registered)
        ->and($registered)->toBeLessThanOrEqual(1)
        ->and(array_diff(array_slice($results, 1), ['OK', 'REGISTRATION_SERIES_FULL']))->toBe([]);
});

it('leaves no confirmed registration on a series cancelled while competitors register', function () {
    $this->series->update(['capacity' => 5]);
    $users = User::factory()->count(3)->create();

    $results = ($this->race)([
        ['cancel', 'series', $this->series->uuid, $this->manager->uuid],
        ...$users->map(fn ($u) => ['register', $this->series->uuid, $u->uuid, $u->uuid])->all(),
    ]);

    expect($results[0])->toBe('OK')
        ->and(Registration::where('series_id', $this->series->id)->where('status', 'CONFIRMED')->count())->toBe(0)
        ->and(array_diff(array_slice($results, 1), ['OK', 'REGISTRATION_SERIES_CANCELLED']))->toBe([]);
});

it('leaves no confirmed registration when the competition is cancelled while competitors register', function () {
    $this->series->update(['capacity' => 5]);
    $users = User::factory()->count(3)->create();

    $results = ($this->race)([
        ['cancel', 'competition', $this->series->competitionDiscipline->competition->uuid, $this->manager->uuid],
        ...$users->map(fn ($u) => ['register', $this->series->uuid, $u->uuid, $u->uuid])->all(),
    ]);

    expect($results[0])->toBe('OK')
        ->and(Registration::where('status', 'CONFIRMED')->count())->toBe(0)
        ->and(array_diff(array_slice($results, 1), ['OK', 'REGISTRATION_NOT_OPEN', 'REGISTRATION_SERIES_CANCELLED']))->toBe([]);
});

it('lets only one competitor take the last place through series changes', function () {
    $this->series->update(['capacity' => 2]);
    $link = $this->series->competitionDiscipline;
    $target = Series::factory()->create([
        'competition_discipline_id' => $link->id, 'created_by' => $this->manager->id,
        'date' => '2027-03-06', 'start_time' => '11:00', 'end_time' => '12:00', 'capacity' => 1,
    ]);
    $users = User::factory()->count(3)->create();
    $registrations = $users->map(fn ($u) => Registration::factory()->create(['user_id' => $u->id, 'series_id' => $this->series->id]));

    $results = ($this->race)($registrations->map(fn ($r, $i) => ['change', $r->uuid, $target->uuid, $users[$i]->uuid])->all());

    $counts = array_count_values($results);
    expect($counts['OK'])->toBe(1)->and($counts['REGISTRATION_SERIES_FULL'])->toBe(2)
        ->and(Registration::where('series_id', $target->id)->where('status', 'CONFIRMED')->count())->toBe(1)
        ->and(Registration::where('series_id', $this->series->id)->where('status', 'CONFIRMED')->count())->toBe(2);
});

it('serializes concurrent changes of the same competitor so that no overlap results', function () {
    $this->series->update(['capacity' => 5]);
    $link = $this->series->competitionDiscipline;
    $make = fn (string $start, string $end) => Series::factory()->create([
        'competition_discipline_id' => $link->id, 'created_by' => $this->manager->id,
        'date' => '2027-03-06', 'start_time' => $start, 'end_time' => $end, 'capacity' => 5,
    ]);
    $a = $make('13:00', '14:00');
    $b = $make('13:30', '14:30');
    $user = User::factory()->create();
    $r1 = Registration::factory()->create(['user_id' => $user->id, 'series_id' => $this->series->id]);
    $other = $make('15:00', '16:00');
    $r2 = Registration::factory()->create(['user_id' => $user->id, 'series_id' => $other->id]);

    $results = ($this->race)([
        ['change', $r1->uuid, $a->uuid, $user->uuid],
        ['change', $r2->uuid, $b->uuid, $user->uuid],
    ]);

    sort($results);
    expect($results)->toBe(['OK', 'REGISTRATION_OVERLAP'])
        ->and(Registration::where('user_id', $user->id)->where('status', 'CONFIRMED')->count())->toBe(2);
});

it('audits a single attendance change under simultaneous identical updates', function () {
    $this->series->competitionDiscipline->competition->forceFill(['status' => 'REGISTRATIONS_CLOSED'])->save();
    $user = User::factory()->create();
    $registration = Registration::factory()->create(['user_id' => $user->id, 'series_id' => $this->series->id]);

    $results = ($this->race)(array_fill(0, 3, ['attendance', 'registration', $registration->uuid, $this->manager->uuid, 'PRESENT']));

    expect($results)->toBe(['OK', 'OK', 'OK'])
        ->and($registration->refresh()->attendance_status->value)->toBe('PRESENT')
        ->and(AuditLog::where('action', 'ATTENDANCE_UPDATED')->count())->toBe(1);
});

it('keeps attendance and audit consistent when the series is cancelled at the same time', function () {
    $this->series->competitionDiscipline->competition->forceFill(['status' => 'REGISTRATIONS_CLOSED'])->save();
    $user = User::factory()->create();
    $registration = Registration::factory()->create(['user_id' => $user->id, 'series_id' => $this->series->id]);

    $results = ($this->race)([
        ['attendance', 'registration', $registration->uuid, $this->manager->uuid, 'PRESENT'],
        ['cancel', 'series', $this->series->uuid, $this->manager->uuid],
    ]);

    $registration->refresh();
    expect($results[1])->toBe('OK')
        ->and($results[0])->toBeIn(['OK', 'ATTENDANCE_SERIES_CANCELLED', 'ATTENDANCE_REGISTRATION_CANCELLED'])
        ->and(AuditLog::where('action', 'ATTENDANCE_UPDATED')->count())->toBe($results[0] === 'OK' ? 1 : 0)
        ->and($registration->attendance_status->value)->toBe($results[0] === 'OK' ? 'PRESENT' : 'NOT_RECORDED');
});

it('audits a single result under simultaneous identical entries', function () {
    $this->series->competitionDiscipline->competition->forceFill(['status' => 'REGISTRATIONS_CLOSED'])->save();
    $registration = Registration::factory()->create(['user_id' => User::factory()->create()->id, 'series_id' => $this->series->id, 'attendance_status' => 'PRESENT']);

    $results = ($this->race)(array_fill(0, 3, ['result', 'registration', $registration->uuid, $this->manager->uuid, '12.50']));

    expect($results)->toBe(['OK', 'OK', 'OK'])
        ->and(Result::where('registration_id', $registration->id)->count())->toBe(1)
        ->and(AuditLog::where('action', 'RESULT_RECORDED')->count())->toBe(1)
        ->and(AuditLog::where('action', 'RESULT_CORRECTED')->count())->toBe(0);
});

it('never leaves a result on a registration that stops being PRESENT', function () {
    $this->series->competitionDiscipline->competition->forceFill(['status' => 'REGISTRATIONS_CLOSED'])->save();
    $registration = Registration::factory()->create(['user_id' => User::factory()->create()->id, 'series_id' => $this->series->id, 'attendance_status' => 'PRESENT']);

    $results = ($this->race)([
        ['result', 'registration', $registration->uuid, $this->manager->uuid, '10.00'],
        ['attendance', 'registration', $registration->uuid, $this->manager->uuid, 'ABSENT'],
    ]);

    $registration->refresh();
    $hasResult = Result::where('registration_id', $registration->id)->exists();
    if ($results[0] === 'OK') {
        expect($results[1])->toBe('ATTENDANCE_RESULT_EXISTS')->and($registration->attendance_status->value)->toBe('PRESENT')->and($hasResult)->toBeTrue();
    } else {
        expect($results)->toBe(['RESULT_ATTENDANCE_NOT_PRESENT', 'OK'])->and($hasResult)->toBeFalse();
    }
});
