<?php

use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RuleController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => to_route(auth()->check() ? 'dashboard' : 'login'));
Route::middleware('auth')->group(function (): void {
    Route::get('/companies/{company}/rules', [RuleController::class, 'index'])->name('rules.index');
    Route::post('/companies/{company}/rules', [RuleController::class, 'store'])->name('rules.store');
    Route::post('/companies/{company}/status', [RuleController::class, 'toggle'])->name('rules.status');
    Route::view('/dashboard', 'dashboard')->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/companies', [DirectoryController::class, 'index'])->name('companies.index');
    Route::post('/companies/{company?}', [DirectoryController::class, 'company'])->whereNumber('company')->name('companies.save');
    Route::get('/companies/{company}/employees', [DirectoryController::class, 'employees'])->whereNumber('company')->name('employees.index');
    Route::post('/companies/{company}/employees/{employee?}', [DirectoryController::class, 'employee'])->whereNumber(['company', 'employee'])->name('employees.save');
});

require __DIR__.'/auth.php';
