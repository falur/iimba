<?php

declare(strict_types=1);

namespace App\Livewire\Image;

use App\Actions\Image\CancelImageGeneration;
use App\Actions\Image\DeleteImageGeneration;
use App\Actions\Image\EstimateImageGenerationPrice;
use App\Actions\Image\ListAvailableImageModels;
use App\Actions\Image\StartImageGeneration;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImageGenerationRequestData;
use App\Data\Image\ImageGenerationStartResultData;
use App\Data\Image\ImageModelOptionData;
use App\Data\Image\ImageSizeData;
use App\Enums\ImageGenerationMode;
use App\Enums\MediaGenerationRefusalReason;
use App\Enums\MediaGenerationStatus;
use App\Models\ImageGeneration;
use App\Models\ImageModel;
use App\Models\User;
use App\Support\ImageSizeCalculator;
use App\Support\Money;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\MessageBag;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use TallStackUi\Traits\Interactions;

/**
 * Раздел изображений: форма генерации и история с деталями. Пользователь видит
 * только свои генерации, а результат доходит независимо от открытой вкладки —
 * страница опрашивает состояние, пока среди генераций есть незавершённые.
 */
#[Layout('components.layouts.app')]
#[Title('Изображения')]
final class Images extends Component
{
    use Interactions;
    use WithFileUploads;
    use WithPagination;

    /**
     * Сколько генераций показывает одна страница истории. Столько же
     * показывает страница истории транзакций: одна мера на всё приложение.
     */
    private const int GENERATIONS_PER_PAGE = 20;

    /** Открытая генерация; `null` — раздел без деталей. */
    public ?int $generationId = null;

    /**
     * Генерация, названная в адресе страницы. Её удаление уводит
     * пользователя в раздел: адрес остаётся в снимке компонента на весь
     * срок жизни страницы, и следующий же запрос Livewire разобрал бы
     * его заново и не нашёл удалённой записи. Значение заполняет только
     * сервер — менять его из браузера нельзя.
     */
    #[Locked]
    public ?int $pathGenerationId = null;

    public bool $showGeneration = false;

    /** Выбранный режим: создание или изменение. */
    public string $mode = ImageGenerationMode::TextToImage->value;

    public ?int $imageModelId = null;

    #[Validate('required|string|min:1|max:4000', as: 'промпт')]
    public string $prompt = '';

    /**
     * Выбранные значения параметров генерации: имя параметра и его значение.
     *
     * @var array<string, string>
     */
    public array $parameterValues = [];

    #[Validate('required|integer|min:1|max:4', as: 'количество изображений')]
    public int $imagesCount = 1;

    #[Validate('nullable|image|mimes:jpeg,png,webp|max:20480', as: 'исходное изображение')]
    public ?TemporaryUploadedFile $sourceFile = null;

    /** Готовая генерация, результат которой отправлен на изменение. */
    public ?int $sourceGenerationId = null;

    private Guard $guard;

    private ListAvailableImageModels $listAvailableImageModels;

    private EstimateImageGenerationPrice $estimateImageGenerationPrice;

    /**
     * Зависимости приходят на каждом запросе: у Livewire-компонента конструктора нет,
     * а вычисляемым свойствам контейнер аргументы не передаёт.
     */
    public function boot(
        Guard $guard,
        ListAvailableImageModels $listAvailableImageModels,
        EstimateImageGenerationPrice $estimateImageGenerationPrice,
    ): void {
        $this->guard = $guard;
        $this->listAvailableImageModels = $listAvailableImageModels;
        $this->estimateImageGenerationPrice = $estimateImageGenerationPrice;
    }

    /**
     * Чужая генерация не открывается: для пользователя её не существует.
     */
    public function mount(?ImageGeneration $generation = null): void
    {
        $this->setMode($this->mode);

        if (! $generation instanceof ImageGeneration) {
            return;
        }

        if (! $generation->belongsToUser($this->account())) {
            abort(404);
        }

        $this->generationId = $generation->id;
        $this->pathGenerationId = $generation->id;
        $this->showGeneration = true;
    }

