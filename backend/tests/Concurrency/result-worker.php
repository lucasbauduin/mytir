<?php

// Processus de test de concurrence : saisie de résultat, affiche OK ou le code d'erreur métier.
// Usage : php result-worker.php <start_at_microtime> <result> <registration_uuid> <actor_uuid> <score>

use App\Actions\Registration\RecordResult;
use App\Exceptions\DomainRuleException;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $startAt, , $uuid, $actorUuid, $score] = $argv;
$actor = User::query()->where('uuid', $actorUuid)->firstOrFail();
$registration = Registration::query()->where('uuid', $uuid)->firstOrFail();

while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    $app->make(RecordResult::class)($actor, $registration, $score);
    echo 'OK';
} catch (DomainRuleException $e) {
    echo $e->errorCode;
} catch (Throwable $e) {
    echo 'ERROR '.$e::class.': '.$e->getMessage();
}
