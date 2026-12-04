<?php

namespace App\Providers;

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
        if ($this->app->environment('production')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        \Illuminate\Support\Facades\View::composer('layouts.app', function ($view) {
            if (request()->is('kasir*')) {
                $user = auth('kasir')->user() ?? auth('web')->user();
            } elseif (request()->is('finance*')) {
                $user = auth('finance')->user() ?? auth('web')->user();
            } elseif (request()->is('karyawan*')) {
                $user = auth('karyawan')->user() ?? auth('web')->user();
            } elseif (request()->is('admin*')) {
                $user = auth('admin')->user() ?? auth('web')->user();
            } else {
                $user = auth('web')->user()
                    ?? auth('admin')->user()
                    ?? auth('finance')->user()
                    ?? auth('kasir')->user()
                    ?? auth('karyawan')->user()
                    ?? auth()->user();
            }

            if ($user) {
                $userNotifications = \App\Models\Notification::where('user_id', $user->id)
                    ->latest()
                    ->take(15)
                    ->get();
                $unreadNotificationsCount = \App\Models\Notification::where('user_id', $user->id)
                    ->unread()
                    ->count();

                $view->with(compact('userNotifications', 'unreadNotificationsCount'));
            }
        });
    }
}
