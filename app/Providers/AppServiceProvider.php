<?php

namespace App\Providers;

use App\Repositories\Directory;
use App\Repositories\Notices;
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
        \Illuminate\Support\Facades\View::composer('layouts.app', function (View $view): void {
            $memberships = app(Directory::class)->memberships(auth()->user(), true);
            $view->with('companies', $memberships->whereNull('deleted_at'));
            $view->with('unreadNotices', app(Notices::class)->inbox(auth()->user())->whereNull('n.read_at')->count());
            $view->with('hasDeletedCompanies', $memberships->contains(fn (object $company) => $company->deleted_at && in_array('admin', $company->permissions, true) && in_array('*', $company->branches, true)));
        });
    }
}
