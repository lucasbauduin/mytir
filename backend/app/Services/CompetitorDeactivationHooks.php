<?php

namespace App\Services;

use App\Contracts\CompetitorDeactivationHandler;
use App\Models\User;
use Illuminate\Contracts\Container\Container;

/** Exécute les handlers étiquetés `competitor.deactivation` ; aucun n'est enregistré en Phase 2. */
class CompetitorDeactivationHooks
{
    public const TAG = 'competitor.deactivation';

    public function __construct(private readonly Container $container) {}

    public function run(User $competitor): void
    {
        foreach ($this->container->tagged(self::TAG) as $handler) {
            /** @var CompetitorDeactivationHandler $handler */
            $handler->handle($competitor);
        }
    }
}
