<?php

use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\SubscriberController;
use Illuminate\Support\Facades\Route;

// The app has no public landing page: the root opens the staff login
// (signed-in users are sent on to the dashboard by the login route's guest middleware).
Route::redirect('/', '/login');

// Language switch, for guests (sign-in pages) and staff alike.
Route::post('/locale', LocaleController::class)->name('locale.update');

// Model ids are numeric. Without this, /plans/abc reaches the query and PostgreSQL
// fails on the integer cast (500); with it the route doesn't match (404).
Route::pattern('plan', '[0-9]+');
Route::pattern('subscriber', '[0-9]+');
Route::pattern('user', '[0-9]+');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'can:manage-staff'])->group(function () {
    Route::resource('staff', StaffController::class)->only(['index', 'create', 'store']);
    Route::patch('staff/{user}/deactivate', [StaffController::class, 'deactivate'])->name('staff.deactivate');
});

Route::middleware('auth')->group(function () {
    Route::resource('subscribers', SubscriberController::class)->except(['destroy']);
});

Route::middleware(['auth', 'can:toggle-subscriber'])->group(function () {
    Route::patch('subscribers/{subscriber}/activate', [SubscriberController::class, 'activate'])->name('subscribers.activate');
    Route::patch('subscribers/{subscriber}/deactivate', [SubscriberController::class, 'deactivate'])->name('subscribers.deactivate');
});

// The write group must come first: registered after the read group, plans/{plan} would shadow plans/create.
Route::middleware(['auth', 'can:manage-plans'])->group(function () {
    Route::resource('plans', PlanController::class)->only(['create', 'store', 'edit', 'update']);
    Route::patch('plans/{plan}/activate', [PlanController::class, 'activate'])->name('plans.activate');
    Route::patch('plans/{plan}/deactivate', [PlanController::class, 'deactivate'])->name('plans.deactivate');
});

Route::middleware('auth')->group(function () {
    Route::resource('plans', PlanController::class)->only(['index', 'show']);
});

require __DIR__.'/auth.php';
