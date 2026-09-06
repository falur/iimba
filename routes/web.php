<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LogoutController;
use App\Livewire\App\Dashboard;
use App\Livewire\App\EditProfile;
use App\Livewire\App\Transactions;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Profile;
use App\Livewire\Chat\Chats;
use App\Livewire\Home;
use App\Livewire\Legal\PersonalData;
use App\Livewire\Legal\Terms;
use Illuminate\Support\Facades\Route;

Route::get(uri: '/', action: Home::class)->name('home');

Route::get(uri: '/legal/personal-data', action: PersonalData::class)->name('legal.personal-data');
Route::get(uri: '/legal/terms', action: Terms::class)->name('legal.terms');

Route::middleware('guest')->group(function (): void {
    Route::get(uri: '/login', action: Login::class)->name('login');
});

Route::middleware('auth')->group(function (): void {
    Route::get(uri: '/profile', action: Profile::class)->name('profile');
    Route::get(uri: '/app', action: Dashboard::class)->name('app');
    Route::get(uri: '/account/profile', action: EditProfile::class)->name('profile.edit');
    Route::get(uri: '/transactions', action: Transactions::class)->name('transactions');
    Route::get(uri: '/chats', action: Chats::class)->name('chats.index');
    Route::get(uri: '/chats/{chat}', action: Chats::class)->name('chats.show');
    Route::post(uri: '/logout', action: LogoutController::class)->name('logout');
});
