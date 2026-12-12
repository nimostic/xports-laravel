
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\UserController;

// ================= USER APIs =================

// Register user
Route::post('/users', [UserController::class, 'store']);

// Get logged-in user's role
Route::get('/users/role', [UserController::class, 'role'])
    ->middleware('firebase');

// Get all users (Admin)
Route::get('/users', [UserController::class, 'index'])
    ->middleware('firebase');

// Delete user
Route::delete('/users/{id}', [UserController::class, 'destroy'])
    ->middleware('firebase');

// Update user role (Admin)
Route::patch('/users/role/{id}', [UserController::class, 'updateRole'])
    ->middleware('firebase');

// Apply for creator
Route::patch('/users/apply-creator/{email}', [UserController::class, 'applyCreator'])
    ->middleware('firebase');

// Admin dashboard statistics
Route::get('/admin-stats', [UserController::class, 'adminStats'])
    ->middleware('firebase');


// ================= CONTEST APIs =================