    /**
     * Модели выбранного режима с параметрами и примерной ценой.
     *
     * @return array<int, ImageModelOptionData>
     */
    #[Computed]
    public function models(): array
    {
        return $this->listAvailableImageModels->handle($this->selectedMode());
    }

    #[Computed]
    public function selectedModel(): ?ImageModel
    {
        if ($this->imageModelId === null) {
            return null;
        }

        $imageModel = ImageModel::query()->find($this->imageModelId);

        return $imageModel instanceof ImageModel && $imageModel->isAvailableForNewRequests() ? $imageModel : null;
    }

    /**
     * Примерная цена генерации при текущих значениях параметров. Промпт
     * в расчёт входит: у части моделей провайдер тарифицирует его токены.
     */
    #[Computed]
    public function estimatedPrice(): ?int
    {
        $imageModel = $this->selectedModel();

        if (! $imageModel instanceof ImageModel) {
            return null;
        }

        return $this->estimateImageGenerationPrice->handle(
            imageModel: $imageModel,
            parameters: $this->selectedParameters($imageModel),
            imagesCount: $this->imagesCount,
            prompt: $this->prompt,
        );
    }

    /**
     * Фактические стороны результата: выбранный размер, вписанный
     * в ограничения модели. Пресет модель трактует по-своему, и цена
     * объявляется именно за вписанный размер.
     */
    #[Computed]
    public function resultSize(): ?ImageSizeData
    {
        $imageModel = $this->selectedModel();

        if (! $imageModel instanceof ImageModel) {
            return null;
        }

        return ImageSizeCalculator::resolve(
            parameters: $this->selectedParameters($imageModel),
            limits: $imageModel->size_limits,
        );
    }

    /**
     * История генераций пользователя: свежие сверху, страницами. Показываются
     * все генерации, а не последние несколько десятков: собственный адрес
     * прежней генерации пользователю взять неоткуда, и без перехода
     * по страницам она пропадала бы из приложения совсем.
     *
     * @return LengthAwarePaginator<int, ImageGeneration>
     */
    #[Computed]
    public function generations(): LengthAwarePaginator
    {
        return ImageGeneration::query()
            ->with(['imageModel', 'media'])
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->orderByDesc('id')
            ->paginate(self::GENERATIONS_PER_PAGE);
    }

    #[Computed]
    public function selectedGeneration(): ?ImageGeneration
    {
        if ($this->generationId === null) {
            return null;
        }

        return ImageGeneration::query()
            ->with(['imageModel', 'media'])
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->find($this->generationId);
    }

    #[Computed]
    public function sourcePreviewUrl(): ?string
    {
        if ($this->sourceFile !== null) {
            $errors = $this->getErrorBag();

            if (! $errors instanceof MessageBag || $errors->has('sourceFile') || ! $this->sourceFile->isPreviewable()) {
                return null;
            }

            $url = $this->sourceFile->temporaryUrl();

            return is_string($url) ? $url : null;
        }

        if ($this->sourceGenerationId === null) {
            return null;
        }

        $generation = ImageGeneration::query()
            ->with('media')
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->find($this->sourceGenerationId);

        return $generation?->isReusableAsSource() === true
            ? $generation->resultImages()->first()?->getUrl()
            : null;
    }

    public function updatedSourceFile(): void
    {
        $this->sourceGenerationId = null;
        unset($this->sourcePreviewUrl);
    }

    public function clearSource(): void
    {
        $this->sourceFile = null;
        $this->sourceGenerationId = null;
        $this->resetErrorBag(['sourceFile', 'sourceGenerationId']);
        unset($this->sourcePreviewUrl);
    }

    /**
     * Есть ли незавершённые генерации: пока они есть, страница опрашивает
     * их состояние.
     */
    #[Computed]
    public function hasPendingGenerations(): bool
    {
        return ImageGeneration::query()
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->whereIn(column: 'status', values: MediaGenerationStatus::pending())
            ->exists();
    }

