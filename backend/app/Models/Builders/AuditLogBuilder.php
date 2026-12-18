<?php

namespace App\Models\Builders;

use App\Exceptions\ImmutableRecordException;
use Illuminate\Database\Eloquent\Builder;

/**
 * @template TModel of \App\Models\AuditLog
 *
 * @extends Builder<TModel>
 */
class AuditLogBuilder extends Builder
{
    public function update(array $values)
    {
        throw new ImmutableRecordException('Le journal d\'audit est en ajout seul.');
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw new ImmutableRecordException('Le journal d\'audit est en ajout seul.');
    }

    public function delete()
    {
        throw new ImmutableRecordException('Le journal d\'audit est en ajout seul.');
    }

    public function forceDelete()
    {
        throw new ImmutableRecordException('Le journal d\'audit est en ajout seul.');
    }
}
