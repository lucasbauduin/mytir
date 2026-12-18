<?php

namespace App\Services;

use App\Contracts\CompetitorDeactivationHandler;
use App\Models\User;
use Illuminate\Contracts\Container\Container;

/** Exécute les handlers étiquetés `competitor.deactivation` ; `CancelFutureRegistrations` est enregistré par `AppServiceProvider`. */
class CompetitorDeactivationHooks
{
    public const TAG = 'competitor.deactivation';

    public function __construct(private readonly Container $container) {}

    public function run(User $competitor, User $actor): void
    {
        foreach ($this->container->tagged(self::TAG) as $handler) {
            /** @var CompetitorDeactivationHandler $handler */
            $handler->handle($competitor, $actor);
        }
    }
}