    /**
     * Смена режима начинает форму заново: у режимов разные модели.
     */
    public function setMode(string $mode): void
    {
        $this->mode = (ImageGenerationMode::tryFrom($mode) ?? ImageGenerationMode::TextToImage)->value;
        $this->imageModelId = null;
        $this->parameterValues = [];
        $this->imagesCount = 1;
        $this->sourceFile = null;
        $this->sourceGenerationId = null;
        $this->resetErrorBag();

        unset($this->models, $this->selectedModel, $this->estimatedPrice, $this->resultSize);

        $firstModel = $this->models()[0] ?? null;

        if ($firstModel !== null) {
            $this->selectModel($firstModel->id);
        }
    }

    /**
     * Выбор модели подставляет её параметры со значениями по умолчанию.
     */
    public function selectModel(int $imageModelId): void
    {
        $this->imageModelId = $imageModelId;
        $this->imagesCount = 1;
        $this->parameterValues = [];

        $imageModel = $this->selectedModel();

        if ($imageModel instanceof ImageModel) {
            foreach ($this->listAvailableImageModels->defaultParameters($imageModel) as $parameter) {
                $this->parameterValues[$parameter->name->value] = $parameter->value;
            }
        }

        unset($this->estimatedPrice, $this->resultSize);
    }

    /**
     * Запуск генерации. Отказ показывается формулировкой причины с её мерой.
     */
    public function startGeneration(StartImageGeneration $startImageGeneration): void
    {
        $imageModel = $this->selectedModel();

        if (! $imageModel instanceof ImageModel) {
            $this->addError(name: 'imageModelId', message: 'Выберите доступную модель.');

            return;
        }

        $this->validate();

        $result = $startImageGeneration->handle(
            user: $this->account(),
            request: new ImageGenerationRequestData(
                imageModelId: $imageModel->id,
                prompt: $this->prompt,
                parameters: $this->selectedParameters($imageModel),
                imagesCount: $this->imagesCount,
                sourceFile: $this->sourceFile,
                sourceGenerationId: $this->sourceGenerationId,
            ),
        );

        if (! $result->isStarted) {
            $this->addError(name: 'prompt', message: $this->refusalMessage($result));

            return;
        }

        $this->prompt = '';
        $this->sourceFile = null;
        $this->sourceGenerationId = null;
        $this->dispatch('account-updated');
        $this->dispatch('image-generation-started', generationId: $result->generationId);
        $this->toast()->success('Генерация запущена')->send();

        $this->resetPage();

        unset($this->generations, $this->hasPendingGenerations);
    }

    /**
     * Отмена генерации, ещё не ушедшей к провайдеру.
     */
    public function cancelGeneration(int $generationId, CancelImageGeneration $cancelImageGeneration): void
    {
        $generation = $this->requireGeneration($generationId);

        $cancelImageGeneration->handle($generation->id);

        $this->dispatch('account-updated');

        unset($this->generations, $this->selectedGeneration, $this->hasPendingGenerations);
    }

    /**
     * Удаление генерации: из истории она исчезает вместе с файлами,
     * а списание в журнале остаётся.
     *
     * Удалённая генерация, названная в адресе страницы, уводит пользователя
     * в раздел. Адрес страницы лежит в снимке компонента и уходит с каждым
     * запросом Livewire: тот разбирает его заново, а привязка не находит
     * удалённой записи — и на любое следующее действие страница получала бы
     * «не найдено» вместо ответа компонента.
     */
    public function deleteGeneration(int $generationId, DeleteImageGeneration $deleteImageGeneration): void
    {
        $deleteImageGeneration->handle($this->requireGeneration($generationId));

        if ($this->generationId === $generationId) {
            $this->generationId = null;
            $this->showGeneration = false;
        }

        unset($this->generations, $this->selectedGeneration, $this->hasPendingGenerations);

        if ($this->pathGenerationId === $generationId) {
            $this->redirect(url: route('images.index'), navigate: true);
        }
    }

