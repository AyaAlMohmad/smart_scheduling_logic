<?php

namespace App\Providers;

use App\Models\AppNotification;
use App\Models\User;
use App\Observers\AppNotificationObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        config(['webpush.vapid.subject' => config('webpush.vapid.subject') ?: config('app.url')]);
        User::deleting(fn ($user) => $user->pushSubscriptions()->delete());
        AppNotification::observe(AppNotificationObserver::class);
        //
    }
}
