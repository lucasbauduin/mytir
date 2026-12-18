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

// Ces tests valident réellement les données et lancent des processus PHP parallèles sur MariaDB
// (REGLES_METIER §7.6) : ils ne peuvent pas s'exécuter dans la transaction d'un test classique.
uses(TestCase::class);

beforeEach(function () {
    Artisan::call('migrate:fresh');
    $this->manager = User::factory()->manager()->create();
    $range = ShootingRange::factory()->create();
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $this->competition = Competition::factory()->status(CompetitionStatus::RegistrationsOpen)->create([
        'shooting_range_id' => $range->id, 'sport_season_id' => $season->id, 'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
    ]);
    $this->link = CompetitionDiscipline::create(['competition_id' => $this->competition->id, 'discipline_id' => Discipline::factory()->create()->id]);
    $this->series = fn (array $a = []) => Series::factory()->create(array_merge([
        'competition_discipline_id' => $this->link->id, 'created_by' => $this->manager->id,
        'date' => '2027-03-06', 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 1,
    ], $a));

    $this->tally = function (array $results): array {
        $counts = array_count_values($results);
        ksort($counts);

        return $counts;
    };

    /** @param  list<array{Series, User}>  $jobs */
    $this->race = function (array $jobs): array {
        $startAt = microtime(true) + 3.0;
        $processes = [];
        foreach ($jobs as $i => [$series, $user]) {
            $cmd = [PHP_BINARY, __DIR__.'/register-worker.php', (string) $startAt, $series->uuid, $user->uuid, $user->uuid];
            $processes[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            $processes[$i] = [$processes[$i], $pipes];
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

it('never exceeds the capacity under simultaneous registrations', function () {
    $series = ($this->series)(['capacity' => 2]);
    $users = User::factory()->count(6)->create();

    $results = ($this->race)($users->map(fn ($u) => [$series, $u])->all());

    expect(($this->tally)($results))->toBe(['OK' => 2, 'REGISTRATION_SERIES_FULL' => 4])
        ->and(Registration::where('series_id', $series->id)->count())->toBe(2);
});

it('prevents duplicate confirmed registrations of the same competitor', function () {
    $series = ($this->series)(['capacity' => 5]);
    $user = User::factory()->create();

    $results = ($this->race)([[$series, $user], [$series, $user], [$series, $user], [$series, $user]]);

    expect(($this->tally)($results))->toBe(['OK' => 1, 'REGISTRATION_DUPLICATE' => 3])
        ->and(Registration::where('user_id', $user->id)->count())->toBe(1);
});

it('prevents overlapping registrations of the same competitor made simultaneously', function () {
    $a = ($this->series)(['capacity' => 5, 'start_time' => '09:00', 'end_time' => '10:00']);
    $other = CompetitionDiscipline::create(['competition_id' => $this->competition->id, 'discipline_id' => Discipline::factory()->create()->id]);
    $b = ($this->series)(['capacity' => 5, 'start_time' => '09:30', 'end_time' => '10:30', 'competition_discipline_id' => $other->id]);
    $user = User::factory()->create();

    $results = ($this->race)([[$a, $user], [$b, $user], [$a, $user], [$b, $user]]);

    expect(Registration::where('user_id', $user->id)->count())->toBe(1)
        ->and(array_count_values($results)['OK'])->toBe(1)
        ->and(array_diff($results, ['OK', 'REGISTRATION_OVERLAP', 'REGISTRATION_DUPLICATE']))->toBe([]);
});
