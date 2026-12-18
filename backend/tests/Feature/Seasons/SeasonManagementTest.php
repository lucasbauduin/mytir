<?php

use App\Enums\Sex;
use App\Models\AgeCategory;
use App\Models\AuditLog;
use App\Models\SeasonAgeCategory;
use App\Models\SportSeason;
use App\Models\User;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());
    $this->manager = User::factory()->manager()->create();
});

it('restricts every season and category route to sports management', function () {
    $competitor = User::factory()->create();
    $season = SportSeason::factory()->create();
    $rule = SeasonAgeCategory::factory()->create(['sport_season_id' => $season->id]);
    $category = AgeCategory::factory()->create();

    $routes = [
        ['getJson', '/api/v1/seasons'], ['postJson', '/api/v1/seasons'],
        ['getJson', '/api/v1/seasons/resolve'],
        ['getJson', "/api/v1/seasons/{$season->uuid}"], ['patchJson', "/api/v1/seasons/{$season->uuid}"],
        ['getJson', "/api/v1/seasons/{$season->uuid}/category-rules"], ['postJson', "/api/v1/seasons/{$season->uuid}/category-rules"],
        ['patchJson', "/api/v1/seasons/{$season->uuid}/category-rules/{$rule->uuid}"],
        ['deleteJson', "/api/v1/seasons/{$season->uuid}/category-rules/{$rule->uuid}"],
        ['getJson', '/api/v1/age-categories'], ['postJson', '/api/v1/age-categories'],
        ['patchJson', "/api/v1/age-categories/{$category->uuid}"],
        ['getJson', "/api/v1/users/{$competitor->uuid}/category"],
    ];

    foreach ($routes as [$method, $url]) {
        $this->{$method}($url)->assertUnauthorized();
    }

    foreach ($routes as [$method, $url]) {
        $this->actingAs($competitor)->{$method}($url)->assertForbidden();
    }
});

it('creates, lists, shows and audits seasons', function () {
    $payload = ['name' => 'Saison 2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-08-31'];

    $id = $this->actingAs($this->manager)->postJson('/api/v1/seasons', $payload)
        ->assertCreated()->assertJsonPath('data.is_active', true)->assertJsonPath('data.has_started', true)->json('data.id');

    $this->actingAs($this->manager)->getJson('/api/v1/seasons')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($this->manager)->getJson("/api/v1/seasons/{$id}")->assertOk()->assertJsonPath('data.name', 'Saison 2026-2027');
    $this->actingAs($this->manager)->getJson('/api/v1/seasons/'.fake()->uuid())->assertNotFound();

    $log = AuditLog::where('action', 'SEASON_CREATED')->sole();
    expect($log->entity_id)->toBe($id)->and($log->actor_id)->toBe($this->manager->id)->and($log->new_values['name'])->toBe('Saison 2026-2027');
});

it('validates season fields and bounds', function () {
    SportSeason::factory()->create(['name' => 'Doublon']);

    $this->actingAs($this->manager)->postJson('/api/v1/seasons', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'start_date', 'end_date']);
    $this->actingAs($this->manager)->postJson('/api/v1/seasons', ['name' => 'X', 'start_date' => '2030-09-02', 'end_date' => '2030-09-01'])
        ->assertUnprocessable()->assertJsonValidationErrors(['end_date']);
    $this->actingAs($this->manager)->postJson('/api/v1/seasons', ['name' => 'Doublon', 'start_date' => '2031-09-01', 'end_date' => '2032-08-31'])
        ->assertUnprocessable()->assertJsonValidationErrors(['name']);
    $this->actingAs($this->manager)->postJson('/api/v1/seasons', ['name' => 'Un jour', 'start_date' => '2033-09-01', 'end_date' => '2033-09-01'])->assertCreated();
});

