<?php

namespace App\Providers;

use App\Repositories\Directory;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View;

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
        \Illuminate\Support\Facades\View::composer(['layouts.app', 'dashboard'], function (View $view): void {
            $view->with('companies', app(Directory::class)->memberships(auth()->user()));
        });
    }
}
