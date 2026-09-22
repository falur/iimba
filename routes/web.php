<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\SocialCallbackController;
use App\Http\Controllers\Auth\SocialRedirectController;
use App\Http\Controllers\Payments\YooKassaNotificationController;
use App\Http\Controllers\Telegram\MiniAppEnterController;
use App\Http\Middleware\VerifyYooKassaNotificationSource;
use App\Livewire\App\Dashboard;
use App\Livewire\App\EditProfile;
use App\Livewire\App\Transactions;
use App\Livewire\Article\Articles;
use App\Livewire\Article\ShowArticle;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Profile;
use App\Livewire\Chat\Chats;
use App\Livewire\Contacts;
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

Route::get(uri: '/articles', action: Articles::class)->name('articles.index');
Route::get(uri: '/articles/{article:slug}', action: ShowArticle::class)->name('articles.show');

Route::get(uri: '/prices', action: Prices::class)->name('prices');
Route::get(uri: '/contacts', action: Contacts::class)->name('contacts');

// Одно из трёх входящих обращений извне. Подписи у уведомления нет, поэтому
// подлинность источника проверяет middleware по перечню сетей провайдера,
// а состояние платежа приложение всё равно спрашивает у API само.
Route::post(uri: '/payments/yookassa/notification', action: YooKassaNotificationController::class)
    ->middleware(VerifyYooKassaNotificationSource::class)
    ->name('payments.yookassa.notification');

// Экран, которым service worker отвечает на открытие страницы без сети.
// Страница статическая и без Livewire: офлайн его обновления не дойдут.
// Открыта всем — worker кладёт её в кэш на первом же посещении, до входа.
Route::view(uri: '/offline', view: 'offline')->name('offline');

// Встроенное приложение Telegram. Страницу-приёмник открывает браузер человека,
// поэтому она живёт в обычной группе `web` с сессией и проверкой CSRF. Данные
// запуска приходят якорем адреса и на сервер сами не попадают: страница забирает
// их у моста Telegram и передаёт вторым обращением.
Route::middleware('throttle:telegram-mini-app')->group(function (): void {
    Route::view(uri: '/telegram', view: 'telegram.entry')->name('telegram.entry');
    Route::post(uri: '/telegram/enter', action: MiniAppEnterController::class)->name('telegram.enter');
});

Route::middleware('guest')->group(function (): void {
    Route::get(uri: '/login', action: Login::class)->name('login');

    // Быстрый вход через соцсеть: обе стороны обмена — переадресации браузера,
    // а не страницы. Сегмент `{provider}` связывается значением перечисления,
    // поэтому чужое имя провайдера даёт 404 до контроллера. Частоту обращений
    // ограничивает точка входа: она бережёт канал, а не данные.
    Route::middleware('throttle:social-login')->group(function (): void {
        Route::get(uri: '/auth/{provider}/redirect', action: SocialRedirectController::class)
            ->name('auth.social.redirect');
        Route::get(uri: '/auth/{provider}/callback', action: SocialCallbackController::class)
            ->name('auth.social.callback');
    });
});

Route::middleware('auth')->group(function (): void {
    Route::get(uri: '/profile', action: Profile::class)->name('profile');
    Route::get(uri: '/app', action: Dashboard::class)->name('app');
    Route::get(uri: '/account/profile', action: EditProfile::class)->name('profile.edit');
    // Отложенные страницы: первый ответ приходит раскладкой со скелетоном,
    // а содержимое страница догружает вторым запросом. Считать историю
    // генераций, переписку и журнал операций ради первого ответа незачем —
    // переход стоил бы секунды ожидания на прежней странице.
    Route::get(uri: '/transactions', action: Transactions::class)->name('transactions')->defer();
    Route::get(uri: '/chats', action: Chats::class)->name('chats.index')->defer();
    Route::get(uri: '/chats/{chat}', action: Chats::class)->name('chats.show')->defer();
    Route::get(uri: '/images', action: Images::class)->name('images.index')->defer();
    Route::get(uri: '/images/{generation}', action: Images::class)->name('images.show')->defer();
    Route::get(uri: '/video', action: Videos::class)->name('videos.index')->defer();
    Route::get(uri: '/video/{generation}', action: Videos::class)->name('videos.show')->defer();
    Route::post(uri: '/logout', action: LogoutController::class)->name('logout');
});
