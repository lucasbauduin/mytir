<?php

use App\Models\User;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Classement explicite de TOUTES les routes /api/v1 (par nom). Une nouvelle route doit être ajoutée ici,
 * sinon le test d'énumération échoue : aucune route ne peut être exposée sans décision de sécurité.
 *
 * @return array{public: list<string>, auth: list<string>, manager: list<string>}
 */
function routeClassification(): array
{
    return [
        // Accessibles sans authentification (chacune dispose de ses propres protections : throttle, jeton, CSRF).
        'public' => [
            'health', 'auth.csrf-cookie', 'auth.login', 'auth.activate', 'auth.confirm-email-change',
            'auth.forgot-password', 'auth.reset-password',
        ],
        // Compte actif authentifié, tout rôle (les restrictions par ressource relèvent des Policies : voir IdorTest).
        'auth' => [
            'auth.logout', 'auth.reauthenticate', 'me', 'me.update', 'me.password', 'me.email-change',
            'me.sessions.index', 'me.sessions.destroy-others', 'me.sessions.destroy', 'me.dashboard',
            'me.history', 'me.history.export', 'me.login-history', 'notifications.index',
            'notifications.unread-count', 'notifications.read', 'news.index', 'news.show',
            'competitions.index', 'competitions.show', 'series.index', 'series.show', 'registrations.store',
            'me.registrations', 'me.registrations.history', 'registrations.index', 'registrations.change',
            'registrations.cancel',
        ],
        // Réservées à SPORTS_MANAGEMENT.
        'manager' => [
            'invitations.store', 'users.index', 'users.show', 'users.update', 'users.deactivate',
            'users.reactivate', 'users.category', 'news.store', 'news.update', 'news.publish',
            'news.unpublish', 'news.archive', 'news.republish', 'news.destroy', 'series.store',
            'series.update', 'series.registrations.history', 'users.registrations.history',
            'registrations.export', 'series.participants', 'series.attendance-sheet',
            'registrations.attendance', 'registrations.result', 'series.cancel', 'series.destroy',
            'competitions.store', 'competitions.update', 'competitions.status', 'competitions.archive',
            'competitions.unarchive', 'competitions.destroy', 'stats.index', 'seasons.resolve',
            'seasons.index', 'seasons.store', 'seasons.show', 'seasons.update', 'seasons.rules.index',
            'seasons.rules.store', 'seasons.rules.update', 'seasons.rules.destroy',
            'age-categories.index', 'age-categories.store', 'age-categories.update', 'disciplines.index',
            'disciplines.store', 'disciplines.show', 'disciplines.update', 'disciplines.activate',
            'disciplines.deactivate', 'shooting-ranges.index', 'shooting-ranges.store',
            'shooting-ranges.show', 'shooting-ranges.update', 'shooting-ranges.activate',
            'shooting-ranges.deactivate', 'audit-logs.index', 'audit-logs.actions', 'audit-logs.show',
            'email-logs.index', 'email-logs.show', 'email-logs.retry', 'club-settings.show',
            'club-settings.update',
        ],
    ];
}

/** @return array<string, LaravelRoute> routes /api/v1 indexées par nom */
function apiRoutes(): array
{
    $routes = [];
    foreach (Route::getRoutes() as $route) {
        if (str_starts_with($route->uri(), 'api/v1/')) {
            $routes[$route->getName() ?? $route->uri()] = $route;
        }
    }

    return $routes;
}

function routeUrl(LaravelRoute $route): string
{
    return '/'.preg_replace_callback('/\{[^}]+\}/', fn () => (string) Str::uuid(), $route->uri());
}

/** @return array<string, array{string}> */
function routesOfClass(string $class): array
{
    return collect(routeClassification()[$class])->mapWithKeys(fn ($name) => [$name => [$name]])->all();
}

function callRoute(string $name): TestResponse
{
    $route = apiRoutes()[$name];
    $method = collect($route->methods())->first(fn ($m) => ! in_array($m, ['HEAD'], true));

    return test()->json($method, routeUrl($route), []);
}

it('classifies every registered /api/v1 route explicitly, without stale entries', function () {
    $classified = collect(routeClassification())->flatten();
    $registered = collect(apiRoutes())->keys();

    expect($classified->duplicates()->all())->toBe([], 'route classée deux fois')
        ->and($registered->diff($classified)->values()->all())->toBe([], 'route non classée : ajoutez-la à routeClassification()')
        ->and($classified->diff($registered)->values()->all())->toBe([], 'entrée de classement sans route correspondante');
});

it('names every /api/v1 route', function () {
    foreach (Route::getRoutes() as $route) {
        if (str_starts_with($route->uri(), 'api/v1/')) {
            expect($route->getName())->not->toBeNull($route->uri());
        }
    }
});

beforeEach(fn () => $this->withHeaders(['Referer' => 'http://localhost']));

dataset('public routes', fn () => routesOfClass('public'));
dataset('authenticated routes', fn () => routesOfClass('auth'));
dataset('manager routes', fn () => routesOfClass('manager'));
dataset('protected routes', fn () => routesOfClass('auth') + routesOfClass('manager'));

it('does not require authentication on the public route', function (string $name) {
    expect(callRoute($name)->getStatusCode())->not->toBeIn([401, 403, 500]);
})->with('public routes');

it('answers 401 to anonymous users', function (string $name) {
    callRoute($name)->assertUnauthorized();
})->with('protected routes');

it('answers 401 to invited and disabled accounts', function (string $name) {
    foreach ([User::factory()->disabled()->create(), User::factory()->invited()->create(),
        User::factory()->manager()->disabled()->create()] as $user) {
        $this->actingAs($user);
        callRoute($name)->assertUnauthorized();
        $this->app['auth']->forgetGuards();
    }
})->with('protected routes');

it('forbids a competitor on a manager route, even for an unknown resource', function (string $name) {
    $this->actingAs(User::factory()->create());

    callRoute($name)->assertForbidden();
})->with('manager routes');

it('lets a competitor reach the route open to every role', function (string $name) {
    $this->actingAs(User::factory()->create());

    expect(callRoute($name)->getStatusCode())->not->toBeIn([401, 500]);
})->with('authenticated routes');

it('lets a sports manager reach every protected route', function (string $name) {
    $this->actingAs(User::factory()->manager()->create());
    $response = callRoute($name);

    // Opérations sensibles : la réauthentification récente est exigée avant tout traitement.
    if (in_array($name, ['me.email-change', 'me.sessions.destroy-others'], true)) {
        $response->assertForbidden()->assertJsonPath('code', 'REAUTH_REQUIRED');
    } else {
        expect($response->getStatusCode())->not->toBeIn([401, 403, 500]);
    }
})->with('protected routes');
