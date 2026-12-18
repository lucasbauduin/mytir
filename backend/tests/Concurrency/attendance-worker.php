<?php

// Processus de test de concurrence : saisie de présence, affiche OK ou le code d'erreur métier.
// Usage : php attendance-worker.php <start_at_microtime> <attendance> <registration_uuid> <actor_uuid> <value>

use App\Actions\Registration\RecordAttendance;
use App\Enums\AttendanceStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $startAt, , $uuid, $actorUuid, $value] = $argv;
$actor = User::query()->where('uuid', $actorUuid)->firstOrFail();
$registration = Registration::query()->where('uuid', $uuid)->firstOrFail();

while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    $app->make(RecordAttendance::class)($actor, $registration, AttendanceStatus::from($value));
    echo 'OK';
} catch (DomainRuleException $e) {
    echo $e->errorCode;
} catch (Throwable $e) {
    echo 'ERROR '.$e::class.': '.$e->getMessage();
}
