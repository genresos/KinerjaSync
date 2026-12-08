<?php

use App\Http\Controllers\AttendanceSyncMonitoringController;
use App\Http\Controllers\KinerjaSyncController;
use Illuminate\Support\Facades\Route;

// Route::get('/', function () {
//     return view('welcome');
// });

Route::get('/', [AttendanceSyncMonitoringController::class, 'index'])
    ->name('monitoring.attendance-sync.index');
Route::redirect('/monitoring/attendance-sync', '/');
Route::get('/createbypass', [KinerjaSyncController::class, 'create'])->name('attendance.create');
Route::post('/store', [KinerjaSyncController::class, 'store'])->name('attendance.store');

