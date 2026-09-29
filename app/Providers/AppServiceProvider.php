<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\SocialProvider;
use App\Integrations\Contracts\ChatProvider;
use App\Integrations\Contracts\MediaProvider;
use App\Integrations\Contracts\MessengerProvider;
use App\Integrations\Contracts\PaymentProvider;
use App\Integrations\Contracts\SocialIdentityProvider;
use App\Integrations\Contracts\StockImageProvider;
use App\Integrations\Fal\FalMediaProvider;
use App\Integrations\OpenRouter\OpenRouterChatProvider;
use App\Integrations\Pixabay\PixabayStockImageProvider;
use App\Integrations\Socialite\SocialiteIdentityProvider;
use App\Integrations\Telegram\TelegramMessengerProvider;
use App\Integrations\YooKassa\YooKassaPaymentProvider;
use App\Support\Seo\Seo;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use RuntimeException;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\VKID\Provider as VkIdProvider;
use SocialiteProviders\Yandex\Provider as YandexProvider;
use TallStackUi\Facades\TallStackUi;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(Seo::class);
        $this->registerStatefulGuard();
        $this->registerLockProvider();
        $this->registerProviders();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Blade::directive(name: 'seo', handler: static fn (?string $expression): string => '<?php echo app(\\App\\Support\\Seo\\Seo::class)->render(); ?>');
        $this->configureDefaults();
        $this->configureRateLimiters();
        $this->registerSocialiteDrivers();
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
     * Ограничения частоты обращений: точка MCP, быстрый вход через соцсети
     * и встроенное приложение Telegram.
     * Пределы живут именованными ограничителями, а не строками маршрутов: тогда
     * они читаются из настроек на каждом обращении, а не однажды при регистрации
     * маршрутов.
     */
    protected function configureRateLimiters(): void
    {
        RateLimiter::for(name: 'mcp', callback: static fn (Request $request): Limit => Limit::perMinute(
            config()->integer('articles.mcp_requests_per_minute'),
        )->by((string) $request->ip()));

        RateLimiter::for(name: 'social-login', callback: static fn (Request $request): Limit => Limit::perMinute(
            config()->integer('auth.social_login.requests_per_minute'),
        )->by((string) $request->ip()));

        RateLimiter::for(name: 'telegram-mini-app', callback: static fn (Request $request): Limit => Limit::perMinute(
            config()->integer('telegram.mini_app_requests_per_minute'),
        )->by((string) $request->ip()));
    }

    /**
     * Драйверы соцсетей приходят отдельными пакетами и штатной автозагрузкой
     * Laravel не подхватываются: каждый регистрируется событием менеджера
     * SocialiteProviders под именем, которое совпадает со значением
     * `App\Enums\SocialProvider` и с ключом раздела `services`.
     *
     * Одноклассники и Mail работают тем же драйвером VK ID: протокол согласия
     * у них общий, и способ входа выбирает параметр страницы согласия. Своё имя
     * драйвера каждому нужно ради своей настройки — у них разные адреса возврата.
     */
    protected function registerSocialiteDrivers(): void
    {
        Event::listen(static function (SocialiteWasCalled $event): void {
            $event->extendSocialite(providerName: SocialProvider::VkId->value, providerClass: VkIdProvider::class);
            $event->extendSocialite(providerName: SocialProvider::OkRu->value, providerClass: VkIdProvider::class);
            $event->extendSocialite(providerName: SocialProvider::MailRu->value, providerClass: VkIdProvider::class);
            $event->extendSocialite(providerName: SocialProvider::Yandex->value, providerClass: YandexProvider::class);
        });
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
        $this->app->bind(abstract: SocialIdentityProvider::class, concrete: SocialiteIdentityProvider::class);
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
