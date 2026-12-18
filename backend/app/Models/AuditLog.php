<?php

namespace App\Models;

use App\Exceptions\ImmutableRecordException;
use App\Models\Builders\AuditLogBuilder;
use App\Services\Audit\SensitiveValueRedactor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Journal append-only : toute modification ou suppression depuis l'application est refusée. */
class AuditLog extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['actor_id', 'subject_user_id', 'action', 'entity_type', 'entity_id', 'description', 'old_values', 'new_values'];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function newEloquentBuilder($query): AuditLogBuilder
    {
        return new AuditLogBuilder($query);
    }

    protected static function booted(): void
    {
        static::creating(function (AuditLog $log) {
            $log->old_values = SensitiveValueRedactor::redact($log->old_values);
            $log->new_values = SensitiveValueRedactor::redact($log->new_values);
        });
        static::updating(fn () => throw new ImmutableRecordException('Le journal d\'audit est en ajout seul.'));
        static::deleting(fn () => throw new ImmutableRecordException('Le journal d\'audit est en ajout seul.'));
    }
}
