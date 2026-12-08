<?php

use App\Http\Controllers\AttendanceSyncMonitoringController;
use Illuminate\Support\Facades\Route;

// Route::get('/', function () {
//     return view('welcome');
// });

Route::get('/', [AttendanceSyncMonitoringController::class, 'index'])
    ->name('monitoring.attendance-sync.index');
Route::redirect('/monitoring/attendance-sync', '/');

