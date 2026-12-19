<?php

use App\Actions\Registration\RegisterToSeries;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\Series;
use App\Models\ShootingRange;
use App\Models\SportSeason;
use App\Models\User;
use App\Services\Notification\InternalNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)->in('Feature', 'Unit', 'Security');

pest()->use(RefreshDatabase::class)->in('Feature', 'Security');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** Impose l'identifiant de la session de la prochaine requête (cookie chiffré) et son contenu. */
function useSession(string $id, array $data = []): void
{
    $store = app('session.store');
    $store->setId($id);
    $store->start();
    foreach ($data as $key => $value) {
        $store->put($key, $value);
    }
    $store->save();

    test()->withCredentials()->withCookie(config('session.cookie'), $id);
}

/**
 * Jeu de données des tests de sécurité : un gestionnaire, deux compétiteurs (Alice, Bob) inscrits à des séries
 * distinctes d'une compétition ouverte, et des données d'autres comptes (notification, actualité).
 */
function securityWorld(): object
{
    $w = new stdClass;
    $w->manager = User::factory()->manager()->create(['first_name' => 'Gaëlle', 'last_name' => 'Gestion']);
    $w->alice = User::factory()->create(['first_name' => 'Alice', 'last_name' => 'Archer', 'email' => 'alice@example.test']);
    $w->bob = User::factory()->create(['first_name' => 'Bob', 'last_name' => 'Biathlon', 'email' => 'bob@example.test']);
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $range = ShootingRange::factory()->create();
    $w->discipline = Discipline::factory()->create();
    $w->competition = Competition::factory()->status(CompetitionStatus::RegistrationsOpen)->create([
        'shooting_range_id' => $range->id, 'sport_season_id' => $season->id, 'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
    ]);
    $link = CompetitionDiscipline::create(['competition_id' => $w->competition->id, 'discipline_id' => $w->discipline->id]);
    $mk = fn (string $start, string $end) => Series::factory()->create([
        'competition_discipline_id' => $link->id, 'created_by' => $w->manager->id,
        'date' => '2027-03-06', 'start_time' => $start, 'end_time' => $end, 'capacity' => 5,
    ]);
    $w->seriesA = $mk('09:00', '10:00');
    $w->seriesB = $mk('11:00', '12:00');
    $w->aliceReg = app(RegisterToSeries::class)($w->alice, $w->seriesA, $w->alice);
    $w->bobReg = app(RegisterToSeries::class)($w->bob, $w->seriesB, $w->bob);
    $w->bobNotification = app(InternalNotifier::class)->notify($w->bob, 'TEST', 'Privé Bob', 'Message de Bob');

    return $w;
}

function something()
{
    // ..
}
