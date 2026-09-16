<?php

declare(strict_types=1);

namespace App\Livewire\Editor;

use App\Data\Editor\EditorMountData;
use App\Data\Editor\EditorSourceImageData;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImageSizeData;
use App\Enums\EditorPluginName;
use App\Models\ImageGeneration;
use App\Models\User;
use App\Support\ImageSizeCalculator;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Раздел редактора изображений. Компонент только готовит настройки монтирования:
 * состав плагинов и, если раздел открыт с готовой генерацией, её изображение.
 * Сцену держит пакет редактора в браузере, на сервере она не хранится.
 */
#[Layout('components.layouts.editor')]
#[Title('Редактор изображений')]
final class ImageEditor extends Component
{
    /** Генерация, результат которой открыт на холсте. */
    public ?int $sourceGenerationId = null;

    private Guard $guard;

    public function boot(Guard $guard): void
    {
        $this->guard = $guard;
    }

    /**
     * Чужая и несуществующая генерация в адресе недоступны так же, как
     * в разделе изображений. Своя генерация без результата открывает
     * редактор с пустым холстом: показывать на нём нечего.
     */
    public function mount(Request $request): void
    {
        $source = $request->query('source');

        if (! is_string($source)) {
            return;
        }

        $generation = ImageGeneration::query()->with('media')->find((int) $source);

        if (! $generation instanceof ImageGeneration || ! $generation->belongsToUser($this->account())) {
            abort(404);
        }

        $this->sourceGenerationId = $generation->id;
    }

    /**
     * Настройки, которые страница отдаёт браузеру.
     */
    #[Computed]
    public function mountSettings(): EditorMountData
    {
        return new EditorMountData(
            plugins: [
                EditorPluginName::CanvasSize,
                EditorPluginName::Layers,
                EditorPluginName::Image,
                EditorPluginName::Text,
                EditorPluginName::Export,
                EditorPluginName::Generations,
            ],
            sourceImage: $this->sourceImage(),
        );
    }

    public function render(): View
    {
        return view('livewire.editor.image-editor');
    }

    /**
     * Изображение открытой генерации: адрес файла и его стороны. Стороны берутся
     * из свойств файла, а у генераций, сделанных до появления этих свойств, —
     * из объявленного размера: он и был обещан пользователю при запуске.
     */
    private function sourceImage(): ?EditorSourceImageData
    {
        if ($this->sourceGenerationId === null) {
            return null;
        }

        $generation = ImageGeneration::query()
            ->with(['imageModel', 'media'])
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->find($this->sourceGenerationId);

        $image = $generation?->resultImages()->first();

        if (! $generation instanceof ImageGeneration || ! $image instanceof Media) {
            return null;
        }

        $width = $image->getCustomProperty(ImageGeneration::WIDTH_PROPERTY);
        $height = $image->getCustomProperty(ImageGeneration::HEIGHT_PROPERTY);

        if (! is_int($width) || ! is_int($height) || $width <= 0 || $height <= 0) {
            $declared = ImageSizeCalculator::resolve(
                parameters: $this->parametersOf($generation),
                limits: $generation->imageModel->size_limits,
            );

            $width = $declared instanceof ImageSizeData ? $declared->width : 0;
            $height = $declared instanceof ImageSizeData ? $declared->height : 0;
        }

        return new EditorSourceImageData(url: $image->getUrl(), width: $width, height: $height);
    }

    /**
     * Выбранные значения параметров генерации.
     *
     * @return array<int, ImageGenerationParameterData>
     */
    private function parametersOf(ImageGeneration $generation): array
    {
        $parameters = [];

        foreach ($generation->parameters as $parameter) {
            $parameters[] = $parameter;
        }

        return $parameters;
    }

    private function account(): User
    {
        $account = $this->guard->user();

        if (! $account instanceof User) {
            abort(403);
        }

        return $account;
    }
}
