
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\ContestController;
use App\Http\Controllers\Api\SubmissionController;
use App\Http\Controllers\Api\PaymentController;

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

// Create contest
Route::post('/contests', [ContestController::class, 'store'])
    ->middleware('firebase');

// Get all contests
Route::get('/contests', [ContestController::class, 'index']);

// Get single contest
Route::get('/contests/{id}', [ContestController::class, 'show']);

// Get my contests
Route::get('/my-contests', [ContestController::class, 'myContests'])
    ->middleware('firebase');

// Delete own contest
Route::delete('/contests/{id}', [ContestController::class, 'destroy'])
    ->middleware('firebase');

// Update own contest
Route::patch('/contests/{id}', [ContestController::class, 'update'])
    ->middleware('firebase');

// Admin: approve or reject contest
Route::patch('/pending-contests/{contestId}', [
    ContestController::class,
    'updateStatus'
])->middleware('firebase');

// Admin: delete contest
Route::delete('/admin/contests/{id}', [
    ContestController::class,
    'adminDestroy'
])->middleware('firebase');



// ================= SUBMISSION APIs =================
Route::post('/submissions/task', [SubmissionController::class, 'storeTask'])
    ->middleware('firebase');

Route::get('/submissions/check-registration', [SubmissionController::class, 'checkRegistration']);

Route::get('/contests/{contestId}/submissions', [SubmissionController::class, 'contestSubmissions']);



// ================= PAYMENT APIs =================
// Payment APIs
Route::post('/create-checkout-session', [PaymentController::class, 'createCheckoutSession']);

Route::get('/checkout-session/{sessionId}', [PaymentController::class, 'checkoutSession']);

Route::post('/payment-success', [PaymentController::class, 'paymentSuccess']);


// ================= TEST APIs =================
Route::get('/top-performers', [UserController::class, 'topPerformers']);

Route::get('/participate', [UserController::class, 'participate']);

Route::get('/winners', [UserController::class, 'winners']);

Route::patch('/declare-winner/{contestId}', [UserController::class, 'declareWinner'])
    ->middleware('firebase');