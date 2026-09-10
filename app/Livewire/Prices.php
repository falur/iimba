<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\Chat\ListAvailableChatModels;
use App\Actions\Image\ListAvailableImageModels;
use App\Actions\Video\ListAvailableVideoModels;
use App\Data\Chat\ChatModelOptionData;
use App\Data\Image\ImageModelOptionData;
use App\Data\Video\VideoModelOptionData;
use App\Enums\ImageGenerationMode;
use App\Enums\VideoGenerationMode;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Публичный прайс: цены моделей каталога с уже применённой наценкой.
 * Страница открыта гостю — цену услуги Пользователь должен видеть
 * до создания учётной записи.
 */
#[Layout('components.layouts.guest', ['wide' => true])]
#[Title('Цены')]
final class Prices extends Component
{
    /** Минимальная сумма одного пополнения баланса в копейках. */
    public const int MINIMUM_TOP_UP = 10_000;

    private ListAvailableChatModels $listAvailableChatModels;

    private ListAvailableImageModels $listAvailableImageModels;

    private ListAvailableVideoModels $listAvailableVideoModels;

    /**
     * Зависимости приходят на каждом запросе: у Livewire-компонента конструктора нет,
     * а вычисляемым свойствам контейнер аргументы не передаёт.
     */
    public function boot(
        ListAvailableChatModels $listAvailableChatModels,
        ListAvailableImageModels $listAvailableImageModels,
        ListAvailableVideoModels $listAvailableVideoModels,
    ): void {
        $this->listAvailableChatModels = $listAvailableChatModels;
        $this->listAvailableImageModels = $listAvailableImageModels;
        $this->listAvailableVideoModels = $listAvailableVideoModels;
    }

    /**
     * @return array<int, ChatModelOptionData>
     */
    #[Computed]
    public function chatModels(): array
    {
        return $this->listAvailableChatModels->handle();
    }

    /**
     * @return array<int, ImageModelOptionData>
     */
    #[Computed]
    public function textToImageModels(): array
    {
        return $this->listAvailableImageModels->handle(ImageGenerationMode::TextToImage);
    }

    /**
     * @return array<int, ImageModelOptionData>
     */
    #[Computed]
    public function imageEditModels(): array
    {
        return $this->listAvailableImageModels->handle(ImageGenerationMode::ImageEdit);
    }

    /**
     * @return array<int, VideoModelOptionData>
     */
    #[Computed]
    public function textToVideoModels(): array
    {
        return $this->listAvailableVideoModels->handle(VideoGenerationMode::TextToVideo);
    }

    /**
     * @return array<int, VideoModelOptionData>
     */
    #[Computed]
    public function imageToVideoModels(): array
    {
        return $this->listAvailableVideoModels->handle(VideoGenerationMode::ImageToVideo);
    }

    /**
     * @return array<int, VideoModelOptionData>
     */
    #[Computed]
    public function videoToVideoModels(): array
    {
        return $this->listAvailableVideoModels->handle(VideoGenerationMode::VideoToVideo);
    }

    public function render(): View
    {
        return view('livewire.prices');
    }
}
