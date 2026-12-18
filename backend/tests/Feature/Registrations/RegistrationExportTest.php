<?php

use App\Enums\CompetitionStatus;
use App\Models\AuditLog;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\Registration;
use App\Models\Series;
use App\Models\ShootingRange;
use App\Models\SportSeason;
use App\Models\User;
use App\Services\Audit\PersonalHistory;
use App\Services\Registration\RegistrationExporter;
use Illuminate\Support\Facades\Cache;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->manager = User::factory()->manager()->create();
    $this->competitor = User::factory()->create();
    $season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $range = ShootingRange::factory()->create();
    $this->competition = Competition::factory()->status(CompetitionStatus::RegistrationsOpen)->create([
        'name' => 'Championnat', 'shooting_range_id' => $range->id, 'sport_season_id' => $season->id,
        'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
    ]);
    $this->carabine = Discipline::factory()->create(['name' => 'Carabine 10m']);
    $this->pistolet = Discipline::factory()->create(['name' => 'Pistolet 10m']);
    $this->linkC = CompetitionDiscipline::create(['competition_id' => $this->competition->id, 'discipline_id' => $this->carabine->id]);
    $this->linkP = CompetitionDiscipline::create(['competition_id' => $this->competition->id, 'discipline_id' => $this->pistolet->id]);
    $this->series = fn (CompetitionDiscipline $l, string $start = '09:00', string $end = '10:00') => Series::factory()->create([
        'competition_discipline_id' => $l->id, 'created_by' => $this->manager->id, 'date' => '2027-03-06', 'start_time' => $start, 'end_time' => $end,
    ]);
    $this->reg = fn (User $u, Series $s, bool $cancelled = false) => $cancelled
        ? Registration::factory()->cancelled()->create(['user_id' => $u->id, 'series_id' => $s->id])
        : Registration::factory()->create(['user_id' => $u->id, 'series_id' => $s->id]);
    $this->csv = function (string $query = '') {
        $content = $this->actingAs($this->manager)->get('/api/v1/registrations/export?format=csv'.$query)->assertOk()->streamedContent();

        return array_map(fn ($l) => str_getcsv($l, ';', '"', ''), preg_split('/\r\n/', rtrim(substr($content, 3), "\r\n")));
    };
    $this->xlsx = function (string $query = '') {
        $content = $this->actingAs($this->manager)->get('/api/v1/registrations/export?format=xlsx'.$query)->assertOk()->streamedContent();
        $path = tempnam(sys_get_temp_dir(), 'xl');
        file_put_contents($path, $content);
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(fn ($c) => (string) $c->getValue(), $row->getCells());
            }
        }
        $reader->close();
        unlink($path);

        return $rows;
    };
});

