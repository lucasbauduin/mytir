<?php

namespace App\Http\Resources;

use App\Enums\RegistrationCancellationReason;
use App\Models\Registration;
use Illuminate\Http\Request;

/**
 * Inscription et sa chronologie (REGLES_METIER §13). L'origine ne désigne jamais le gestionnaire ;
 * son identité et le commentaire interne ne sont fournis qu'à la gestion sportive (RegistrationResource).
 *
 * @mixin Registration
 */
class RegistrationHistoryResource extends RegistrationResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $events = [[
            'type' => 'REGISTERED',
            'at' => $this->created_at->toIso8601String(),
            'origin' => $this->created_by === $this->user_id ? 'COMPETITOR' : 'SPORTS_MANAGEMENT',
        ]];

        if ($this->cancelled_at !== null) {
            $reason = RegistrationCancellationReason::from($this->cancellation_reason);
            $events[] = [
                'type' => 'CANCELLED',
                'at' => $this->cancelled_at->toIso8601String(),
                'origin' => $reason->origin(),
                'reason' => $reason->value,
            ];
        }

        return [...parent::toArray($request), 'events' => $events];
    }
}
