<?php

use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RuleController;
use App\Http\Controllers\TripController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => to_route(auth()->check() ? 'dashboard' : 'login'));
Route::middleware('auth')->group(function (): void {
    Route::get('/trips', [TripController::class, 'index'])->name('trips.index');
    Route::post('/trips', [TripController::class, 'create'])->name('trips.create');
    Route::get('/trips/{trip}', [TripController::class, 'show'])->whereNumber('trip')->name('trips.show');
    Route::put('/trips/{trip}', [TripController::class, 'save'])->name('trips.save');
    Route::post('/trips/{trip}/proof', [TripController::class, 'upload'])->name('trips.upload');
    Route::post('/trips/{trip}/submit', [TripController::class, 'submit'])->name('trips.submit');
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
