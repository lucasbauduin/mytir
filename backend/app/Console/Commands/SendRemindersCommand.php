<?php

namespace App\Console\Commands;

use App\Services\Reminder\ReminderDispatcher;
use Illuminate\Console\Command;

class SendRemindersCommand extends Command
{
    protected $signature = 'reminders:send';

    protected $description = 'Envoie les rappels de série échus (J-7, H-48, veille au soir), sans doublon';

    public function handle(ReminderDispatcher $dispatcher): int
    {
        $this->info($dispatcher->dispatchDue().' rappel(s) créé(s).');

        return self::SUCCESS;
    }
}
