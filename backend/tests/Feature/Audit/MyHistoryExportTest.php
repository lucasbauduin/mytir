<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\PersonalHistoryPdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->manager = User::factory()->manager()->create(['first_name' => 'Gilbert', 'last_name' => 'Gestionnaire']);
    $this->me = User::factory()->create(['first_name' => 'Hélène', 'last_name' => 'Béranger', 'license_number' => '1234567']);
    $this->other = User::factory()->create(['first_name' => 'Autrui', 'last_name' => 'Voisin']);
    $this->entry = function (User $subject, string $action, string $at, array $new = [], ?User $actor = null, array $extra = []) {
        $log = AuditLog::create(array_merge([
            'actor_id' => $actor?->id, 'subject_user_id' => $subject->id, 'action' => $action,
            'entity_type' => 'registration', 'entity_id' => 'x', 'description' => 'd', 'new_values' => $new,
        ], $extra));
        AuditLog::query()->getQuery()->where('id', $log->id)->update(['created_at' => $at]);

        return $log;
    };
});

it('exports a PDF for the authenticated competitor with safe download headers', function () {
    ($this->entry)($this->me, 'RESULT_RECORDED', '2026-12-01 10:00:00', ['score' => '245.5']);

    $response = $this->actingAs($this->me)->get('/api/v1/me/history/export')->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toMatch('/^attachment; filename="mon-historique-mytir-\d{8}\.pdf"$/')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and(str_starts_with($response->getContent(), '%PDF-'))->toBeTrue()
        ->and($response->headers->get('Content-Disposition'))->not->toContain('Hélène')->not->toContain('1234567');
});

it('contains identity, license, period, generation date and a chronological ascending timeline', function () {
    ($this->entry)($this->me, 'RESULT_CORRECTED', '2026-12-20 08:00:00', ['score' => '250']);
    ($this->entry)($this->me, 'REGISTRATION_CREATED', '2026-12-01 10:00:00');
    ($this->entry)($this->me, 'REGISTRATION_CANCELLED', '2026-12-10 23:30:00', ['reason' => 'MANAGEMENT_REQUEST'], $this->manager);

    $html = app(PersonalHistoryPdf::class)->html($this->me, CarbonImmutable::parse('2026-12-31 22:30:00', 'UTC'));

    expect($html)->toContain('Béranger')->toContain('Hélène')->toContain('1234567')
        ->toContain('Du 01/12/2026 au 20/12/2026')->toContain('31/12/2026 à 23:30')
        ->toContain('10/12/2026 23:30')
        ->and(strpos($html, 'Inscription confirmée'))->toBeLessThan(strpos($html, 'Inscription annulée'))
        ->and(strpos($html, 'Inscription annulée'))->toBeLessThan(strpos($html, 'Résultat corrigé'))
        ->and($html)->toContain('Gestion sportive')->toContain('Score : 250');
});

it('uses the same whitelist as the personal view and never contains third-party data', function () {
    ($this->entry)($this->me, 'REGISTRATION_CREATED', '2026-12-01 10:00:00', [], $this->manager);
    ($this->entry)($this->me, 'ATTENDANCE_RECORDED', '2026-12-02 10:00:00', [], $this->manager);
    ($this->entry)($this->me, 'REGISTRATION_CORRECTION', '2026-12-03 10:00:00', ['justification' => 'privé'], $this->manager);
    ($this->entry)($this->other, 'REGISTRATION_CREATED', '2026-12-04 10:00:00', [], $this->manager);
    AuditLog::create(['actor_id' => $this->me->id, 'action' => 'PROFILE_UPDATED', 'entity_type' => 'user', 'entity_id' => 'x', 'description' => 'profil']);

    $html = app(PersonalHistoryPdf::class)->html($this->me);
    $listed = $this->actingAs($this->me)->getJson('/api/v1/me/history')->json('data');

    expect(substr_count($html, 'class="event"'))->toBe(count($listed))->toBe(1)
        ->and($html)->not->toContain('Gilbert')->not->toContain('Gestionnaire')->not->toContain('Voisin')->not->toContain('Autrui')
        ->not->toContain($this->manager->uuid)->not->toContain($this->other->uuid)->not->toContain($this->me->uuid)
        ->not->toContain('privé')->not->toContain($this->me->email)->not->toContain('Présence');
});

