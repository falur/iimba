<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\Audio\ListAvailableAudioModels;
use App\Actions\Chat\ListAvailableChatModels;
use App\Actions\Image\ListAvailableImageModels;
use App\Actions\Video\ListAvailableVideoModels;
use App\Data\Audio\AudioModelOptionData;
use App\Data\Chat\ChatModelOptionData;
use App\Data\Image\ImageModelOptionData;
use App\Data\Video\VideoModelOptionData;
use App\Enums\AudioKind;
use App\Enums\ImageGenerationMode;
use App\Enums\VideoGenerationMode;
use Illuminate\Config\Repository as Config;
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
    private ListAvailableChatModels $listAvailableChatModels;

    private ListAvailableImageModels $listAvailableImageModels;

    private ListAvailableVideoModels $listAvailableVideoModels;

    private ListAvailableAudioModels $listAvailableAudioModels;

    private Config $config;

    /**
     * Зависимости приходят на каждом запросе: у Livewire-компонента конструктора нет,
     * а вычисляемым свойствам контейнер аргументы не передаёт.
     */
    public function boot(
        ListAvailableChatModels $listAvailableChatModels,
        ListAvailableImageModels $listAvailableImageModels,
        ListAvailableVideoModels $listAvailableVideoModels,
        ListAvailableAudioModels $listAvailableAudioModels,
        Config $config,
    ): void {
        $this->listAvailableChatModels = $listAvailableChatModels;
        $this->listAvailableImageModels = $listAvailableImageModels;
        $this->listAvailableVideoModels = $listAvailableVideoModels;
        $this->listAvailableAudioModels = $listAvailableAudioModels;
        $this->config = $config;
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

    /**
     * @return array<int, AudioModelOptionData>
     */
    #[Computed]
    public function speechModels(): array
    {
        return $this->listAvailableAudioModels->handle(AudioKind::Speech);
    }

    /**
     * @return array<int, AudioModelOptionData>
     */
    #[Computed]
    public function musicModels(): array
    {
        return $this->listAvailableAudioModels->handle(AudioKind::Music);
    }

    /**
     * @return array<int, AudioModelOptionData>
     */
    #[Computed]
    public function soundEffectModels(): array
    {
        return $this->listAvailableAudioModels->handle(AudioKind::SoundEffect);
    }

    /**
     * @return array<int, AudioModelOptionData>
     */
    #[Computed]
    public function transcriptionModels(): array
    {
        return $this->listAvailableAudioModels->handle(AudioKind::Transcription);
    }

    /**
     * @return array<int, AudioModelOptionData>
     */
    #[Computed]
    public function audioEditModels(): array
    {
        return $this->listAvailableAudioModels->handle(AudioKind::AudioEdit);
    }

    /**
     * @return array<int, AudioModelOptionData>
     */
    #[Computed]
    public function videoSoundModels(): array
    {
        return $this->listAvailableAudioModels->handle(AudioKind::VideoSound);
    }

    /**
     * Минимальная сумма одного пополнения в копейках. Её же проверяет ввод
     * в модалке пополнения: цена услуги и правило ввода обязаны называть
     * одно число.
     */
    #[Computed]
    public function minimumTopUp(): int
    {
        return $this->config->integer('billing.minimum_top_up_kopecks');
    }

    public function render(): View
    {
        return view('livewire.prices');
    }
}
