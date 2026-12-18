<?php

use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\Registration;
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
            $cmd = $job[0] === 'register'
                ? [PHP_BINARY, __DIR__.'/register-worker.php', (string) $startAt, $job[1], $job[2], $job[3]]
                : [PHP_BINARY, __DIR__.'/cancel-worker.php', (string) $startAt, $job[1], $job[2], $job[3]];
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
