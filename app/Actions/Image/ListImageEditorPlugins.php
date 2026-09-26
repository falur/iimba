<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Enums\ImageEditorPlugin;
use App\Integrations\Contracts\StockImageProvider;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Состав плагинов, с которым открывается редактор. Перечень плагинов — часть
 * кода, но плагину стока нужен настроенный источник: без ключа доступа вкладка
 * в ленте не появляется вовсе, иначе она открывалась бы с вечным отказом,
 * о причине которого пользователь ничего сделать не может.
 */
final class ListImageEditorPlugins
{
    use AsAction;

    public function __construct(private readonly StockImageProvider $stockImageProvider) {}

    /**
     * @return array<int, ImageEditorPlugin>
     */
    public function handle(): array
    {
        $plugins = ImageEditorPlugin::firstMilestone();

        if ($this->stockImageProvider->isConfigured()) {
            return $plugins;
        }

        return array_values(array_filter(
            array: $plugins,
            callback: static fn (ImageEditorPlugin $plugin): bool => $plugin !== ImageEditorPlugin::Stock,
        ));
    }
}