it('escapes data and shows the empty and missing-license mentions', function () {
    $this->me->forceFill(['first_name' => '<script>alert(1)</script>', 'license_number' => null])->save();

    $html = app(PersonalHistoryPdf::class)->html($this->me);

    expect($html)->not->toContain('<script>')->toContain('&lt;script&gt;')
        ->toContain('Non renseignée')->toContain('Aucun événement');
});

it('exports very long histories in full without truncation', function () {
    $rows = [];
    for ($i = 0; $i < 1200; $i++) {
        $rows[] = ['uuid' => (string) Str::uuid(), 'actor_id' => null, 'subject_user_id' => $this->me->id, 'action' => 'RESULT_RECORDED', 'entity_type' => 'result', 'entity_id' => 'x', 'description' => 'd', 'new_values' => json_encode(['score' => '1.00']), 'created_at' => '2026-12-01 10:00:00'];
    }
    foreach (array_chunk($rows, 200) as $chunk) {
        DB::table('audit_logs')->insert($chunk);
    }

    $html = app(PersonalHistoryPdf::class)->html($this->me);

    expect(substr_count($html, 'Résultat saisi'))->toBe(1200);
    $this->actingAs($this->me)->get('/api/v1/me/history/export')->assertOk();
});

it('does not write any file nor audit the export', function () {
    Storage::fake('local');
    $before = AuditLog::count();
    $files = glob(storage_path('{app,framework/cache,logs}/*'), GLOB_BRACE) ?: [];

    $this->actingAs($this->me)->get('/api/v1/me/history/export')->assertOk();

    expect(AuditLog::count())->toBe($before)
        ->and(glob(storage_path('{app,framework/cache,logs}/*'), GLOB_BRACE) ?: [])->toBe($files);
});

it('throttles exports per user', function () {
    $this->mock(PersonalHistoryPdf::class)->shouldReceive('render')->andReturn('%PDF-fake');
    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($this->me)->get('/api/v1/me/history/export')->assertOk();
    }
    $this->actingAs($this->me)->get('/api/v1/me/history/export')->assertStatus(429);
    $this->actingAs($this->other)->get('/api/v1/me/history/export')->assertOk();
});

it('refuses anonymous and disabled accounts', function () {
    $this->getJson('/api/v1/me/history/export')->assertUnauthorized();
    $this->actingAs(User::factory()->create(['status' => 'DISABLED']))->getJson('/api/v1/me/history/export')->assertStatus(401);
});

it('phase 9 final: another competitor export holds none of my data', function () {
    ($this->entry)($this->me, 'REGISTRATION_CREATED', '2026-12-01 10:00:00', [], $this->manager);

    expect(app(PersonalHistoryPdf::class)->html($this->other))->not->toContain('Béranger')->not->toContain('1234567')->toContain('Aucun événement');
});

it('phase 9 final check: access matrix across audit log, personal history and export', function () {
    $this->mock(PersonalHistoryPdf::class)->shouldReceive('render')->andReturn('%PDF-fake');
    $competitor = $this->me;
    $log = ($this->entry)($competitor, 'REGISTRATION_CREATED', '2026-12-01 10:00:00', [], $this->manager);

    foreach (['/api/v1/audit-logs', '/api/v1/audit-logs/'.$log->uuid, '/api/v1/me/history', '/api/v1/me/history/export'] as $url) {
        $this->getJson($url)->assertUnauthorized();
    }
    foreach (['/api/v1/audit-logs', '/api/v1/audit-logs/'.$log->uuid] as $url) {
        $this->actingAs($competitor)->getJson($url)->assertForbidden();
        $this->actingAs($this->manager)->getJson($url)->assertOk();
    }
    foreach (['/api/v1/me/history', '/api/v1/me/history/export'] as $url) {
        $this->actingAs($this->manager)->get($url)->assertOk();
        $this->actingAs($this->other)->get($url)->assertOk();
    }
    expect($this->actingAs($this->other)->getJson('/api/v1/me/history')->json('data'))->toBe([]);
    $this->actingAs($this->me)->getJson('/api/v1/me/history?user_id='.$this->other->uuid)->assertOk();
});
