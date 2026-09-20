<?php

declare(strict_types=1);

namespace App\Providers;

use App\Integrations\Contracts\ChatProvider;
use App\Integrations\Contracts\MediaProvider;
use App\Integrations\Contracts\PaymentProvider;
use App\Integrations\Contracts\StockImageProvider;
use App\Integrations\Fal\FalMediaProvider;
use App\Integrations\OpenRouter\OpenRouterChatProvider;
use App\Integrations\Pixabay\PixabayStockImageProvider;
use App\Integrations\YooKassa\YooKassaPaymentProvider;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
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
        $this->app->bind(abstract: StockImageProvider::class, concrete: PixabayStockImageProvider::class);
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
