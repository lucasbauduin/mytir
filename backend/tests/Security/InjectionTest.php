<?php

use App\Models\Registration;
use App\Models\User;

const SQL_PAYLOADS = [
    "' OR '1'='1", "'; DROP TABLE users; --", '" OR ""="', '1; SELECT SLEEP(5)', "%' UNION SELECT password FROM users -- ",
    '\\', '%', '_', "' AND (SELECT 1 FROM (SELECT SLEEP(0))a) AND '", "\0",
];

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->w = securityWorld();
});

it('never fails nor widens a list with a SQL payload in a manager filter', function (string $path, string $param) {
    $this->actingAs($this->w->manager);
    $baseline = $this->getJson($path)->assertOk()->json('meta.total');

    foreach (SQL_PAYLOADS as $payload) {
        $response = $this->getJson($path.'?'.http_build_query([$param => $payload]));

        expect($response->getStatusCode())->toBeIn([200, 422], "payload {$payload}");
        if ($response->getStatusCode() === 200) {
            expect($response->json('meta.total'))->toBeLessThanOrEqual($baseline);
        }
    }
    expect(User::count())->toBeGreaterThanOrEqual(3);
})->with([
    ['/api/v1/users', 'q'], ['/api/v1/users', 'role'], ['/api/v1/users', 'status'], ['/api/v1/registrations', 'last_name'],
    ['/api/v1/registrations', 'first_name'], ['/api/v1/registrations', 'series_id'], ['/api/v1/audit-logs', 'action'],
    ['/api/v1/audit-logs', 'actor'], ['/api/v1/audit-logs', 'entity_id'], ['/api/v1/audit-logs', 'entity_type'],
    ['/api/v1/email-logs', 'recipient'], ['/api/v1/email-logs', 'status'], ['/api/v1/news', 'q'], ['/api/v1/competitions', 'q'],
]);

it('treats LIKE wildcards of a search as literal characters', function () {
    $this->actingAs($this->w->manager);

    $this->getJson('/api/v1/users?q=%25')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/users?q=_')->assertOk()->assertJsonCount(0, 'data');
});

it('ignores any client supplied sort, order or column parameter', function () {
    $this->actingAs($this->w->manager);
    $reference = $this->getJson('/api/v1/users')->assertOk()->json('data');

    foreach (['sort' => 'password', 'order_by' => 'password; DROP TABLE users', 'orderBy' => 'id desc', 'order' => 'rand()', 'select' => '*'] as $key => $value) {
        $this->getJson('/api/v1/users?'.http_build_query([$key => $value]))->assertOk()->assertJsonPath('data', $reference);
    }
});

it('rejects a malformed identifier instead of failing', function () {
    $this->actingAs($this->w->manager);

    foreach (["x' OR 1=1 --", '../../etc/passwd', '%00', str_repeat('a', 5000)] as $id) {
        $this->getJson('/api/v1/users/'.rawurlencode($id))->assertNotFound();
        $this->getJson('/api/v1/registrations?'.http_build_query(['series_id' => $id]))->assertUnprocessable();
    }
});

it('stores HTML input as inert text and returns it only as JSON with protective headers', function () {
    $payload = '<script>alert(1)</script><img src=x onerror=alert(2)>';
    $this->actingAs($this->w->manager);

    $created = $this->postJson('/api/v1/news', ['title' => $payload, 'content' => $payload])->assertCreated();
    $response = $this->getJson('/api/v1/news/'.$created->json('data.id'))->assertOk();

    expect($response->json('data.title'))->toBe($payload)
        ->and($response->headers->get('Content-Type'))->toStartWith('application/json')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Security-Policy'))->toContain("default-src 'none'");
});

it('neutralizes spreadsheet formulas and keeps HTML inert in the CSV export', function () {
    $this->w->alice->update(['last_name' => '=HYPERLINK("http://evil.test","x")', 'first_name' => '<b>@SUM(1+1)</b>']);
    $this->w->bob->update(['last_name' => '+cmd|calc', 'first_name' => '-2+3']);

    $content = $this->actingAs($this->w->manager)->get('/api/v1/registrations/export?format=csv')->assertOk()->streamedContent();
    $rows = array_map(fn ($l) => str_getcsv($l, ';', '"', ''), preg_split('/\r\n/', rtrim(substr($content, 3), "\r\n")));
    $cells = collect($rows)->skip(1)->flatten();

    expect($cells->contains(fn ($c) => preg_match('/^[=+\-@\t\r]/', $c) === 1))->toBeFalse()
        ->and($cells)->toContain("'=HYPERLINK(\"http://evil.test\",\"x\")")->toContain("'+cmd|calc")->toContain("'-2+3")
        ->and($cells)->toContain('<b>@SUM(1+1)</b>');
    expect(Registration::count())->toBe(2);
});
