<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\SocialCallbackController;
use App\Http\Controllers\Auth\SocialRedirectController;
use App\Http\Controllers\ImageEditor\GalleryImageDeleteController;
use App\Http\Controllers\ImageEditor\GalleryImageListController;
use App\Http\Controllers\ImageEditor\GalleryImageUploadController;
use App\Http\Controllers\ImageEditor\ImageGenerationListController;
use App\Http\Controllers\ImageEditor\ImageGenerationPriceController;
use App\Http\Controllers\ImageEditor\ImageGenerationStartController;
use App\Http\Controllers\ImageEditor\ImageGenerationStatusController;
use App\Http\Controllers\ImageEditor\ImageModelsController;
use App\Http\Controllers\ImageEditor\ProjectCreateController;
use App\Http\Controllers\ImageEditor\ProjectDeleteController;
use App\Http\Controllers\ImageEditor\ProjectListController;
use App\Http\Controllers\ImageEditor\ProjectRenameController;
use App\Http\Controllers\ImageEditor\ProjectSaveController;
use App\Http\Controllers\ImageEditor\ProjectShowController;
use App\Http\Controllers\ImageEditor\StockImageImportController;
use App\Http\Controllers\ImageEditor\StockImageListController;
use App\Http\Controllers\Payments\YooKassaNotificationController;
use App\Http\Controllers\Telegram\MiniAppEnterController;
use App\Http\Middleware\EnsureRouteRecordBelongsToUser;
use App\Http\Middleware\ValidateArticlePage;
use App\Http\Middleware\VerifyYooKassaNotificationSource;
use App\Livewire\App\Dashboard;
use App\Livewire\App\EditProfile;
use App\Livewire\App\Transactions;
use App\Livewire\Article\Articles;
use App\Livewire\Article\ShowArticle;
use App\Livewire\Audio\Audios;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Profile;
use App\Livewire\Chat\Chats;
use App\Livewire\Contacts;
use App\Livewire\DirectionPage;
use App\Livewire\DirectionsPage;
use App\Livewire\Home;
use App\Livewire\Image\Images;
use App\Livewire\ImageEditor\ImageEditor;
use App\Livewire\Legal\PersonalData;
use App\Livewire\Legal\Terms;
use App\Livewire\Video\Videos;
use App\Models\Article;
use App\Support\Seo\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get(uri: '/', action: Home::class)->name('home');
Route::get(uri: '/tools', action: DirectionsPage::class)->name('tools.index');
Route::get(uri: '/tools/{kind}', action: DirectionPage::class)
    ->whereIn(parameters: 'kind', values: ['chat', 'images', 'video', 'audio', 'image-editor'])
    ->name('tools.show');

Route::get(uri: '/legal/personal-data', action: PersonalData::class)->name('legal.personal-data');
Route::get(uri: '/legal/terms', action: Terms::class)->name('legal.terms');

Route::get(uri: '/articles', action: Articles::class)
    ->middleware(ValidateArticlePage::class)
    ->name('articles.index');
Route::get(uri: '/articles/{article:slug}', action: ShowArticle::class)
    ->name('articles.show')
    ->missing(static function (Request $request) {
        $slug = $request->route('article');
        $article = Article::query()
            ->join(table: 'article_slug_redirects', first: 'articles.id', operator: '=', second: 'article_slug_redirects.article_id')
            ->where(column: 'article_slug_redirects.slug', operator: '=', value: $slug)
            ->whereNotNull('articles.published_at')
            ->select('articles.*')
            ->first();

        abort_if(boolean: $article === null, code: 404);

        return redirect()->route(route: 'articles.show', parameters: ['article' => $article->slug], status: 301);
    });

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
Route::get(uri: '/offline', action: static function (Seo $seo): View {
    $seo->make(
        title: 'Нет соединения — ИИмба',
        description: 'Страница ИИмбы временно недоступна без сети.',
        keywords: 'нет соединения ИИмба',
        robots: 'noindex,follow',
        canonical: null,
        og: null,
        twitter: null,
    );

    return view('offline');
})->name('offline');

