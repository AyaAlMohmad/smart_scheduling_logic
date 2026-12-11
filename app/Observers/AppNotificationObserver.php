<?php

namespace App\Observers;

use App\Models\AppNotification;
use App\Notifications\StudyAlert;

class AppNotificationObserver
{
    /**
     * Handle the AppNotification "created" event.
     */
    public function created(AppNotification $appNotification): void
    {
        $user = $appNotification->user;
        if (config('webpush.vapid.public_key') && config('webpush.vapid.private_key') && $user->pushSubscriptions()->exists()) {
            $user->notify((new StudyAlert($appNotification->title, $appNotification->message, $appNotification->target ?? 'dashboard', $appNotification->id))->afterCommit());
        }
        //
    }

    /**
     * Handle the AppNotification "updated" event.
     */
    public function updated(AppNotification $appNotification): void
    {
        //
    }

    /**
     * Handle the AppNotification "deleted" event.
     */
    public function deleted(AppNotification $appNotification): void
    {
        //
    }

    /**
     * Handle the AppNotification "restored" event.
     */
    public function restored(AppNotification $appNotification): void
    {
        //
    }

    /**
     * Handle the AppNotification "force deleted" event.
     */
    public function forceDeleted(AppNotification $appNotification): void
    {
        //
    }
}
