<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LogoutController;
use App\Livewire\App\Dashboard;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Profile;
use App\Livewire\Home;
use App\Livewire\Legal\PersonalData;
use App\Livewire\Legal\Terms;
use Illuminate\Support\Facades\Route;

Route::get('/', Home::class)->name('home');

Route::get('/legal/personal-data', PersonalData::class)->name('legal.personal-data');
Route::get('/legal/terms', Terms::class)->name('legal.terms');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', Login::class)->name('login');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/profile', Profile::class)->name('profile');
    Route::get('/app', Dashboard::class)->name('app');
    Route::post('/logout', LogoutController::class)->name('logout');
});
