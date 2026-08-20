<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\KinerjaSyncController;

// Route::get('/', function () {
//     return view('welcome');
// });

Route::get('/', [KinerjaSyncController::class, 'main']);
Route::get('/create', [KinerjaSyncController::class, 'create'])->name('attendance.create');
Route::post('/store', [KinerjaSyncController::class, 'store'])->name('attendance.store');

