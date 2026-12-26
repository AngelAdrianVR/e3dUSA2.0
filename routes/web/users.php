<?php

use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::resource('users', UserController::class)->middleware('auth');
Route::post('users-get-unseen-messages', [UserController::class, 'getUnseenMessages'])->middleware('auth')->name('users.get-unseen-messages');
Route::put('users-change-status/{user}', [UserController::class, 'changeStatus'])->middleware('auth')->name('users.change-status');
Route::put('users-toggle-rigid-schedule/{user}', [UserController::class, 'toggleRigidSchedule'])->middleware('auth')->name('users.toggle-rigid-schedule');
Route::get('users/{user}/settlement', [UserController::class, 'settlement'])->middleware('auth')->name('users.settlement');
Route::get('users/{user}/vacation-format', [UserController::class, 'vacationFormat'])->middleware('auth')->name('users.vacation-format');