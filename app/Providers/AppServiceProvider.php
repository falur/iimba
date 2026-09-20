<?php

declare(strict_types=1);

namespace App\Providers;

use App\Integrations\Contracts\ChatProvider;
use App\Integrations\Contracts\MediaProvider;
use App\Integrations\Contracts\MessengerProvider;
use App\Integrations\Contracts\PaymentProvider;
use App\Integrations\Fal\FalMediaProvider;
use App\Integrations\OpenRouter\OpenRouterChatProvider;
use App\Integrations\Telegram\TelegramMessengerProvider;
use App\Integrations\YooKassa\YooKassaPaymentProvider;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use RuntimeException;
use TallStackUi\Facades\TallStackUi;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->registerStatefulGuard();
        $this->registerLockProvider();
        $this->registerProviders();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiters();

        foreach (['form.input', 'form.textarea'] as $component) {
            TallStackUi::customize($component)
                ->block('input.base')
                ->replace(from: 'py-1.5', to: 'py-2.5')
                ->append('px-3');
        }

        TallStackUi::customize(component: 'form.input', scope: 'form.select-styled.input')
            ->block('input.base')
            ->replace(from: 'py-1.5', to: 'py-2.5')
            ->append('pl-3 pr-10');
    }

    /**
     * Ограничения частоты обращений: точка MCP и встроенное приложение Telegram.
     * Пределы живут именованными ограничителями, а не строками маршрутов: тогда
     * они читаются из настроек на каждом обращении, а не однажды при регистрации
     * маршрутов.
     */
    protected function configureRateLimiters(): void
    {
        RateLimiter::for(name: 'mcp', callback: static fn (Request $request): Limit => Limit::perMinute(
            config()->integer('articles.mcp_requests_per_minute'),
        )->by((string) $request->ip()));

        RateLimiter::for(name: 'telegram-mini-app', callback: static fn (Request $request): Limit => Limit::perMinute(
            config()->integer('telegram.mini_app_requests_per_minute'),
        )->by((string) $request->ip()));

        RateLimiter::for(name: 'telegram-webhook', callback: static fn (Request $request): Limit => Limit::perMinute(
            config()->integer('telegram.webhook_requests_per_minute'),
        )->by((string) $request->ip()));
    }

    /**
     * Guard сессии для внедрения зависимостью: контейнер такой контракт сам не разрешает,
     * а вход и выход из аккаунта нужны и в Actions, и в middleware.
     */
    protected function registerStatefulGuard(): void
    {
        $this->app->bind(abstract: StatefulGuard::class, concrete: static function (Application $app): StatefulGuard {
            $guard = $app->make(AuthFactory::class)->guard();

            if (! $guard instanceof StatefulGuard) {
                throw new RuntimeException('Guard по умолчанию не поддерживает вход с сессией.');
            }

            return $guard;
        });
    }

    /**
     * Хранилище именованных блокировок для внедрения зависимостью: контейнер
     * такой контракт сам не разрешает, а блокировка нужна там, где одну запись
     * могут одновременно завершать две задачи очереди.
     */
    protected function registerLockProvider(): void
    {
        $this->app->bind(abstract: LockProvider::class, concrete: static function (Application $app): LockProvider {
            $store = $app->make(CacheFactory::class)->store()->getStore();

            if (! $store instanceof LockProvider) {
                throw new RuntimeException('Хранилище кэша по умолчанию не поддерживает именованные блокировки.');
            }

            return $store;
        });
    }

    /**
     * Единственные реализации контрактов провайдеров: смена провайдера
     * не должна затрагивать биллинг и интерфейс.
     */
    protected function registerProviders(): void
    {
        $this->app->bind(abstract: ChatProvider::class, concrete: OpenRouterChatProvider::class);
        $this->app->bind(abstract: MediaProvider::class, concrete: FalMediaProvider::class);
        $this->app->bind(abstract: PaymentProvider::class, concrete: YooKassaPaymentProvider::class);
        $this->app->bind(abstract: MessengerProvider::class, concrete: TelegramMessengerProvider::class);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