it('forbids overlapping seasons with inclusive bounds', function () {
    SportSeason::factory()->between('2030-09-01', '2031-08-31')->create();
    $post = fn (string $s, string $e) => $this->actingAs($this->manager)->postJson('/api/v1/seasons', ['name' => "S $s", 'start_date' => $s, 'end_date' => $e]);

    $post('2031-08-31', '2032-08-30')->assertUnprocessable()->assertJsonValidationErrors(['start_date']);
    $post('2029-09-01', '2030-09-01')->assertUnprocessable();
    $post('2030-10-01', '2030-10-02')->assertUnprocessable();
    $post('2029-01-01', '2032-01-01')->assertUnprocessable();
    $post('2031-09-01', '2032-08-31')->assertCreated();
    $post('2029-09-01', '2030-08-31')->assertCreated();
});

it('updates name and activation of a started season but freezes its dates', function () {
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();

    $this->actingAs($this->manager)->patchJson("/api/v1/seasons/{$season->uuid}", ['name' => 'Renommée', 'is_active' => false])
        ->assertOk()->assertJsonPath('data.is_active', false);
    $this->actingAs($this->manager)->patchJson("/api/v1/seasons/{$season->uuid}", ['end_date' => '2027-09-30'])
        ->assertUnprocessable()->assertJsonPath('code', 'SEASON_DATES_LOCKED');

    $log = AuditLog::where('action', 'SEASON_UPDATED')->sole();
    expect($log->old_values)->toBe(['name' => $season->name, 'is_active' => true])->and($log->new_values)->toBe(['name' => 'Renommée', 'is_active' => false]);
});

it('edits dates of a future season with overlap and order checks', function () {
    $future = SportSeason::factory()->between('2027-09-01', '2028-08-31')->create();
    SportSeason::factory()->between('2028-09-01', '2029-08-31')->create();
    $url = "/api/v1/seasons/{$future->uuid}";

    $this->actingAs($this->manager)->patchJson($url, ['end_date' => '2028-09-01'])->assertUnprocessable()->assertJsonValidationErrors(['start_date']);
    $this->actingAs($this->manager)->patchJson($url, ['start_date' => '2029-01-01'])->assertUnprocessable()->assertJsonValidationErrors(['end_date']);
    $this->actingAs($this->manager)->patchJson($url, ['start_date' => '2027-10-01'])->assertOk()->assertJsonPath('data.start_date', '2027-10-01');
});

it('keeps an inactive season readable', function () {
    $season = SportSeason::factory()->inactive()->create();
    $this->actingAs($this->manager)->getJson("/api/v1/seasons/{$season->uuid}")->assertOk()->assertJsonPath('data.is_active', false);
});

it('manages generic categories with unique names and audit', function () {
    $id = $this->actingAs($this->manager)->postJson('/api/v1/age-categories', ['name' => 'Junior'])->assertCreated()->json('data.id');
    $this->actingAs($this->manager)->postJson('/api/v1/age-categories', ['name' => 'Junior'])->assertUnprocessable();
    $this->actingAs($this->manager)->patchJson("/api/v1/age-categories/{$id}", ['name' => 'Juniors'])->assertOk()->assertJsonPath('data.name', 'Juniors');
    $this->actingAs($this->manager)->patchJson("/api/v1/age-categories/{$id}", ['name' => ''])->assertUnprocessable();
    $this->actingAs($this->manager)->getJson('/api/v1/age-categories')->assertOk()->assertJsonCount(1, 'data');

    expect(AuditLog::whereIn('action', ['AGE_CATEGORY_CREATED', 'AGE_CATEGORY_UPDATED'])->count())->toBe(2);
});

function rulePayload(AgeCategory $category, array $overrides = []): array
{
    return array_merge(['age_category_id' => $category->uuid, 'code' => 'J1', 'sex' => 'M', 'min_birth_date' => '2010-01-01', 'max_birth_date' => '2011-12-31'], $overrides);
}

