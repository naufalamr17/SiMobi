<?php

use App\Http\Controllers\ChangeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RosterController;
use App\Http\Controllers\RuleController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TripController;
use Illuminate\Support\Facades\Route;

foreach (['company', 'document', 'change', 'trip', 'proof', 'employee', 'audit', 'version', 'record'] as $key) {
    Route::pattern($key, '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');
}

Route::get('/', fn () => to_route(auth()->check() ? 'dashboard' : 'login'));
Route::middleware('auth')->group(function (): void {
    Route::get('/history', [HistoryController::class, 'index'])->name('history.index');
    Route::get('/companies/{company}/history', [HistoryController::class, 'index'])->name('history.company');
    Route::delete('/companies/{company}/records/{subject}/{record}', [HistoryController::class, 'destroy'])->whereUuid('record')->name('history.destroy');
    Route::post('/companies/{company}/history/{audit}/undo', [HistoryController::class, 'undo'])->whereUuid('audit')->name('history.undo');
    Route::get('/documents/{document}', DocumentController::class)->whereUuid('document')->name('documents.download');
    Route::get('/companies/{company}/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/companies/{company}/reports/export', [ReportController::class, 'financialExport'])->name('reports.export');
    Route::post('/companies/{company}/reports', [ReportController::class, 'budget'])->name('reports.budget');
    Route::get('/tasks/export', [ReportController::class, 'export'])->name('tasks.export');
    Route::get('/records/export', [ReportController::class, 'export'])->name('records.export');
    Route::get('/companies/{company}/roster', [RosterController::class, 'index'])->name('roster.index');
    Route::get('/companies/{company}/roster/export', [RosterController::class, 'export'])->name('roster.export');
    Route::post('/companies/{company}/roster/cost', [RosterController::class, 'store'])->name('roster.cost');
    Route::post('/companies/{company}/roster/preview', [RosterController::class, 'preview'])->name('roster.preview');
    Route::post('/companies/{company}/roster/import', [RosterController::class, 'store'])->name('roster.import');
    Route::post('/companies/{company}/roster/match', [RosterController::class, 'store'])->name('roster.match');
    Route::get('/changes', [ChangeController::class, 'index'])->name('changes.index');
    Route::get('/tasks/changes', [ChangeController::class, 'index'])->name('changes.review');
    Route::post('/changes', [ChangeController::class, 'store'])->name('changes.store');
    Route::post('/changes/draft', [ChangeController::class, 'draft'])->name('changes.draft');
    Route::get('/changes/{change}/evidence/{proof}', [ChangeController::class, 'evidence'])->name('changes.evidence');
    Route::post('/trips/{trip}/evidence', [TripController::class, 'upload'])->name('changes.upload');
    Route::post('/changes/{change}', [ChangeController::class, 'decide'])->name('changes.decide');
    Route::post('/tasks/{document}/actual', [TaskController::class, 'actual'])->whereUuid('document')->name('tasks.actual');
    Route::post('/tasks/{document}/link', [TaskController::class, 'link'])->whereUuid('document')->name('tickets.link');
    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('/records', [TaskController::class, 'index'])->name('records.index');
    Route::get('/tasks/{document}', [TaskController::class, 'show'])->whereUuid('document')->name('tasks.show');
    Route::post('/tasks/{document}', [TaskController::class, 'store'])->whereUuid('document')->name('tasks.store');
    Route::get('/tasks/{document}/file/{kind}', [TaskController::class, 'file'])->whereIn('kind', ['ticket', 'proof'])->name('tasks.file');
    Route::get('/trips', [TripController::class, 'index'])->name('trips.index');
    Route::post('/trips', [TripController::class, 'create'])->name('trips.create');
    Route::get('/trips/{trip}', [TripController::class, 'show'])->whereUuid('trip')->name('trips.show');
    Route::get('/trips/{trip}/session', [TripController::class, 'session'])->name('trips.session');
    Route::post('/trips/{trip}/copy', [TripController::class, 'copy'])->middleware('throttle:10,1')->name('trips.copy');
    Route::put('/trips/{trip}', [TripController::class, 'save'])->name('trips.save');
    Route::post('/trips/{trip}/proof', [TripController::class, 'upload'])->name('trips.upload');
    Route::post('/trips/{trip}/submit', [TripController::class, 'submit'])->name('trips.submit');
    Route::post('/companies/{company}/rules/{version}/templates', [DocumentController::class, 'release'])->whereUuid('version')->name('rules.templates');
    Route::get('/companies/{company}/rules', [RuleController::class, 'index'])->name('rules.index');
    Route::post('/companies/{company}/rules', [RuleController::class, 'store'])->name('rules.store');
    Route::post('/companies/{company}/rules/delegate/{document}', [RuleController::class, 'delegate'])->name('rules.delegate');
    Route::post('/companies/{company}/status', [RuleController::class, 'toggle'])->name('rules.status');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/notifications', [NoticeController::class, 'index'])->name('notices.index');
    Route::post('/notifications/{notice}', [NoticeController::class, 'open'])->whereUuid('notice')->name('notices.open');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/companies/{company}/staff/export', [DirectoryController::class, 'staffExport'])->name('staff.export');
    Route::get('/users', [DirectoryController::class, 'staff'])->name('workspace.users.index');
    Route::get('/staff', fn () => to_route('workspace.users.index', request()->query()))->name('staff.index');
    Route::get('/companies/{company}/staff', [DirectoryController::class, 'staff'])->name('staff.company');
    Route::post('/companies/{company}/staff', [DirectoryController::class, 'grant'])->name('staff.grant');
    Route::put('/companies/{company}/staff/roles', [DirectoryController::class, 'roles'])->name('staff.roles');
    Route::get('/companies', [DirectoryController::class, 'index'])->name('companies.index');
    Route::post('/companies/{company?}', [DirectoryController::class, 'company'])->whereUuid('company')->name('companies.save');
    Route::post('/companies/{company}/employees/batch', [DirectoryController::class, 'batch'])->name('employees.batch');
    Route::get('/companies/{company}/employees/export', [DirectoryController::class, 'export'])->name('employees.export');
    Route::get('/employees', [DirectoryController::class, 'employees'])->name('employees.index');
    Route::get('/companies/{company}/employees', [DirectoryController::class, 'employees'])->name('employees.company');
    Route::post('/companies/{company}/employees/{employee?}', [DirectoryController::class, 'employee'])->whereUuid(['company', 'employee'])->name('employees.save');
});

require __DIR__.'/auth.php';
