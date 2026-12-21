<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\SchoolDataController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app');
Route::view('/login', 'app');

Route::get('/api/me', [AuthController::class, 'me']);
Route::post('/api/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/api/login', [AuthController::class, 'login'])->middleware('throttle:8,1');
Route::post('/api/logout', [AuthController::class, 'logout'])->middleware('auth');

Route::middleware('auth')->group(function () {
    Route::get('/api/snapshot', [SchoolDataController::class, 'snapshot']);
    Route::get('/api/reports/bulletin', [SchoolDataController::class, 'bulletin']);
    Route::get('/api/{resource}', [SchoolDataController::class, 'index']);
    Route::post('/api/{resource}', [SchoolDataController::class, 'store']);
    Route::put('/api/{resource}/{id}', [SchoolDataController::class, 'update'])->whereNumber('id');
    Route::delete('/api/{resource}/{id}', [SchoolDataController::class, 'destroy'])->whereNumber('id');
});
