<?php

use App\Http\Controllers\AttendanceSyncMonitoringController;
use App\Http\Controllers\KinerjaSyncController;
use Illuminate\Support\Facades\Route;

// Route::get('/', function () {
//     return view('welcome');
// });

Route::get('/', [KinerjaSyncController::class, 'main']);
Route::get('/monitoring/attendance-sync', [AttendanceSyncMonitoringController::class, 'index'])
    ->name('monitoring.attendance-sync.index');
Route::get('/create', [KinerjaSyncController::class, 'create'])->name('attendance.create');
Route::post('/store', [KinerjaSyncController::class, 'store'])->name('attendance.store');