    /**
     * Отправка готовой генерации на изменение: её результат становится
     * исходным изображением новой генерации.
     */
    public function reuseGeneration(int $generationId): void
    {
        $generation = $this->requireGeneration($generationId);

        if (! $generation->isReusableAsSource()) {
            $this->addError(name: 'sourceGenerationId', message: 'Эту генерацию нельзя отправить на изменение.');

            return;
        }

        $this->setMode(ImageGenerationMode::ImageEdit->value);
        $this->sourceGenerationId = $generation->id;
        $this->generationId = null;
        $this->showGeneration = false;
        $this->dispatch('image-source-selected');
    }

    /**
     * Отправка готового изображения на оживление: раздел видео открывается
     * в режиме оживления с подставленным результатом.
     */
    public function sendToVideo(int $generationId): void
    {
        $generation = $this->requireGeneration($generationId);

        if (! $generation->isReusableAsSource()) {
            $this->addError(name: 'sourceGenerationId', message: 'Эту генерацию нельзя отправить на оживление.');

            return;
        }

        $this->redirect(url: route(name: 'videos.index', parameters: ['source' => $generation->id]), navigate: true);
    }

    /**
     * Открыть детали генерации.
     */
    public function openGeneration(int $generationId): void
    {
        $this->generationId = $this->requireGeneration($generationId)->id;
        $this->showGeneration = true;

        unset($this->selectedGeneration);
    }

    /**
     * Закрыть детали генерации.
     */
    public function closeGeneration(): void
    {
        $this->generationId = null;
        $this->showGeneration = false;

        unset($this->selectedGeneration);
    }

    public function render(): View
    {
        return view('livewire.image.images');
    }

    /**
     * Выбранные значения параметров, которые модель принимает.
     *
     * @return array<int, ImageGenerationParameterData>
     */
    private function selectedParameters(ImageModel $imageModel): array
    {
        $parameters = [];

        foreach ($imageModel->parameters as $parameter) {
            $value = $this->parameterValues[$parameter->name->value] ?? null;

            if (is_string($value) && $parameter->allows($value)) {
                $parameters[] = new ImageGenerationParameterData(name: $parameter->name, value: $value);
            }
        }

        return $parameters;
    }

    /**
     * Причина отказа словами пользователя: что произошло и что с этим делать.
     */
    private function refusalMessage(ImageGenerationStartResultData $result): string
    {
        return match ($result->refusalReason) {
            MediaGenerationRefusalReason::ModelUnavailable => 'Модель больше не принимает запросы. Выберите другую.',
            MediaGenerationRefusalReason::SourceFileTooLong => 'Исходный файл длиннее, чем принимает модель.',
            MediaGenerationRefusalReason::ConcurrencyLimit => sprintf(
                'Одновременно выполняется %d генерации. Дождитесь окончания хотя бы одной.',
                $result->pendingCount,
            ),
            MediaGenerationRefusalReason::InsufficientFunds => sprintf(
                'Не хватает %s на балансе. Пополните баланс и повторите запуск.',
                Money::format($result->shortfallAmount),
            ),
            MediaGenerationRefusalReason::SourceFileMissing => 'Добавьте исходное изображение: загрузите файл или выберите готовую генерацию.',
            // Голос, предел длины текста и нечитаемая запись — причины раздела
            // аудио: здесь они недостижимы и разбираются общим отказом.
            MediaGenerationRefusalReason::VoiceUnavailable,
            MediaGenerationRefusalReason::PromptTooLong,
            MediaGenerationRefusalReason::SourceAudioUnreadable,
            null => 'Генерация не запущена. Попробуйте ещё раз.',
        };
    }

    private function selectedMode(): ImageGenerationMode
    {
        return ImageGenerationMode::tryFrom($this->mode) ?? ImageGenerationMode::TextToImage;
    }

    /**
     * Генерация пользователя или отказ: действие над чужой и несуществующей
     * генерацией одинаково недоступно.
     */
    private function requireGeneration(int $generationId): ImageGeneration
    {
        $generation = ImageGeneration::query()
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->find($generationId);

        if (! $generation instanceof ImageGeneration) {
            abort(404);
        }

        return $generation;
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
