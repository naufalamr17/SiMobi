<?php

use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => to_route(auth()->check() ? 'dashboard' : 'login'));
Route::middleware('auth')->group(function (): void {
    Route::view('/dashboard', 'dashboard')->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/companies', [DirectoryController::class, 'index'])->name('companies.index');
    Route::post('/companies/{company?}', [DirectoryController::class, 'company'])->whereNumber('company')->name('companies.save');
    Route::get('/companies/{company}/employees', [DirectoryController::class, 'employees'])->whereNumber('company')->name('employees.index');
    Route::post('/companies/{company}/employees/{employee?}', [DirectoryController::class, 'employee'])->whereNumber(['company', 'employee'])->name('employees.save');
});

require __DIR__.'/auth.php';
