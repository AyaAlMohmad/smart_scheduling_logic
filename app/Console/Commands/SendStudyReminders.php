<?php

namespace App\Console\Commands;

use App\Services\StudyReminderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('study:remind')]
#[Description('Create due-task and upcoming study-session reminders')]
class SendStudyReminders extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(StudyReminderService $reminders): int
    {
        $this->info('Created '.$reminders->generate().' reminders.');
        //

        return self::SUCCESS;
    }
}
