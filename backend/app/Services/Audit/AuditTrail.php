<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;

class AuditTrail
{
    /**
     * Enregistre une entrée ; un acteur null désigne le système (action automatique).
     * Le sujet est le compétiteur concerné par l'entrée (vue « Mon historique »), s'il y en a un.
     * Les valeurs sensibles sont masquées par le modèle AuditLog.
     *
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function record(?User $actor, string $action, string $entityType, string $entityId, string $description, ?array $old = null, ?array $new = null, ?User $subject = null): void
    {
        AuditLog::create([
            'actor_id' => $actor?->id,
            'subject_user_id' => $subject?->id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'description' => $description,
            'old_values' => $old,
            'new_values' => $new,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function recordSystem(string $action, string $entityType, string $entityId, string $description, ?array $old = null, ?array $new = null, ?User $subject = null): void
    {
        $this->record(null, $action, $entityType, $entityId, $description, $old, $new, $subject);
    }
}
