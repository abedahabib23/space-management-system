<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StaffController;
use Illuminate\Support\Facades\Route;

// The app has no public landing page: the root opens the staff login
// (signed-in users are sent on to the dashboard by the login route's guest middleware).
Route::redirect('/', '/login');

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

require __DIR__.'/auth.php';
