<?php

declare(strict_types=1);

namespace App\Livewire\Video;

use App\Actions\Video\CancelVideoGeneration;
use App\Actions\Video\DeleteVideoGeneration;
use App\Actions\Video\EstimateVideoGenerationPrice;
use App\Actions\Video\FindVideoSourceMedia;
use App\Actions\Video\ListAvailableVideoModels;
use App\Actions\Video\ResolveVideoDuration;
use App\Actions\Video\StartVideoGeneration;
use App\Data\Video\VideoGenerationParameterData;
use App\Data\Video\VideoGenerationRequestData;
use App\Data\Video\VideoGenerationStartResultData;
use App\Data\Video\VideoModelOptionData;
use App\Data\Video\VideoSourceOptionData;
use App\Enums\AudioKind;
use App\Enums\MediaGenerationRefusalReason;
use App\Enums\MediaGenerationStatus;
use App\Enums\VideoGenerationMode;
use App\Models\ImageGeneration;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Models\VideoModel;
use App\Support\Money;
use App\Support\Seo\Seo;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\MessageBag;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use TallStackUi\Traits\Interactions;

/**
 * Раздел видео: форма генерации и история с деталями. Пользователь видит только
 * свои генерации, а результат доходит независимо от открытой вкладки — страница
 * опрашивает состояние, пока среди генераций есть незавершённые.
 *
 * Из раздела изображений сюда приходят с готовым результатом: адрес несёт
 * идентификатор той генерации, и раздел открывается сразу в режиме оживления.
 */
