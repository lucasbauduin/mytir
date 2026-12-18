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