it('exports the exact CSV content with BOM, semicolons and safe headers', function () {
    $u = User::factory()->create(['last_name' => 'Durand', 'first_name' => 'Éloïse', 'license_number' => '123456']);
    ($this->reg)($u, ($this->series)($this->linkC));

    $response = $this->actingAs($this->manager)->get('/api/v1/registrations/export?format=csv')->assertOk();
    $content = $response->streamedContent();

    expect(substr($content, 0, 3))->toBe("\xEF\xBB\xBF")
        ->and(substr($content, 3))->toBe("Nom;Prénom;\"Licence FFTir\";Compétition;Discipline;Série\r\nDurand;Éloïse;123456;Championnat;\"Carabine 10m\";\"06/03/2027 09:00-10:00\"\r\n")
        ->and($response->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
        ->and($response->headers->get('Content-Disposition'))->toMatch('/^attachment; filename="inscriptions-\d{8}\.csv"$/')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('exports the same content in XLSX', function () {
    $u = User::factory()->create(['last_name' => 'Durand', 'first_name' => 'Éloïse', 'license_number' => null]);
    ($this->reg)($u, ($this->series)($this->linkC));

    $rows = ($this->xlsx)();

    expect($rows)->toBe([
        ['Nom', 'Prénom', 'Licence FFTir', 'Compétition', 'Discipline', 'Série'],
        ['Durand', 'Éloïse', '', 'Championnat', 'Carabine 10m', '06/03/2027 09:00-10:00'],
    ]);
    $response = $this->actingAs($this->manager)->get('/api/v1/registrations/export?format=xlsx')->assertOk();
    expect($response->headers->get('Content-Disposition'))->toMatch('/^attachment; filename="inscriptions-\d{8}\.xlsx"$/');
});

it('excludes cancelled registrations by default and adds a status column when included', function () {
    $s = ($this->series)($this->linkC);
    ($this->reg)(User::factory()->create(['last_name' => 'Actif']), $s);
    ($this->reg)(User::factory()->create(['last_name' => 'Annule']), $s, true);

    $default = ($this->csv)();
    expect($default)->toHaveCount(2)->and($default[0])->toHaveCount(6)->and($default[1][0])->toBe('Actif');

    foreach ([($this->csv)('&include_cancelled=1'), ($this->xlsx)('&include_cancelled=1')] as $rows) {
        expect($rows)->toHaveCount(3)->and($rows[0][6])->toBe('Statut')
            ->and($rows[1][0])->toBe('Actif')->and($rows[1][6])->toBe('Confirmée')
            ->and($rows[2][0])->toBe('Annule')->and($rows[2][6])->toBe('Annulée');
    }
});

it('applies every filter and keeps them consistent with the management list', function () {
    $sc = ($this->series)($this->linkC);
    $sp = ($this->series)($this->linkP, '11:00', '12:00');
    $alice = User::factory()->create(['last_name' => 'Martin', 'first_name' => 'Alice']);
    $bob = User::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Bob']);
    ($this->reg)($alice, $sc);
    ($this->reg)($bob, $sp);
    $otherCompetition = Competition::factory()->status(CompetitionStatus::RegistrationsOpen)->create([
        'shooting_range_id' => $this->competition->shooting_range_id, 'sport_season_id' => $this->competition->sport_season_id,
        'start_date' => '2027-04-01', 'end_date' => '2027-04-02',
    ]);
    $otherLink = CompetitionDiscipline::create(['competition_id' => $otherCompetition->id, 'discipline_id' => $this->carabine->id]);
    ($this->reg)($alice, ($this->series)($otherLink));

    $names = fn (string $q) => array_column(array_slice(($this->csv)($q), 1), 0);
    $listed = fn (string $q) => array_column(array_column($this->actingAs($this->manager)->getJson('/api/v1/registrations?per_page=100'.$q)->json('data'), 'competitor'), 'last_name');

    foreach ([
        "&competition_id={$this->competition->uuid}" => ['Martin', 'Dupont'],
        "&discipline_id={$this->pistolet->uuid}" => ['Dupont'],
        "&series_id={$sc->uuid}" => ['Martin'],
        '&last_name=dup' => ['Dupont'],
        '&first_name=ali' => ['Martin', 'Martin'],
    ] as $query => $expected) {
        expect($names($query))->toEqualCanonicalizing($expected)->and($listed($query))->toEqualCanonicalizing($expected);
    }
});

it('neutralizes spreadsheet formulas in CSV and XLSX', function () {
    $u = User::factory()->create(['last_name' => '=cmd|calc', 'first_name' => '@x', 'license_number' => "\t1"]);
    ($this->reg)($u, ($this->series)($this->linkC));
    foreach (['+1', '-1', "\r1"] as $v) {
        ($this->reg)(User::factory()->create(['last_name' => $v]), ($this->series)($this->linkC));
    }

    foreach ([($this->csv)(), ($this->xlsx)()] as $rows) {
        // les retours chariot sont perdus ou normalisés côté XLSX : la cellule « \r1 » y devient « '1 ».
        $all = array_map(fn ($c) => str_replace(["\r", "\n"], '', $c), array_merge(...array_slice($rows, 1)));
        expect($all)->toContain("'=cmd|calc")->toContain("'@x")->toContain("'\t1")->toContain("'+1")->toContain("'-1")->toContain("'1");
        foreach ($all as $cell) {
            expect($cell === '' || ! in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true))->toBeTrue();
        }
    }
});

it('streams more rows than a chunk, keeping the order', function () {
    $s = ($this->series)($this->linkC);
    foreach (range(1, 520) as $i) {
        ($this->reg)(User::factory()->create(['last_name' => sprintf('Nom%04d', $i)]), $s);
    }

    $rows = ($this->csv)();

    expect($rows)->toHaveCount(521)->and($rows[1][0])->toBe('Nom0001')->and($rows[520][0])->toBe('Nom0520');
    expect(count(($this->xlsx)()))->toBe(521);
});

it('is reserved to sports management', function () {
    $this->getJson('/api/v1/registrations/export?format=csv')->assertUnauthorized();
    $this->actingAs($this->competitor)->getJson('/api/v1/registrations/export?format=csv')->assertForbidden();
    expect(AuditLog::where('action', 'REGISTRATIONS_EXPORTED')->count())->toBe(0);
});

it('validates the format and filters', function () {
    $this->actingAs($this->manager)->getJson('/api/v1/registrations/export')->assertUnprocessable()->assertJsonValidationErrors('format');
    $this->actingAs($this->manager)->getJson('/api/v1/registrations/export?format=pdf')->assertUnprocessable();
    $this->actingAs($this->manager)->getJson('/api/v1/registrations/export?format=csv&series_id=nope')->assertUnprocessable();
});

it('exports an empty selection as a header-only file', function () {
    expect(($this->csv)())->toBe([['Nom', 'Prénom', 'Licence FFTir', 'Compétition', 'Discipline', 'Série']]);
});

it('audits every export with its format and filters, outside the personal history', function () {
    ($this->reg)($this->competitor, ($this->series)($this->linkC));

    $this->actingAs($this->manager)->get("/api/v1/registrations/export?format=xlsx&discipline_id={$this->carabine->uuid}&last_name=%20&include_cancelled=true")->assertOk()->streamedContent();
    $this->actingAs($this->manager)->get('/api/v1/registrations/export?format=csv')->assertOk()->streamedContent();

    $logs = AuditLog::where('action', 'REGISTRATIONS_EXPORTED')->orderBy('id')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs[0]->actor_id)->toBe($this->manager->id)->and($logs[0]->subject_user_id)->toBeNull()
        ->and($logs[0]->new_values)->toBe(['format' => 'xlsx', 'filters' => ['discipline_id' => $this->carabine->uuid], 'include_cancelled' => true, 'rows' => 1])
        ->and($logs[1]->new_values['format'])->toBe('csv')
        ->and(PersonalHistory::actions())->not->toContain('REGISTRATIONS_EXPORTED');

    $this->actingAs($this->competitor)->getJson('/api/v1/me/history')->assertOk()->assertJsonMissing(['action' => 'REGISTRATIONS_EXPORTED']);
    $this->actingAs($this->manager)->getJson('/api/v1/audit-logs?action=REGISTRATIONS_EXPORTED')->assertOk()->assertJsonCount(2, 'data');
});

it('throttles exports', function () {
    foreach (range(1, 10) as $_) {
        $this->actingAs($this->manager)->get('/api/v1/registrations/export?format=csv')->assertOk()->streamedContent();
    }
    $this->actingAs($this->manager)->getJson('/api/v1/registrations/export?format=csv')->assertStatus(429);
});

it('never leaves an export file on disk', function () {
    ($this->reg)($this->competitor, ($this->series)($this->linkC));
    $list = fn () => array_merge(glob(storage_path('{app,framework,logs}/{,*/,*/*/}*', GLOB_BRACE)) ?: [], glob(sys_get_temp_dir().'/*') ?: []);
    $before = $list();
    sort($before);

    $this->actingAs($this->manager)->get('/api/v1/registrations/export?format=csv')->assertOk()->streamedContent();
    $this->actingAs($this->manager)->get('/api/v1/registrations/export?format=xlsx')->assertOk()->streamedContent();

    $after = array_values(array_filter($list(), fn ($f) => ! str_ends_with($f, '.log')));
    $before = array_values(array_filter($before, fn ($f) => ! str_ends_with($f, '.log')));
    sort($after);
    expect($after)->toBe($before);
});

it('sanitizes only dangerous leading characters', function () {
    expect(RegistrationExporter::sanitize('Dupont-Martin'))->toBe('Dupont-Martin')
        ->and(RegistrationExporter::sanitize(null))->toBe('')
        ->and(RegistrationExporter::sanitize('=1+1'))->toBe("'=1+1");
});
