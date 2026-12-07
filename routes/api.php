<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\UserController;

Route::post('/users', [UserController::class, 'store']);

Route::get('/users/role', [UserController::class, 'role'])
    ->middleware('firebase');

Route::get('/users', [UserController::class, 'index'])
    ->middleware('firebase');

Route::patch('/users/role/{id}', [UserController::class, 'updateRole'])
    ->middleware('firebase');

Route::patch('/users/apply-creator/{email}', [UserController::class, 'applyCreator'])
    ->middleware('firebase');

Route::get('/top-performers', [UserController::class, 'topPerformers']);

Route::get('/participate', [UserController::class, 'participate']);

Route::get('/winners', [UserController::class, 'winners']);

Route::patch('/declare-winner/{contestId}', [
    UserController::class,
    'declareWinner'
])->middleware('firebase');

Route::get('/contests/{id}', [UserController::class, 'showContest']);

Route::get('/my-contests', [UserController::class, 'myContests'])
    ->middleware('firebase');


Route::delete('/contests/{id}', [UserController::class, 'deleteContest'])
    ->middleware('firebase');

Route::patch('/contests/{id}', [UserController::class, 'updateContest'])
    ->middleware('firebase');