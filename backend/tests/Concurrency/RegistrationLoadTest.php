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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Test de charge ciblé (Phase 11) : dizaines de processus PHP réels sur MariaDB qui s'inscrivent en même temps.
// Seuls des invariants sont vérifiés (jamais l'ordre d'arrivée) pour rester déterministe.
uses(TestCase::class);

const LOAD_ALLOWED_REFUSALS = ['REGISTRATION_SERIES_FULL', 'REGISTRATION_DUPLICATE', 'REGISTRATION_OVERLAP'];

beforeEach(function () {
    Artisan::call('migrate:fresh');
    $manager = User::factory()->manager()->create();
    $competition = Competition::factory()->status(CompetitionStatus::RegistrationsOpen)->create([
        'shooting_range_id' => ShootingRange::factory()->create()->id,
        'sport_season_id' => SportSeason::factory()->between('2026-09-01', '2027-08-31')->create()->id,
        'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
    ]);
    $this->makeSeries = function (int $capacity, string $start, string $end) use ($competition, $manager) {
        $link = CompetitionDiscipline::create(['competition_id' => $competition->id, 'discipline_id' => Discipline::factory()->create()->id]);

        return Series::factory()->create([
            'competition_discipline_id' => $link->id, 'created_by' => $manager->id,
            'date' => '2027-03-06', 'start_time' => $start, 'end_time' => $end, 'capacity' => $capacity,
        ]);
    };

    /** @param  list<array{Series, User}>  $jobs */
    $this->stampede = function (array $jobs): array {
        $startAt = microtime(true) + 6.0;
        $running = [];
        foreach ($jobs as [$series, $user]) {
            $cmd = [PHP_BINARY, __DIR__.'/register-worker.php', (string) $startAt, $series->uuid, $user->uuid, $user->uuid];
            $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            $running[] = [$process, $pipes];
        }
        $results = [];
        foreach ($running as [$process, $pipes]) {
            $results[] = trim(stream_get_contents($pipes[1]).stream_get_contents($pipes[2]));
            proc_close($process);
        }

        return $results;
    };
});

afterEach(fn () => Artisan::call('migrate:fresh'));

it('fills each series to exactly its capacity under a stampede of simultaneous registrations', function () {
    $series = [($this->makeSeries)(5, '09:00', '10:00'), ($this->makeSeries)(3, '10:30', '11:30'), ($this->makeSeries)(1, '12:00', '13:00')];
    $users = User::factory()->count(24)->create()->values();
    $jobs = [];
    foreach ($users as $i => $user) {
        $jobs[] = [$series[$i % 3], $user];
        $jobs[] = [$series[($i + 1) % 3], $user];
    }

    $results = ($this->stampede)($jobs);

    expect(array_diff($results, ['OK', ...LOAD_ALLOWED_REFUSALS]))->toBe([])
        ->and(count(array_keys($results, 'OK')))->toBe(9);
    foreach ([5, 3, 1] as $i => $capacity) {
        expect(Registration::where('series_id', $series[$i]->id)->where('status', 'CONFIRMED')->count())->toBe($capacity);
    }
    expect(DB::table('registrations')->select('user_id', 'series_id')->groupBy('user_id', 'series_id')->havingRaw('COUNT(*) > 1')->count())->toBe(0);
});

it('keeps every invariant with duplicates and overlapping series under load', function () {
    $s1 = ($this->makeSeries)(4, '09:00', '10:00');
    $s2 = ($this->makeSeries)(3, '09:30', '10:30');
    $s3 = ($this->makeSeries)(2, '10:30', '11:30');
    $series = [$s1, $s2, $s3];
    $users = User::factory()->count(16)->create()->values();
    $jobs = [];
    foreach ($users as $i => $user) {
        $jobs[] = [$series[$i % 3], $user];
        $jobs[] = [$series[($i + 1) % 3], $user];
        $jobs[] = [$series[$i % 3], $user];
    }

    $results = ($this->stampede)($jobs);

    expect(array_diff($results, ['OK', ...LOAD_ALLOWED_REFUSALS]))->toBe([]);
    $confirmed = Registration::where('status', 'CONFIRMED')->get();
    expect($confirmed->count())->toBe(count(array_keys($results, 'OK')));
    foreach ($series as $s) {
        expect($confirmed->where('series_id', $s->id)->count())->toBeLessThanOrEqual($s->capacity);
    }
    expect($confirmed->where('series_id', $s3->id)->count())->toBe(2);
    foreach ($confirmed->groupBy('user_id') as $registrations) {
        expect($registrations->pluck('series_id')->unique()->count())->toBe($registrations->count());
        expect($registrations->pluck('series_id')->diff([$s3->id])->count())->toBeLessThanOrEqual(1);
    }
});
