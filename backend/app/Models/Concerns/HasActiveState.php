<?php

namespace App\Models\Concerns;

use App\Exceptions\DomainRuleException;

/**
 * Garde-fou réutilisable : un référentiel inactif ne peut pas être rattaché à une nouvelle
 * entité (ex. nouvelle compétition, Phase 4) mais reste référencé dans l'historique.
 */
trait HasActiveState
{
    /** @throws DomainRuleException */
    public function assertActive(): void
    {
        if (! $this->is_active) {
            throw new DomainRuleException(static::INACTIVE_MESSAGE, static::INACTIVE_CODE);
        }
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
