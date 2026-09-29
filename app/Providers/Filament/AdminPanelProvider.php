<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\AudioGenerations\AudioGenerationResource;
use App\Filament\Resources\AudioModels\AudioModelResource;
use App\Filament\Resources\AudioVoices\AudioVoiceResource;
use App\Filament\Resources\BalanceOperations\BalanceOperationResource;
use App\Filament\Resources\ChatModels\ChatModelResource;
use App\Filament\Resources\Chats\ChatResource;
use App\Filament\Resources\ImageGenerations\ImageGenerationResource;
use App\Filament\Resources\ImageModels\ImageModelResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\VideoGenerations\VideoGenerationResource;
use App\Filament\Resources\VideoModels\VideoModelResource;
use App\Http\Middleware\AuthenticatePanel;
use App\Http\Middleware\NoIndex;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Resources\Resource as FilamentResource;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->favicon(asset('favicon.svg?v=2'))
            ->login()
            ->navigation(fn (NavigationBuilder $builder): NavigationBuilder => $builder
                ->items(Dashboard::getNavigationItems())
                ->groups([
                    NavigationGroup::make('Чаты')->items(self::resourceNavigationItems([
                        ChatModelResource::class,
                        ChatResource::class,
                    ])),
                    NavigationGroup::make('Изображения')->items(self::resourceNavigationItems([
                        ImageModelResource::class,
                        ImageGenerationResource::class,
                    ])),
                    NavigationGroup::make('Видео')->items(self::resourceNavigationItems([
                        VideoModelResource::class,
                        VideoGenerationResource::class,
                    ])),
                    NavigationGroup::make('Аудио')->items(self::resourceNavigationItems([
                        AudioModelResource::class,
                        AudioVoiceResource::class,
                        AudioGenerationResource::class,
                    ])),
                    NavigationGroup::make()->items(self::resourceNavigationItems([
                        BalanceOperationResource::class,
                        PaymentResource::class,
                        ArticleResource::class,
                        UserResource::class,
                        RoleResource::class,
                    ])),
                ]))
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                NoIndex::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                AuthenticatePanel::class,
            ]);
    }

    /**
     * @param  array<int, class-string<FilamentResource>>  $resources
     * @return array<int, NavigationItem>
     */
    private static function resourceNavigationItems(array $resources): array
    {
        $items = [];

        foreach ($resources as $resource) {
            if ($resource::canAccess()) {
                array_push($items, ...$resource::getNavigationItems());
            }
        }

        return $items;
    }
}
