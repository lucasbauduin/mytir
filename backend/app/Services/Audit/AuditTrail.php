<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;

class AuditTrail
{
    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function record(User $actor, string $action, string $entityType, string $entityId, string $description, ?array $old = null, ?array $new = null): void
    {
        AuditLog::create([
            'actor_id' => $actor->id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'description' => $description,
            'old_values' => $old,
            'new_values' => $new,
        ]);
    }
}
