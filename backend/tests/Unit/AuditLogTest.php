<?php

use App\Exceptions\ImmutableRecordException;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeAudit(): AuditLog
{
    return AuditLog::create([
        'action' => 'TEST', 'entity_type' => 'user', 'entity_id' => 'x', 'description' => 'd',
    ]);
}

it('is append-only from the application', function () {
    $log = makeAudit();

    expect(fn () => $log->update(['description' => 'autre']))->toThrow(ImmutableRecordException::class)
        ->and(fn () => $log->delete())->toThrow(ImmutableRecordException::class);
});

it('uses UUID v7 public identifiers', function () {
    expect(makeAudit()->uuid)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/');
});

it('refuses bulk updates and deletions through the query builder', function () {
    makeAudit();

    expect(fn () => AuditLog::query()->update(['description' => 'x']))->toThrow(ImmutableRecordException::class)
        ->and(fn () => AuditLog::query()->delete())->toThrow(ImmutableRecordException::class)
        ->and(fn () => AuditLog::query()->upsert([['uuid' => 'u']], ['uuid']))->toThrow(ImmutableRecordException::class)
        ->and(AuditLog::count())->toBe(1);
});

it('masks sensitive keys recursively and keeps the rest', function () {
    $log = AuditLog::create([
        'action' => 'T', 'entity_type' => 'user', 'entity_id' => 'x', 'description' => 'd',
        'old_values' => ['password' => 'p', 'email' => 'a@b.c'],
        'new_values' => ['nested' => ['reset_token' => 't', 'API_KEY' => 'k', 'name' => 'n'], 'status' => 'ACTIVE'],
    ])->refresh();

    expect($log->old_values)->toBe(['password' => '[REDACTED]', 'email' => 'a@b.c'])
        ->and($log->new_values)->toBe(['nested' => ['reset_token' => '[REDACTED]', 'API_KEY' => '[REDACTED]', 'name' => 'n'], 'status' => 'ACTIVE']);
});