it('creates, updates and deletes category rules on a future season with audit', function () {
    $season = SportSeason::factory()->between('2027-09-01', '2028-08-31')->create();
    $category = AgeCategory::factory()->create();
    $base = "/api/v1/seasons/{$season->uuid}/category-rules";

    $id = $this->actingAs($this->manager)->postJson($base, rulePayload($category))->assertCreated()
        ->assertJsonPath('data.age_category.id', $category->uuid)->json('data.id');
    $this->actingAs($this->manager)->patchJson("{$base}/{$id}", ['code' => 'J2'])->assertOk()->assertJsonPath('data.code', 'J2');
    $this->actingAs($this->manager)->getJson($base)->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($this->manager)->deleteJson("{$base}/{$id}")->assertNoContent();

    expect(AuditLog::where('entity_type', 'season_age_category')->pluck('action')->all())
        ->toBe(['SEASON_CATEGORY_RULE_CREATED', 'SEASON_CATEGORY_RULE_UPDATED', 'SEASON_CATEGORY_RULE_DELETED']);
    expect(SeasonAgeCategory::count())->toBe(0);
});

it('refuses to create, edit or delete rules of a started or past season', function () {
    $category = AgeCategory::factory()->create();
    foreach (['2026-12-20' => '2027-12-19', '2020-09-01' => '2021-08-31'] as $start => $end) {
        $season = SportSeason::factory()->between($start, $end)->create();
        $rule = SeasonAgeCategory::factory()->create(['sport_season_id' => $season->id, 'age_category_id' => $category->id, 'code' => 'Z']);
        $base = "/api/v1/seasons/{$season->uuid}/category-rules";

        $this->actingAs($this->manager)->postJson($base, rulePayload($category))->assertUnprocessable()->assertJsonPath('code', 'SEASON_RULES_LOCKED');
        $this->actingAs($this->manager)->patchJson("{$base}/{$rule->uuid}", ['code' => 'Y'])->assertUnprocessable()->assertJsonPath('code', 'SEASON_RULES_LOCKED');
        $this->actingAs($this->manager)->deleteJson("{$base}/{$rule->uuid}")->assertUnprocessable()->assertJsonPath('code', 'SEASON_RULES_LOCKED');
        $this->actingAs($this->manager)->getJson($base)->assertOk()->assertJsonCount(1, 'data');
    }
});

it('forbids overlapping birth ranges per season and sex only', function () {
    $season = SportSeason::factory()->between('2027-09-01', '2028-08-31')->create();
    $category = AgeCategory::factory()->create();
    $base = "/api/v1/seasons/{$season->uuid}/category-rules";
    $post = fn (array $o) => $this->actingAs($this->manager)->postJson($base, rulePayload($category, $o));

    $post(['code' => 'A', 'min_birth_date' => '2010-01-01', 'max_birth_date' => '2011-12-31'])->assertCreated();
    $post(['code' => 'B', 'min_birth_date' => '2011-12-31', 'max_birth_date' => '2012-12-31'])->assertUnprocessable()->assertJsonValidationErrors(['min_birth_date']);
    $post(['code' => 'B', 'min_birth_date' => '2009-01-01', 'max_birth_date' => '2010-01-01'])->assertUnprocessable();
    $post(['code' => 'B', 'min_birth_date' => null, 'max_birth_date' => null])->assertUnprocessable();
    $post(['code' => 'B', 'min_birth_date' => '2012-01-01', 'max_birth_date' => null])->assertCreated();
    $post(['code' => 'C', 'min_birth_date' => '2008-01-01', 'max_birth_date' => '2009-12-31'])->assertCreated();
    $post(['code' => 'D', 'min_birth_date' => null, 'max_birth_date' => '2007-12-31'])->assertCreated();
    $post(['code' => 'D2', 'min_birth_date' => null, 'max_birth_date' => '2000-01-01'])->assertUnprocessable();
    $post(['code' => 'A', 'sex' => 'F', 'min_birth_date' => '2010-01-01', 'max_birth_date' => '2011-12-31'])->assertCreated();
});

