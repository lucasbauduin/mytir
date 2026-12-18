<?php

// Processus de test de concurrence : annulation d'inscription ou de série, affiche OK ou le code d'erreur métier.
// Usage : php cancel-worker.php <start_at_microtime> <registration|series|competition> <uuid> <actor_uuid>

use App\Actions\Competition\CancelSeries;
use App\Actions\Registration\CancelRegistration;
use App\Enums\CompetitionStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\Registration;
use App\Models\Series;
use App\Models\User;
use App\Services\Competition\CompetitionLifecycle;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $startAt, $kind, $uuid, $actorUuid] = $argv;
$actor = User::query()->where('uuid', $actorUuid)->firstOrFail();
$model = ['series' => Series::class, 'competition' => Competition::class, 'registration' => Registration::class][$kind];
$target = $model::query()->where('uuid', $uuid)->firstOrFail();

while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    match ($kind) {
        'series' => $app->make(CancelSeries::class)($actor, $target),
        'competition' => $app->make(CompetitionLifecycle::class)->transition($actor, $target, CompetitionStatus::Cancelled),
        default => $app->make(CancelRegistration::class)($actor, $target),
    };
    echo 'OK';
} catch (DomainRuleException $e) {
    echo $e->errorCode;
} catch (Throwable $e) {
    echo 'ERROR '.$e::class.': '.$e->getMessage();
}
