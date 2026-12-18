<?php

use Illuminate\Support\Facades\DB;

it('reports a healthy API with a reachable database', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertExactJson(['status' => 'ok', 'database' => 'up']);
});

it('reports a degraded state when the database is unreachable', function () {
    DB::shouldReceive('connection')->andThrow(new RuntimeException('down'));

    $this->getJson('/api/v1/health')
        ->assertStatus(503)
        ->assertExactJson(['status' => 'degraded', 'database' => 'down']);
});

it('runs on MariaDB', function () {
    expect(DB::connection()->getDriverName())->toBe('mariadb');
});
