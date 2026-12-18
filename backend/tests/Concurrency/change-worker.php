<?php

// Processus de test de concurrence : changement de série, affiche OK ou le code d'erreur métier.
// Usage : php change-worker.php <start_at_microtime> <registration_uuid> <destination_series_uuid> <actor_uuid>

use App\Actions\Registration\ChangeRegistrationSeries;
use App\Exceptions\DomainRuleException;
use App\Models\Registration;
use App\Models\Series;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $startAt, $registrationUuid, $seriesUuid, $actorUuid] = $argv;
$registration = Registration::query()->where('uuid', $registrationUuid)->firstOrFail();
$series = Series::query()->where('uuid', $seriesUuid)->firstOrFail();
$actor = User::query()->where('uuid', $actorUuid)->firstOrFail();

while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    $app->make(ChangeRegistrationSeries::class)($actor, $registration->load('series.competitionDiscipline'), $series->load('competitionDiscipline'));
    echo 'OK';
} catch (DomainRuleException $e) {
    echo $e->errorCode;
} catch (Throwable $e) {
    echo 'ERROR '.$e::class.': '.$e->getMessage();
}