// Встроенное приложение Telegram. Страницу-приёмник открывает браузер человека,
// поэтому она живёт в обычной группе `web` с сессией и проверкой CSRF. Данные
// запуска приходят якорем адреса и на сервер сами не попадают: страница забирает
// их у моста Telegram и передаёт вторым обращением.
Route::middleware('throttle:telegram-mini-app')->group(function (): void {
    Route::get(uri: '/telegram', action: static function (Seo $seo): View {
        $seo->make(
            title: 'Вход через Telegram — ИИмба',
            description: 'Открытие кабинета ИИмбы в Telegram.',
            keywords: 'ИИмба в Telegram',
            robots: 'noindex,follow',
            canonical: null,
            og: null,
            twitter: null,
        );

        return view('telegram.entry');
    })->name('telegram.entry');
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
    Route::prefix('app')->group(function (): void {
        Route::get(uri: '/', action: Dashboard::class)->name('app');
        Route::get(uri: '/account/profile', action: EditProfile::class)->name('profile.edit');
        // Отложенные страницы: первый ответ приходит раскладкой со скелетоном,
        // а содержимое страница догружает вторым запросом. Считать историю
        // генераций, переписку и журнал операций ради первого ответа незачем —
        // переход стоил бы секунды ожидания на прежней странице.
        Route::get(uri: '/transactions', action: Transactions::class)->name('transactions')->defer();
        Route::get(uri: '/chats', action: Chats::class)->name('chats.index')->defer();
        Route::get(uri: '/images', action: Images::class)->name('images.index')->defer();
        Route::get(uri: '/video', action: Videos::class)->name('videos.index')->defer();
        Route::get(uri: '/audio', action: Audios::class)->name('audio.index')->defer();

        // Владельца записи в адресе проверяет маршрут, а не только страница:
        // страницы отложены, их `mount()` выполняется вторым запросом, и отказ
        // из него пришёл бы в ответ на догрузку — браузер остался бы с пустым
        // скелетоном вместо страницы «не найдено».
        Route::middleware(EnsureRouteRecordBelongsToUser::class)->group(function (): void {
            Route::get(uri: '/chats/{chat}', action: Chats::class)->name('chats.show')->defer();
            Route::get(uri: '/images/{generation}', action: Images::class)->name('images.show')->defer();
            Route::get(uri: '/video/{generation}', action: Videos::class)->name('videos.show')->defer();
            Route::get(uri: '/audio/{generation}', action: Audios::class)->name('audio.show')->defer();
        });

        // Страница редактора откладывания не просит: она отдаёт контейнеру настройки
        // монтирования, а содержимое холст запрашивает своим JSON-контуром сам.
        Route::get(uri: '/image-editor', action: ImageEditor::class)->name('image-editor');
        Route::post(uri: '/logout', action: LogoutController::class)->name('logout');
    });

    // JSON-контур редактора изображений. Живёт в пользовательском контуре, поэтому
    // наследует сессию, прекращение сессии заблокированного и требование
    // заполненного профиля; изменяющий запрос несёт токен CSRF страницы.
    Route::prefix('app/image-editor')->name('image-editor.')->group(function (): void {
        Route::get(uri: '/image-models', action: ImageModelsController::class)
            ->name('image-models');
        Route::post(uri: '/image-generations/estimate', action: ImageGenerationPriceController::class)
            ->name('image-generations.estimate');
        Route::get(uri: '/image-generations', action: ImageGenerationListController::class)
            ->name('image-generations.index');
        Route::post(uri: '/image-generations', action: ImageGenerationStartController::class)
            ->name('image-generations.store');
        Route::get(uri: '/image-generations/{generation}', action: ImageGenerationStatusController::class)
            ->name('image-generations.show');

        Route::get(uri: '/gallery-images', action: GalleryImageListController::class)
            ->name('gallery-images.index');
        Route::post(uri: '/gallery-images', action: GalleryImageUploadController::class)
            ->name('gallery-images.store');
        Route::delete(uri: '/gallery-images/{media}', action: GalleryImageDeleteController::class)
            ->name('gallery-images.destroy');

        Route::get(uri: '/stock-images', action: StockImageListController::class)
            ->name('stock-images.index');
        Route::post(uri: '/gallery-images/from-stock', action: StockImageImportController::class)
            ->name('gallery-images.from-stock');

        Route::get(uri: '/projects', action: ProjectListController::class)
            ->name('projects.index');
        Route::post(uri: '/projects', action: ProjectCreateController::class)
            ->name('projects.store');
        Route::get(uri: '/projects/{project}', action: ProjectShowController::class)
            ->name('projects.show');
        Route::put(uri: '/projects/{project}', action: ProjectSaveController::class)
            ->name('projects.update');
        Route::patch(uri: '/projects/{project}', action: ProjectRenameController::class)
            ->name('projects.rename');
        Route::delete(uri: '/projects/{project}', action: ProjectDeleteController::class)
            ->name('projects.destroy');
    });
});