it('validates rule fields, code uniqueness and range order', function () {
    $season = SportSeason::factory()->between('2027-09-01', '2028-08-31')->create();
    $category = AgeCategory::factory()->create();
    $base = "/api/v1/seasons/{$season->uuid}/category-rules";

    $this->actingAs($this->manager)->postJson($base, [])->assertUnprocessable()->assertJsonValidationErrors(['age_category_id', 'code', 'sex']);
    $this->actingAs($this->manager)->postJson($base, rulePayload($category, ['sex' => 'X']))->assertUnprocessable()->assertJsonValidationErrors(['sex']);
    $this->actingAs($this->manager)->postJson($base, rulePayload($category, ['age_category_id' => fake()->uuid()]))->assertUnprocessable();
    $this->actingAs($this->manager)->postJson($base, rulePayload($category, ['min_birth_date' => '2012-01-01', 'max_birth_date' => '2011-01-01']))
        ->assertUnprocessable()->assertJsonValidationErrors(['max_birth_date']);
    $this->actingAs($this->manager)->postJson($base, rulePayload($category))->assertCreated();
    $this->actingAs($this->manager)->postJson($base, rulePayload($category, ['min_birth_date' => '2000-01-01', 'max_birth_date' => '2000-12-31']))
        ->assertUnprocessable()->assertJsonValidationErrors(['code']);
});

it('returns 404 for a rule that belongs to another season', function () {
    $a = SportSeason::factory()->between('2027-09-01', '2028-08-31')->create();
    $b = SportSeason::factory()->between('2028-09-01', '2029-08-31')->create();
    $rule = SeasonAgeCategory::factory()->create(['sport_season_id' => $b->id]);

    $this->actingAs($this->manager)->patchJson("/api/v1/seasons/{$a->uuid}/category-rules/{$rule->uuid}", ['code' => 'Q'])->assertNotFound();
    $this->actingAs($this->manager)->deleteJson("/api/v1/seasons/{$a->uuid}/category-rules/{$rule->uuid}")->assertNotFound();
});

it('resolves the season of a period and refuses straddling or uncovered periods', function () {
    $s1 = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    SportSeason::factory()->between('2027-09-01', '2028-08-31')->create();
    $get = fn (string $s, string $e) => $this->actingAs($this->manager)->getJson("/api/v1/seasons/resolve?start_date=$s&end_date=$e");

    $get('2026-09-01', '2027-08-31')->assertOk()->assertJsonPath('data.id', $s1->uuid);
    $get('2027-01-01', '2027-01-01')->assertOk()->assertJsonPath('data.id', $s1->uuid);
    $get('2027-08-31', '2027-09-01')->assertUnprocessable()->assertJsonPath('code', 'PERIOD_SPANS_SEASONS');
    $get('2026-01-01', '2026-09-01')->assertUnprocessable()->assertJsonPath('code', 'PERIOD_NOT_IN_SEASON');
    $get('2030-01-01', '2030-01-02')->assertUnprocessable()->assertJsonPath('code', 'PERIOD_NOT_IN_SEASON');
    $get('2027-02-01', '2027-01-01')->assertUnprocessable()->assertJsonPath('code', 'PERIOD_INVALID');
    $this->actingAs($this->manager)->getJson('/api/v1/seasons/resolve')->assertUnprocessable();
});

