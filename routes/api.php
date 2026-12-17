<?php

use App\Http\Controllers\Api\TravelController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'throttle:90,1'])->controller(TravelController::class)->group(function (): void {
    Route::get('documentation', 'documentation')->name('api.documentation');
    Route::get('openapi.json', 'documentation')->name('api.schema');
    Route::prefix('v2')->group(function (): void {
        Route::get('trips/{id}/status', 'status')->whereNumber('id')->name('tripStatus');
        Route::post('tickets/{id}/decisions', 'ticket')->whereNumber('id')->name('ticketDecision');
        Route::post('change-requests', 'propose')->name('proposeChange');
        Route::post('change-requests/{id}/decisions', 'review')->whereNumber('id')->name('reviewChange');
    });
});
