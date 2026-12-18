<?php

// Processus de test de concurrence : tente une inscription et affiche OK ou le code d'erreur métier.
// Usage : php register-worker.php <start_at_microtime> <series_uuid> <competitor_uuid> <actor_uuid>

use App\Actions\Registration\RegisterToSeries;
use App\Exceptions\DomainRuleException;
use App\Models\Series;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $startAt, $seriesUuid, $competitorUuid, $actorUuid] = $argv;
$series = Series::query()->where('uuid', $seriesUuid)->firstOrFail();
$competitor = User::query()->where('uuid', $competitorUuid)->firstOrFail();
$actor = User::query()->where('uuid', $actorUuid)->firstOrFail();

while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    $app->make(RegisterToSeries::class)($actor, $series, $competitor);
    echo 'OK';
} catch (DomainRuleException $e) {
    echo $e->errorCode;
} catch (Throwable $e) {
    echo 'ERROR '.$e::class.': '.$e->getMessage();
}
