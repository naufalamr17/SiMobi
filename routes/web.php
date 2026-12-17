<?php

use App\Http\Controllers\ChangeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RosterController;
use App\Http\Controllers\RuleController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TripController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => to_route(auth()->check() ? 'dashboard' : 'login'));
Route::middleware('auth')->group(function (): void {
    Route::get('/documents/{document}', DocumentController::class)->whereNumber('document')->name('documents.download');
    Route::get('/companies/{company}/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::post('/companies/{company}/reports', [ReportController::class, 'budget'])->name('reports.budget');
    Route::get('/tasks/export', [ReportController::class, 'export'])->name('tasks.export');
    Route::get('/records/export', [ReportController::class, 'export'])->name('records.export');
    Route::get('/companies/{company}/roster', [RosterController::class, 'index'])->name('roster.index');
    Route::post('/companies/{company}/roster/preview', [RosterController::class, 'preview'])->name('roster.preview');
    Route::post('/companies/{company}/roster/import', [RosterController::class, 'store'])->name('roster.import');
    Route::post('/companies/{company}/roster/match', [RosterController::class, 'store'])->name('roster.match');
    Route::get('/changes', [ChangeController::class, 'index'])->name('changes.index');
    Route::get('/tasks/changes', [ChangeController::class, 'index'])->name('changes.review');
    Route::post('/changes', [ChangeController::class, 'store'])->name('changes.store');
    Route::post('/changes/{change}', [ChangeController::class, 'decide'])->name('changes.decide');
    Route::post('/tasks/{document}/actual', [TaskController::class, 'actual'])->whereNumber('document')->name('tasks.actual');
    Route::post('/tasks/{document}/link', [TaskController::class, 'link'])->whereNumber('document')->name('tickets.link');
    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('/records', [TaskController::class, 'index'])->name('records.index');
    Route::get('/tasks/{document}', [TaskController::class, 'show'])->whereNumber('document')->name('tasks.show');
    Route::post('/tasks/{document}', [TaskController::class, 'store'])->whereNumber('document')->name('tasks.store');
    Route::get('/tasks/{document}/file/{kind}', [TaskController::class, 'file'])->whereIn('kind', ['ticket', 'proof'])->name('tasks.file');
    Route::get('/trips', [TripController::class, 'index'])->name('trips.index');
    Route::post('/trips', [TripController::class, 'create'])->name('trips.create');
    Route::get('/trips/{trip}', [TripController::class, 'show'])->whereNumber('trip')->name('trips.show');
    Route::put('/trips/{trip}', [TripController::class, 'save'])->name('trips.save');
    Route::post('/trips/{trip}/proof', [TripController::class, 'upload'])->name('trips.upload');
    Route::post('/trips/{trip}/submit', [TripController::class, 'submit'])->name('trips.submit');
    Route::get('/companies/{company}/rules', [RuleController::class, 'index'])->name('rules.index');
    Route::post('/companies/{company}/rules', [RuleController::class, 'store'])->name('rules.store');
    Route::post('/companies/{company}/status', [RuleController::class, 'toggle'])->name('rules.status');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/companies/{company}/staff', [DirectoryController::class, 'staff'])->name('staff.index');
    Route::post('/companies/{company}/staff', [DirectoryController::class, 'grant'])->name('staff.grant');
    Route::get('/companies', [DirectoryController::class, 'index'])->name('companies.index');
    Route::post('/companies/{company?}', [DirectoryController::class, 'company'])->whereNumber('company')->name('companies.save');
    Route::post('/companies/{company}/employees/batch', [DirectoryController::class, 'batch'])->name('employees.batch');
    Route::get('/companies/{company}/employees/export', [DirectoryController::class, 'export'])->name('employees.export');
    Route::get('/companies/{company}/employees', [DirectoryController::class, 'employees'])->whereNumber('company')->name('employees.index');
    Route::post('/companies/{company}/employees/{employee?}', [DirectoryController::class, 'employee'])->whereNumber(['company', 'employee'])->name('employees.save');
});

require __DIR__.'/auth.php';