it('computes categories with inclusive bounds and "not computed" fallbacks', function () {
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $junior = AgeCategory::factory()->create(['name' => 'Junior']);
    SeasonAgeCategory::factory()->create(['sport_season_id' => $season->id, 'age_category_id' => $junior->id, 'code' => 'J', 'sex' => Sex::Male, 'min_birth_date' => '2008-01-01', 'max_birth_date' => '2009-12-31']);
    SeasonAgeCategory::factory()->create(['sport_season_id' => $season->id, 'age_category_id' => $junior->id, 'code' => 'S', 'sex' => Sex::Male, 'min_birth_date' => null, 'max_birth_date' => '2007-12-31']);
    $get = fn (User $u, string $q = '') => $this->actingAs($this->manager)->getJson("/api/v1/users/{$u->uuid}/category{$q}");

    $get(User::factory()->create(['birth_date' => '2008-01-01', 'sex' => 'M']))->assertOk()
        ->assertJsonPath('data.status', 'computed')->assertJsonPath('data.code', 'J')->assertJsonPath('data.name', 'Junior')->assertJsonPath('data.season.id', $season->uuid);
    $get(User::factory()->create(['birth_date' => '2009-12-31', 'sex' => 'M']))->assertJsonPath('data.code', 'J');
    $get(User::factory()->create(['birth_date' => '1950-05-05', 'sex' => 'M']))->assertJsonPath('data.code', 'S');
    $get(User::factory()->create(['birth_date' => '2010-01-01', 'sex' => 'M']))->assertJsonPath('data.status', 'not_computed')->assertJsonPath('data.reason', 'no_matching_rule');
    $get(User::factory()->create(['birth_date' => '2008-06-01', 'sex' => 'F']))->assertJsonPath('data.reason', 'no_matching_rule');
    $get(User::factory()->create(['birth_date' => null, 'sex' => 'M']))->assertJsonPath('data.reason', 'missing_data')->assertJsonPath('data.code', null);
    $get(User::factory()->create(['birth_date' => '2008-06-01', 'sex' => null]))->assertJsonPath('data.reason', 'missing_data');

    $user = User::factory()->create(['birth_date' => '2008-06-01', 'sex' => 'M']);
    $get($user, "?season={$season->uuid}")->assertJsonPath('data.code', 'J');
    $get($user, '?season='.fake()->uuid())->assertNotFound();
});

it('shows the category in the own profile and the managed account, not in lists', function () {
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    SeasonAgeCategory::factory()->create(['sport_season_id' => $season->id, 'code' => 'S1', 'sex' => Sex::Female]);
    $competitor = User::factory()->create(['sex' => 'F', 'birth_date' => '1990-01-01']);

    $this->actingAs($competitor)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.category.code', 'S1');
    $this->actingAs($this->manager)->getJson("/api/v1/users/{$competitor->uuid}")->assertOk()->assertJsonPath('data.category.status', 'computed');
    $this->actingAs($this->manager)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.category.reason', 'missing_data');
    $this->actingAs($this->manager)->getJson('/api/v1/users')->assertOk()->assertJsonMissingPath('data.0.category');
});

it('keeps past season rules readable and unaffected by newer seasons', function () {
    $old = SportSeason::factory()->between('2020-09-01', '2021-08-31')->create();
    SeasonAgeCategory::factory()->create(['sport_season_id' => $old->id, 'code' => 'OLD']);
    SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();

    $this->actingAs($this->manager)->getJson("/api/v1/seasons/{$old->uuid}/category-rules")->assertOk()->assertJsonPath('data.0.code', 'OLD');
});

it('rejects invalid ranges at database level', function () {
    $season = SportSeason::factory()->create();
    expect(fn () => DB::table('sport_seasons')->where('id', $season->id)->update(['end_date' => '1900-01-01']))->toThrow(Exception::class);
});

it('reports no season when none contains today', function () {
    SportSeason::factory()->between('2020-09-01', '2021-08-31')->create();
    $user = User::factory()->create(['birth_date' => '2008-06-01', 'sex' => 'M']);

    $this->actingAs($this->manager)->getJson("/api/v1/users/{$user->uuid}/category")
        ->assertOk()->assertJsonPath('data.reason', 'no_season')->assertJsonPath('data.season', null);
});
