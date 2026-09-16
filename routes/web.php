<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Editor\EstimateImageGenerationPriceController;
use App\Http\Controllers\Editor\ListImageGenerationsController;
use App\Http\Controllers\Editor\ListImageModelsController;
use App\Http\Controllers\Editor\ShowImageGenerationController;
use App\Http\Controllers\Editor\StartImageGenerationController;
use App\Livewire\App\Dashboard;
use App\Livewire\App\EditProfile;
use App\Livewire\App\Transactions;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Profile;
use App\Livewire\Chat\Chats;
use App\Livewire\Contacts;
use App\Livewire\Editor\ImageEditor;
use App\Livewire\Home;
use App\Livewire\Image\Images;
use App\Livewire\Legal\PersonalData;
use App\Livewire\Legal\Terms;
use App\Livewire\Prices;
use App\Livewire\Video\Videos;
use Illuminate\Support\Facades\Route;

Route::get(uri: '/', action: Home::class)->name('home');

Route::get(uri: '/legal/personal-data', action: PersonalData::class)->name('legal.personal-data');
Route::get(uri: '/legal/terms', action: Terms::class)->name('legal.terms');

Route::get(uri: '/prices', action: Prices::class)->name('prices');
Route::get(uri: '/contacts', action: Contacts::class)->name('contacts');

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
    Route::get(uri: '/editor', action: ImageEditor::class)->name('editor');
    Route::get(uri: '/images', action: Images::class)->name('images.index');
    Route::get(uri: '/images/{generation}', action: Images::class)->name('images.show');
    Route::get(uri: '/video', action: Videos::class)->name('videos.index');
    Route::get(uri: '/video/{generation}', action: Videos::class)->name('videos.show');
    Route::post(uri: '/logout', action: LogoutController::class)->name('logout');

    // JSON-контур редактора: им пользуется адаптер плагина генераций.
    Route::prefix('app/editor')->name('editor.')->group(function (): void {
        Route::get(uri: 'image-models', action: ListImageModelsController::class)->name('image-models');
        Route::post(uri: 'image-generations/estimate', action: EstimateImageGenerationPriceController::class)
            ->name('image-generations.estimate');
        Route::get(uri: 'image-generations', action: ListImageGenerationsController::class)
            ->name('image-generations.index');
        Route::post(uri: 'image-generations', action: StartImageGenerationController::class)
            ->name('image-generations.store');
        Route::get(uri: 'image-generations/{generationId}', action: ShowImageGenerationController::class)
            ->name('image-generations.show')
            ->whereNumber('generationId');
    });
});
