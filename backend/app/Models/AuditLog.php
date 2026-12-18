<?php

namespace App\Models;

use App\Exceptions\ImmutableRecordException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Journal append-only : toute modification ou suppression depuis l'application est refusée. */
class AuditLog extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['actor_id', 'action', 'entity_type', 'entity_id', 'description', 'old_values', 'new_values'];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new ImmutableRecordException('Le journal d\'audit est en ajout seul.'));
        static::deleting(fn () => throw new ImmutableRecordException('Le journal d\'audit est en ajout seul.'));
    }
}
