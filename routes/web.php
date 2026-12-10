<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\SubscriberController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SubscriptionFreezeController;
use Illuminate\Support\Facades\Route;

// The app has no public landing page: the root opens the staff login
// (signed-in users are sent on to the dashboard by the login route's guest middleware).
Route::redirect('/', '/login');

// Language switch, for guests (sign-in pages) and staff alike.
Route::post('/locale', LocaleController::class)->name('locale.update');

// Model ids are numeric. Without this, /plans/abc reaches the query and PostgreSQL
// fails on the integer cast (500); with it the route doesn't match (404).
Route::pattern('freeze', '[0-9]+');
Route::pattern('payment', '[0-9]+');
Route::pattern('plan', '[0-9]+');
Route::pattern('subscriber', '[0-9]+');
Route::pattern('subscription', '[0-9]+');
Route::pattern('user', '[0-9]+');

Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'can:manage-staff'])->group(function () {
    Route::resource('staff', StaffController::class)->only(['index', 'create', 'store']);
    Route::patch('staff/{user}/deactivate', [StaffController::class, 'deactivate'])->name('staff.deactivate');
    Route::patch('staff/{user}/activate', [StaffController::class, 'activate'])->name('staff.activate');
    Route::delete('staff/{user}', [StaffController::class, 'destroy'])->name('staff.destroy');
    Route::patch('staff/{user}/restore', [StaffController::class, 'restore'])->name('staff.restore')->withTrashed();
});

Route::middleware('auth')->group(function () {
    Route::resource('subscribers', SubscriberController::class)->except(['destroy']);
});

// Delete and restore (D-38…D-41) sit under the existing Admin gates; the restore routes bind with withTrashed() and the controller returns 404 unless the record is deleted.
Route::middleware(['auth', 'can:toggle-subscriber'])->group(function () {
    Route::patch('subscribers/{subscriber}/activate', [SubscriberController::class, 'activate'])->name('subscribers.activate');
    Route::patch('subscribers/{subscriber}/deactivate', [SubscriberController::class, 'deactivate'])->name('subscribers.deactivate');
    Route::delete('subscribers/{subscriber}', [SubscriberController::class, 'destroy'])->name('subscribers.destroy');
    Route::patch('subscribers/{subscriber}/restore', [SubscriberController::class, 'restore'])->name('subscribers.restore')->withTrashed();
});

// The write group must come first: registered after the read group, plans/{plan} would shadow plans/create.
Route::middleware(['auth', 'can:manage-plans'])->group(function () {
    Route::resource('plans', PlanController::class)->only(['create', 'store', 'edit', 'update']);
    Route::patch('plans/{plan}/activate', [PlanController::class, 'activate'])->name('plans.activate');
    Route::patch('plans/{plan}/deactivate', [PlanController::class, 'deactivate'])->name('plans.deactivate');
    Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
    Route::patch('plans/{plan}/restore', [PlanController::class, 'restore'])->name('plans.restore')->withTrashed();
});

Route::middleware('auth')->group(function () {
    Route::resource('plans', PlanController::class)->only(['index', 'show']);
});

// Adding and collecting are nested under the subscriber, so subscriber_id comes from the bound model, never from input.
// Cancel, freeze, unfreeze and renew are shallow: the subscription already knows its subscriber.
// Any staff member may freeze, unfreeze and renew (SRS 2.4).
Route::middleware('auth')->group(function () {
    Route::get('subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
    Route::resource('subscribers.subscriptions', SubscriptionController::class)->only(['create', 'store']);
    Route::post('subscriptions/{subscription}/payments', [PaymentController::class, 'store'])->name('subscriptions.payments.store');
    Route::post('subscribers/{subscriber}/payments', [PaymentController::class, 'collect'])->name('subscribers.payments.collect');
    Route::post('subscriptions/{subscription}/freezes', [SubscriptionFreezeController::class, 'store'])->name('subscriptions.freezes.store');
    Route::patch('freezes/{freeze}/unfreeze', [SubscriptionFreezeController::class, 'unfreeze'])->name('freezes.unfreeze');
    Route::post('subscriptions/{subscription}/renew', [SubscriptionController::class, 'renew'])->name('subscriptions.renew');
});

Route::middleware(['auth', 'can:cancel-subscription'])->group(function () {
    Route::patch('subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel'])->name('subscriptions.cancel');
});

// Payments are never edited or deleted (BR-05); a wrong one is voided by an Admin.
Route::middleware(['auth', 'can:void-payment'])->group(function () {
    Route::patch('payments/{payment}/void', [PaymentController::class, 'void'])->name('payments.void');
});

require __DIR__.'/auth.php';