#[Layout('components.layouts.app')]
#[Title('Видео')]
final class Videos extends Component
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

    /** Выбранный режим: создание по тексту, оживление изображения, изменение видео. */
    public string $mode = VideoGenerationMode::TextToVideo->value;

    public ?int $videoModelId = null;

    #[Validate('required|string|min:1|max:4000', as: 'промпт')]
    public string $prompt = '';

    /**
     * Выбранные значения параметров генерации: имя параметра и его значение.
     *
     * @var array<string, string>
     */
    public array $parameterValues = [];

    #[Validate(as: 'исходный файл')]
    public ?TemporaryUploadedFile $sourceFile = null;

    /** Готовая генерация, результат которой выбран источником. */
    #[Url(as: 'source', except: null)]
    public ?int $sourceGenerationId = null;

    private Guard $guard;

    private ListAvailableVideoModels $listAvailableVideoModels;

    private EstimateVideoGenerationPrice $estimateVideoGenerationPrice;

    private FindVideoSourceMedia $findVideoSourceMedia;

    private ResolveVideoDuration $resolveVideoDuration;

    /** Уже вычисленная длительность ролика; `false` — вычисления ещё не было. */
    private int|false|null $resolvedDurationSeconds = false;

    /**
     * Зависимости приходят на каждом запросе: у Livewire-компонента конструктора нет,
     * а вычисляемым свойствам контейнер аргументы не передаёт.
     */
    public function boot(
        Guard $guard,
        ListAvailableVideoModels $listAvailableVideoModels,
        EstimateVideoGenerationPrice $estimateVideoGenerationPrice,
        FindVideoSourceMedia $findVideoSourceMedia,
        ResolveVideoDuration $resolveVideoDuration,
    ): void {
        $this->guard = $guard;
        $this->listAvailableVideoModels = $listAvailableVideoModels;
        $this->estimateVideoGenerationPrice = $estimateVideoGenerationPrice;
        $this->findVideoSourceMedia = $findVideoSourceMedia;
        $this->resolveVideoDuration = $resolveVideoDuration;
    }

    /**
     * Чужая генерация не открывается: для пользователя её не существует.
     * Приход из раздела изображений открывает режим оживления с подставленным
     * результатом.
     */
    public function mount(?VideoGeneration $generation = null): void
    {
        if ($this->sourceGenerationId !== null && $this->mode === VideoGenerationMode::TextToVideo->value) {
            $this->mode = VideoGenerationMode::ImageToVideo->value;
        }

        $this->selectFirstModel();

        if (! $generation instanceof VideoGeneration) {
            return;
        }

        if (! $generation->belongsToUser($this->account())) {
            abort(404);
        }

        $this->generationId = $generation->id;
        $this->pathGenerationId = $generation->id;
        $this->showGeneration = true;
    }

    /** @return array<string, string> */
    protected function rules(): array
    {
        return ['sourceFile' => $this->selectedMode()->requiresSourceVideo()
            ? 'nullable|file|mimes:mp4,webm|max:102400'
            : 'nullable|image|mimes:jpeg,png,webp|max:20480'];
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

        if ($this->sourceGenerationId === null || ! $this->selectedMode()->requiresSourceFile()) {
            return null;
        }

        $query = $this->selectedMode()->requiresSourceVideo()
            ? VideoGeneration::query()
            : ImageGeneration::query();
        $generation = $query->with('media')
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->find($this->sourceGenerationId);

        if ($generation === null || ! $generation->isReusableAsSource()) {
            return null;
        }

        return $generation instanceof VideoGeneration
            ? $generation->resultVideo()?->getUrl()
            : $generation->resultImages()->first()?->getUrl();
    }

    public function updatedSourceFile(): void
    {
        $this->sourceGenerationId = null;
        unset($this->sourcePreviewUrl);

        $this->forgetDuration();
    }

    public function clearSource(): void
    {
        $this->sourceFile = null;
        $this->sourceGenerationId = null;
        $this->resetErrorBag(['sourceFile', 'sourceGenerationId']);

        unset($this->sourcePreviewUrl);

        $this->forgetDuration();
    }

    private function selectFirstModel(): void
    {
        $firstModel = $this->models()[0] ?? null;

        if ($firstModel !== null) {
            $this->selectModel($firstModel->id);
        }
    }

    /**
     * Модели выбранного режима с параметрами и примерной ценой.
     *
     * @return array<int, VideoModelOptionData>
     */
    #[Computed]
    public function models(): array
    {
        return $this->listAvailableVideoModels->handle($this->selectedMode());
    }

    /**
     * Выбранный режим генерации.
     */
    #[Computed]
    public function selectedMode(): VideoGenerationMode
    {
        return VideoGenerationMode::tryFrom($this->mode) ?? VideoGenerationMode::TextToVideo;
    }

    #[Computed]
    public function selectedModel(): ?VideoModel
    {
        if ($this->videoModelId === null) {
            return null;
        }

        $videoModel = VideoModel::query()->find($this->videoModelId);

        return $videoModel instanceof VideoModel && $videoModel->isAvailableForNewRequests() ? $videoModel : null;
    }

    /**
     * Заказанная длительность ролика: выбранное значение параметра либо длина
     * исходного ролика у моделей, длительности не предлагающих.
     *
     * Вычисленное держится своим полем: длительность спрашивают и подпись
     * под полем, и цена, а у моделей, её не предлагающих, каждое вычисление —
     * запрос за исходной записью и разбор контейнера подпроцессом.
     */
    #[Computed]
    public function durationSeconds(): ?int
    {
        if ($this->resolvedDurationSeconds !== false) {
            return $this->resolvedDurationSeconds;
        }

        $videoModel = $this->selectedModel();

        if (! $videoModel instanceof VideoModel) {
            return null;
        }

        return $this->resolvedDurationSeconds = $this->resolveVideoDuration->handle(
            videoModel: $videoModel,
            parameters: $this->selectedParameters($videoModel),
            sourceFile: $this->sourceFile,
            sourceMedia: $this->findVideoSourceMedia->handle(
                user: $this->account(),
                videoModel: $videoModel,
                sourceGenerationId: $this->sourceGenerationId,
            ),
        );
    }

    /**
     * Примерная цена генерации при текущих значениях параметров.
     */
    #[Computed]
    public function estimatedPrice(): ?int
    {
        $videoModel = $this->selectedModel();
        $durationSeconds = $this->durationSeconds();

        if (! $videoModel instanceof VideoModel || $durationSeconds === null) {
            return null;
        }

        return $this->estimateVideoGenerationPrice->handle(
            videoModel: $videoModel,
            parameters: $this->selectedParameters($videoModel),
            durationSeconds: $durationSeconds,
        );
    }

    /**
     * Готовые результаты, годные источником текущего режима: изображения
     * для оживления, ролики для изменения. Режиму без исходного файла
     * выбирать нечего.
     *
     * @return array<int, VideoSourceOptionData>
     */
    #[Computed]
    public function sourceOptions(): array
    {
        $mode = $this->selectedMode();

        if (! $mode->requiresSourceFile()) {
            return [];
        }

        return $mode->requiresSourceVideo()
            ? $this->videoSourceOptions()
            : $this->imageSourceOptions();
    }

    /**
     * Готовые ролики пользователя.
     *
     * @return array<int, VideoSourceOptionData>
     */
    private function videoSourceOptions(): array
    {
        $options = [];

        $generations = VideoGeneration::query()
            ->with('media')
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->where(column: 'status', operator: '=', value: MediaGenerationStatus::Succeeded)
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        foreach ($generations as $generation) {
            $media = $generation->resultVideo();

            if ($media !== null) {
                $options[] = new VideoSourceOptionData(
                    generationId: $generation->id,
                    url: $media->getUrl(),
                    isVideo: true,
                    label: 'Генерация №'.$generation->id,
                );
            }
        }

        return $options;
    }

    /**
     * Готовые изображения пользователя.
     *
     * @return array<int, VideoSourceOptionData>
     */
    private function imageSourceOptions(): array
    {
        $options = [];

        $generations = ImageGeneration::query()
            ->with('media')
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->where(column: 'status', operator: '=', value: MediaGenerationStatus::Succeeded)
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        foreach ($generations as $generation) {
            $media = $generation->resultImages()->first();

            if ($media !== null) {
                $options[] = new VideoSourceOptionData(
                    generationId: $generation->id,
                    url: $media->getUrl(),
                    isVideo: false,
                    label: 'Генерация №'.$generation->id,
                );
            }
        }

        return $options;
    }

    /**
     * История генераций пользователя: свежие сверху, страницами. Показываются
     * все генерации, а не последние несколько десятков: собственный адрес
     * прежней генерации пользователю взять неоткуда, и без перехода
     * по страницам она пропадала бы из приложения совсем.
     *
     * @return LengthAwarePaginator<int, VideoGeneration>
     */
    #[Computed]
    public function generations(): LengthAwarePaginator
    {
        return VideoGeneration::query()
            ->with(['videoModel', 'media'])
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->orderByDesc('id')
            ->paginate(self::GENERATIONS_PER_PAGE);
    }

    #[Computed]
    public function selectedGeneration(): ?VideoGeneration
    {
        if ($this->generationId === null) {
            return null;
        }

        return VideoGeneration::query()
            ->with(['videoModel', 'media'])
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->find($this->generationId);
    }

    /**
     * Есть ли незавершённые генерации: пока они есть, страница опрашивает
     * их состояние.
     */
    #[Computed]
    public function hasPendingGenerations(): bool
    {
        return VideoGeneration::query()
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->whereIn(column: 'status', values: MediaGenerationStatus::pending())
            ->exists();
    }

    /**
     * Смена режима начинает форму заново: у режимов разные модели и разные
     * исходные файлы.
     */
    public function setMode(string $mode): void
    {
        $this->mode = (VideoGenerationMode::tryFrom($mode) ?? VideoGenerationMode::TextToVideo)->value;
        $this->videoModelId = null;
        $this->parameterValues = [];
        $this->sourceFile = null;
        $this->sourceGenerationId = null;
        $this->resetErrorBag();

        unset($this->models, $this->selectedMode, $this->selectedModel, $this->sourceOptions, $this->sourcePreviewUrl);

        $this->forgetDuration();

        $this->selectFirstModel();
    }

    /**
     * Выбор модели подставляет её параметры со значениями по умолчанию.
     */
    public function selectModel(int $videoModelId): void
    {
        $this->videoModelId = $videoModelId;
        $this->parameterValues = [];
        unset($this->selectedModel);

        $videoModel = $this->selectedModel();

        if ($videoModel instanceof VideoModel) {
            foreach ($this->listAvailableVideoModels->defaultParameters($videoModel) as $parameter) {
                $this->parameterValues[$parameter->name->value] = $parameter->value;
            }
        }

        $this->forgetDuration();
    }

    /**
     * Выбор готового результата источником текущей генерации.
     */
    public function selectSource(int $generationId): void
    {
        $this->sourceGenerationId = $generationId;
        $this->sourceFile = null;
        $this->resetErrorBag(['sourceFile', 'sourceGenerationId']);

        unset($this->sourcePreviewUrl);

        $this->forgetDuration();
    }

    /**
     * Запуск генерации. Отказ показывается формулировкой причины с её мерой.
     */
    public function startGeneration(StartVideoGeneration $startVideoGeneration): void
    {
        $videoModel = $this->selectedModel();

        if (! $videoModel instanceof VideoModel) {
            $this->addError(name: 'videoModelId', message: 'Выберите доступную модель.');

            return;
        }

        $this->validate();

        $result = $startVideoGeneration->handle(
            user: $this->account(),
            request: new VideoGenerationRequestData(
                videoModelId: $videoModel->id,
                prompt: $this->prompt,
                parameters: $this->selectedParameters($videoModel),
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
        $this->dispatch('video-generation-started', generationId: $result->generationId);
        $this->toast()->success('Генерация запущена')->send();

        $this->resetPage();

        unset($this->sourcePreviewUrl, $this->generations, $this->hasPendingGenerations);

        $this->forgetDuration();
    }

    /**
     * Отмена генерации, ещё не ушедшей к провайдеру.
     */
    public function cancelGeneration(int $generationId, CancelVideoGeneration $cancelVideoGeneration): void
    {
        $generation = $this->requireGeneration($generationId);

        $cancelVideoGeneration->handle($generation->id);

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
    public function deleteGeneration(int $generationId, DeleteVideoGeneration $deleteVideoGeneration): void
    {
        $deleteVideoGeneration->handle($this->requireGeneration($generationId));

        if ($this->generationId === $generationId) {
            $this->generationId = null;
            $this->showGeneration = false;
        }

        unset($this->generations, $this->selectedGeneration, $this->hasPendingGenerations, $this->sourceOptions);

        if ($this->pathGenerationId === $generationId) {
            $this->redirect(url: route('videos.index'), navigate: true);
        }
    }

    /**
     * Отправка готового ролика на изменение: он становится исходным файлом
     * новой генерации.
     */
    public function reuseGeneration(int $generationId): void
    {
        $generation = $this->requireGeneration($generationId);

        if (! $generation->isReusableAsSource()) {
            $this->addError(name: 'sourceGenerationId', message: 'Эту генерацию нельзя отправить на изменение.');

            return;
        }

        $this->setMode(VideoGenerationMode::VideoToVideo->value);
        $this->sourceGenerationId = $generation->id;
        $this->generationId = null;
        $this->showGeneration = false;
        $this->dispatch('video-source-selected');
    }

    /**
     * Отправка готового ролика на озвучку: раздел аудио открывается видом
     * «Звук к видео» с уже подставленным роликом — так же, как готовое
     * изображение уходит отсюда на оживление. Вид называется в адресе явно:
     * по одному номеру источника раздел аудио не отличил бы приход отсюда
     * от собственного выбора файла из своей истории.
     */
    public function sendToAudio(int $generationId): void
    {
        $generation = $this->requireGeneration($generationId);

        if (! $generation->isReusableAsSource()) {
            $this->addError(name: 'sourceGenerationId', message: 'Эту генерацию нельзя отправить на озвучку.');

            return;
        }

        $this->redirect(url: route(name: 'audio.index', parameters: [
            'kind' => AudioKind::VideoSound->value,
            'source' => $generation->id,
        ]), navigate: true);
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

    public function render(Seo $seo): View
    {
        $seo->make(
            title: 'Видео — ИИмба',
            description: 'Создание видео в кабинете ИИмбы.',
            keywords: 'видео ИИмбы',
            robots: 'noindex,follow',
            canonical: null,
            og: null,
            twitter: null,
        );

        return view('livewire.video.videos');
    }

    /**
     * Забыть вычисленную длительность и цену, которая из неё следует.
     */
    private function forgetDuration(): void
    {
        $this->resolvedDurationSeconds = false;

        unset($this->durationSeconds, $this->estimatedPrice);
    }

    /**
     * Выбранные значения параметров, которые модель принимает.
     *
     * @return array<int, VideoGenerationParameterData>
     */
    private function selectedParameters(VideoModel $videoModel): array
    {
        $parameters = [];

        foreach ($videoModel->parameters as $parameter) {
            $value = $this->parameterValues[$parameter->name->value] ?? null;

            if (is_string($value) && $parameter->allows($value)) {
                $parameters[] = new VideoGenerationParameterData(name: $parameter->name, value: $value);
            }
        }

        return $parameters;
    }

    /**
     * Причина отказа словами пользователя: что произошло и что с этим делать.
     */
    private function refusalMessage(VideoGenerationStartResultData $result): string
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
            MediaGenerationRefusalReason::SourceFileMissing => $this->selectedMode()->requiresSourceVideo()
                ? 'Добавьте исходный ролик: загрузите файл или выберите готовую генерацию.'
                : 'Добавьте исходное изображение: загрузите файл или выберите готовую генерацию.',
            // Голос, предел длины текста и нечитаемая запись — причины раздела
            // аудио: здесь они недостижимы и разбираются общим отказом.
            MediaGenerationRefusalReason::VoiceUnavailable,
            MediaGenerationRefusalReason::PromptTooLong,
            MediaGenerationRefusalReason::SourceAudioUnreadable,
            null => 'Генерация не запущена. Попробуйте ещё раз.',
        };
    }

    /**
     * Генерация пользователя или отказ: действие над чужой и несуществующей
     * генерацией одинаково недоступно.
     */
    private function requireGeneration(int $generationId): VideoGeneration
    {
        $generation = VideoGeneration::query()
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->find($generationId);

        if (! $generation instanceof VideoGeneration) {
            abort(404);
        }

        return $generation;
    }

    /**
     * Аккаунт, от имени которого идёт работа с разделом.
     */
    private function account(): User
    {
        $user = $this->guard->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
