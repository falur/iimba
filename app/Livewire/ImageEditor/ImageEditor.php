<?php

declare(strict_types=1);

namespace App\Livewire\ImageEditor;

use App\Actions\Image\DescribeImageGeneration;
use App\Actions\Image\ListImageEditorPlugins;
use App\Data\ImageEditor\ImageEditorMountData;
use App\Data\ImageEditor\ImageGenerationImageData;
use App\Models\ImageGeneration;
use App\Models\User;
use App\Support\Seo\Seo;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Раздел редактора изображений. Страница холста не рисует: она отдаёт контейнеру
 * настройки монтирования, а всё внутри контейнера принадлежит Vue. Отсюда
 * и собственный макет без шапки и подвала — холсту нужен весь экран.
 */
#[Layout('components.layouts.editor')]
#[Title('Редактор изображений')]
final class ImageEditor extends Component
{
    /** Готовая генерация, результат которой открывается на холсте. */
    #[Url(as: 'source', except: null)]
    public ?int $sourceGenerationId = null;

    private Guard $guard;

    private DescribeImageGeneration $describeImageGeneration;

    private ListImageEditorPlugins $listImageEditorPlugins;

    /**
     * Зависимости приходят на каждом запросе: у Livewire-компонента конструктора нет,
     * а вычисляемым свойствам контейнер аргументы не передаёт.
     */
    public function boot(
        Guard $guard,
        DescribeImageGeneration $describeImageGeneration,
        ListImageEditorPlugins $listImageEditorPlugins,
    ): void {
        $this->guard = $guard;
        $this->describeImageGeneration = $describeImageGeneration;
        $this->listImageEditorPlugins = $listImageEditorPlugins;
    }

    /**
     * Чужая и несуществующая генерация в параметре недоступны так же, как
     * в разделе изображений: для пользователя их не существует.
     */
    public function mount(): void
    {
        if ($this->sourceGenerationId !== null && ! $this->sourceGeneration() instanceof ImageGeneration) {
            abort(404);
        }
    }

    /**
     * Исходная генерация обратившегося: чужую и несуществующую этот запрос
     * не находит одинаково.
     */
    #[Computed]
    public function sourceGeneration(): ?ImageGeneration
    {
        if ($this->sourceGenerationId === null) {
            return null;
        }

        $generation = ImageGeneration::query()
            ->with(['imageModel', 'media'])
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->find($this->sourceGenerationId);

        return $generation instanceof ImageGeneration ? $generation : null;
    }

    /**
     * Настройки монтирования: состав плагинов и, если пришла исходная генерация,
     * адрес и стороны её изображения вместе с именем проекта, который нужно
     * завести из этого документа. Своя генерация без готового результата
     * раздел не закрывает — редактор открывается с пустым холстом и открывает
     * последнюю работу пользователя, как и обычный вход.
     */
    #[Computed]
    public function mountSettings(): ImageEditorMountData
    {
        $sourceImage = $this->sourceImage();

        return new ImageEditorMountData(
            plugins: $this->listImageEditorPlugins->handle(),
            sourceImage: $sourceImage,
            newProjectName: $sourceImage instanceof ImageGenerationImageData
                ? sprintf('Изображение от %s', now()->format('d.m.Y'))
                : null,
        );
    }

    public function render(Seo $seo): View
    {
        $seo->make(
            title: 'Редактор изображений — ИИмба',
            description: 'Редактор изображений в кабинете ИИмбы.',
            keywords: 'редактор изображений ИИмбы',
            robots: 'noindex,follow',
            canonical: null,
            og: null,
            twitter: null,
        );

        return view('livewire.image-editor.image-editor');
    }

    /**
     * Первое изображение результата исходной генерации. Адрес и стороны берутся
     * там же, откуда их берёт JSON-контур: у изображений редактора один источник.
     */
    private function sourceImage(): ?ImageGenerationImageData
    {
        $generation = $this->sourceGeneration();

        if (! $generation instanceof ImageGeneration) {
            return null;
        }

        return $this->describeImageGeneration->handle($generation)->images[0] ?? null;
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
