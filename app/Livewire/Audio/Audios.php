<?php

declare(strict_types=1);

namespace App\Livewire\Audio;

use App\Actions\Audio\CancelAudioGeneration;
use App\Actions\Audio\DeleteAudioGeneration;
use App\Actions\Audio\EstimateAudioGenerationPrice;
use App\Actions\Audio\ListAvailableAudioModels;
use App\Actions\Audio\ResolveAudioDuration;
use App\Actions\Audio\StartAudioGeneration;
use App\Data\Audio\AudioGenerationRequestData;
use App\Data\Audio\AudioGenerationStartResultData;
use App\Data\Audio\AudioModelOptionData;
use App\Data\Audio\AudioVoiceOptionData;
use App\Enums\AudioKind;
use App\Enums\MediaGenerationRefusalReason;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\User;
use App\Support\Money;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\MessageBag;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use TallStackUi\Traits\Interactions;

/**
 * Раздел аудио: форма генерации и история с деталями. Пользователь видит
 * только свои генерации, а результат доходит независимо от открытой вкладки —
 * страница опрашивает состояние, пока среди генераций есть незавершённые.
 *
 * Вид — озвучка, музыка, эффекты или расшифровка — ограничивает список
 * моделей, а форма показывает поля выбранной модели: текст, текст песни,
 * голос и длительность там, где модель их принимает. У расшифровки полей
 * нет вовсе: вместо них загрузка записи, и цена появляется, как только
 * прочитана её длительность.
 */
#[Layout('components.layouts.app')]
#[Title('Аудио')]
final class Audios extends Component
{
    use Interactions, WithFileUploads;

    /** Предел размера загружаемой записи в килобайтах: тот же, что у роликов. */
    private const int MAX_SOURCE_KILOBYTES = 102_400;

    /** Форматы записи, которые принимает расшифровка. */
    private const string SOURCE_MIMES = 'mp3,wav,m4a,ogg';

    /** Открытая генерация; `null` — раздел без деталей. */
    public ?int $generationId = null;

    public bool $showGeneration = false;

    /** Выбранный вид: озвучка, музыка, эффекты, расшифровка. */
    public string $kind = AudioKind::Speech->value;

    public ?int $audioModelId = null;

    public ?int $audioVoiceId = null;

    /** Язык, по которому отбираются голоса; пустая строка — все языки. */
    public string $language = '';

    #[Validate(as: 'текст')]
    public string $prompt = '';

    #[Validate(as: 'текст песни')]
    public string $lyrics = '';

    #[Validate(as: 'длительность')]
    public ?int $durationSeconds = null;

    /** Запись, загруженная на расшифровку. */
    #[Validate(as: 'запись')]
    public ?TemporaryUploadedFile $sourceFile = null;

    private Guard $guard;

    private ListAvailableAudioModels $listAvailableAudioModels;

    private EstimateAudioGenerationPrice $estimateAudioGenerationPrice;

    private ResolveAudioDuration $resolveAudioDuration;

    /** Уже прочитанная длительность записи; `false` — чтения ещё не было. */
    private int|false|null $resolvedSourceDurationSeconds = false;

    /**
     * Зависимости приходят на каждом запросе: у Livewire-компонента
     * конструктора нет, а вычисляемым свойствам контейнер аргументы
     * не передаёт.
     */
    public function boot(
        Guard $guard,
        ListAvailableAudioModels $listAvailableAudioModels,
        EstimateAudioGenerationPrice $estimateAudioGenerationPrice,
        ResolveAudioDuration $resolveAudioDuration,
    ): void {
        $this->guard = $guard;
        $this->listAvailableAudioModels = $listAvailableAudioModels;
        $this->estimateAudioGenerationPrice = $estimateAudioGenerationPrice;
        $this->resolveAudioDuration = $resolveAudioDuration;
    }

    /**
     * Чужая генерация не открывается: для пользователя её не существует.
     *
     * Вид открытой генерации выставляется до подбора модели: модели
     * отбираются по виду, и подбор, сделанный раньше, оставил бы в форме
     * модель чужого вида — с её полями, её голосом и её ценой.
     */
    public function mount(?AudioGeneration $generation = null): void
    {
        if ($generation instanceof AudioGeneration) {
            if (! $generation->belongsToUser($this->account())) {
                abort(404);
            }

            $this->generationId = $generation->id;
            $this->showGeneration = true;
            $this->kind = $generation->kind->value;
        }

        $this->selectFirstModel();
    }

    /**
     * Правила зависят от выбранной модели: текст обязателен там, где модель
     * его принимает, запись — там, где вид работает с загруженным файлом,
     * а длительность обязана лежать в границах модели.
     *
     * Границы длительности проверяет сервер, а не только разметка поля:
     * значение приходит с клиента, и атрибуты `min` и `max` его не держат.
     * Без проверки длительность вне границ модели дошла бы до запуска
     * и вернулась бы отказом «модель недоступна» — советом, который ошибку
     * в собственном поле не исправляет. Формат и размер записи проверяются
     * по той же причине: отказ провайдера на негодном файле объяснил бы
     * пользователю меньше, чем подпись под полем загрузки.
     *
     * @return array<string, string>
     */
    protected function rules(): array
    {
        $audioModel = $this->selectedModel();
        $acceptsPrompt = ! $audioModel instanceof AudioModel || $audioModel->acceptsPrompt();

        $rules = [
            'prompt' => $acceptsPrompt ? 'required|string|min:1' : 'nullable|string',
            'lyrics' => 'nullable|string|max:5000',
        ];

        if ($audioModel instanceof AudioModel && $audioModel->kind->usesSourceFile()) {
            $rules['sourceFile'] = sprintf(
                'required|file|mimes:%s|max:%d',
                self::SOURCE_MIMES,
                self::MAX_SOURCE_KILOBYTES,
            );
        }

        if ($audioModel instanceof AudioModel && $audioModel->offersDuration()) {
            $rules['durationSeconds'] = sprintf(
                'required|integer|min:%d|max:%d',
                (int) $audioModel->duration_min,
                (int) $audioModel->duration_max,
            );
        }

        return $rules;
    }

    /**
     * Модели выбранного вида с примерной ценой.
     *
     * @return array<int, AudioModelOptionData>
     */
    #[Computed]
    public function models(): array
    {
        return $this->listAvailableAudioModels->handle($this->selectedKind());
    }

    /**
     * Выбранный вид генерации.
     */
    #[Computed]
    public function selectedKind(): AudioKind
    {
        return AudioKind::tryFrom($this->kind) ?? AudioKind::Speech;
    }

    #[Computed]
    public function selectedModel(): ?AudioModel
    {
        if ($this->audioModelId === null) {
            return null;
        }

        $audioModel = AudioModel::query()->find($this->audioModelId);

        return $audioModel instanceof AudioModel && $audioModel->isAvailableForNewRequests() ? $audioModel : null;
    }

    /**
     * Голоса выбранной модели, отобранные по языку.
     *
     * @return array<int, AudioVoiceOptionData>
     */
    #[Computed]
    public function voices(): array
    {
        $audioModel = $this->selectedModel();

        if (! $audioModel instanceof AudioModel) {
            return [];
        }

        return $this->listAvailableAudioModels->voices(
            audioModel: $audioModel,
            language: $this->language === '' ? null : $this->language,
        );
    }

    /**
     * Языки, на которых говорят голоса выбранной модели.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function languages(): array
    {
        $audioModel = $this->selectedModel();

        return $audioModel instanceof AudioModel ? $this->listAvailableAudioModels->languages($audioModel) : [];
    }

    /**
     * Длительность, по которой считается цена: заказанная у моделей,
     * предлагающих её полем, и длительность загруженной записи
     * у расшифровки. Тот же расчёт делает запуск — иначе показанная
     * и удержанная суммы разошлись бы.
     *
     * Прочитанное держится своим полем: длительность спрашивают и подпись
     * под полем, и цена, и проверка читаемости записи, а каждый разбор
     * контейнера — запуск подпроцесса на файле до 100 МБ. Кэша вычисляемого
     * свойства здесь мало: он работает только на чтении свойства и помнит
     * лишь не-`null` значение, а негодная запись даёт как раз `null` — и всё
     * та же запись разбиралась бы заново на каждое обращение, наполняя журнал
     * повторами одной пользовательской ошибки.
     */
    #[Computed]
    public function sourceDurationSeconds(): ?int
    {
        if ($this->resolvedSourceDurationSeconds !== false) {
            return $this->resolvedSourceDurationSeconds;
        }

        $audioModel = $this->selectedModel();

        if (! $audioModel instanceof AudioModel) {
            return null;
        }

        return $this->resolvedSourceDurationSeconds = $this->resolveAudioDuration->handle(
            audioModel: $audioModel,
            durationSeconds: $this->durationSeconds,
            sourceFile: $this->sourceFile,
        );
    }

    /**
     * Прочитана ли длительность загруженной записи. Пока она не прочитана,
     * цену объявить нечем, и это единственный отказ, о котором расшифровка
     * сообщает до запуска.
     */
    #[Computed]
    public function isSourceUnreadable(): bool
    {
        $audioModel = $this->selectedModel();
        $errors = $this->getErrorBag();

        return $audioModel instanceof AudioModel
            && $audioModel->readsDurationFromSourceFile()
            && $this->sourceFile !== null
            && ($errors instanceof MessageBag ? ! $errors->has('sourceFile') : true)
            && $this->sourceDurationSeconds() === null;
    }

    /**
     * Примерная цена генерации при введённых данных.
     */
    #[Computed]
    public function estimatedPrice(): ?int
    {
        $audioModel = $this->selectedModel();

        if (! $audioModel instanceof AudioModel) {
            return null;
        }

        return $this->estimateAudioGenerationPrice->handle(
            audioModel: $audioModel,
            promptCharacters: $audioModel->acceptsPrompt() ? mb_strlen($this->prompt) : 0,
            durationSeconds: $this->sourceDurationSeconds(),
        );
    }

    /**
     * История генераций пользователя: свежие сверху.
     *
     * @return Collection<int, AudioGeneration>
     */
    #[Computed]
    public function generations(): Collection
    {
        return AudioGeneration::query()
            ->with(['audioModel', 'audioVoice', 'media'])
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->orderByDesc('id')
            ->limit(60)
            ->get();
    }

    #[Computed]
    public function selectedGeneration(): ?AudioGeneration
    {
        if ($this->generationId === null) {
            return null;
        }

        return AudioGeneration::query()
            ->with(['audioModel', 'audioVoice', 'media'])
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
        return $this->generations()->contains(
            static fn (AudioGeneration $generation): bool => $generation->isPending(),
        );
    }

    /**
     * Смена вида начинает форму заново: у видов разные модели и разные поля.
     */
    public function setKind(string $kind): void
    {
        $this->kind = (AudioKind::tryFrom($kind) ?? AudioKind::Speech)->value;
        $this->audioModelId = null;
        $this->audioVoiceId = null;
        $this->language = '';
        $this->prompt = '';
        $this->lyrics = '';
        $this->durationSeconds = null;
        $this->sourceFile = null;
        $this->resetErrorBag();

        unset($this->models, $this->selectedKind, $this->selectedModel, $this->voices, $this->languages);

        $this->forgetSourceDuration();

        $this->selectFirstModel();
    }

    /**
     * Выбор модели подставляет её длительность по умолчанию и первый голос.
     *
     * Ошибка длительности снимается вместе с подстановкой: сообщение называет
     * границу прежней модели, а подставленное значение заведомо верное.
     * Само присваивание проверку не запускает — она идёт только на правку
     * поля пользователем, — поэтому чужое сообщение висело бы над верным
     * значением до следующего ввода.
     */
    public function selectModel(int $audioModelId): void
    {
        $this->audioModelId = $audioModelId;
        $this->audioVoiceId = null;
        $this->language = '';
        $this->lyrics = '';
        unset($this->selectedModel, $this->voices, $this->languages);

        $audioModel = $this->selectedModel();

        $this->durationSeconds = $audioModel instanceof AudioModel
            ? $this->listAvailableAudioModels->defaultDurationSeconds($audioModel)
            : null;

        $this->resetErrorBag('durationSeconds');

        $this->selectFirstVoice();

        $this->forgetSourceDuration();
    }

    /**
     * Смена языка отбирает голоса заново: выбранный голос мог выпасть
     * из списка.
     */
    public function updatedLanguage(): void
    {
        unset($this->voices);

        $this->selectFirstVoice();
    }

    public function updatedDurationSeconds(): void
    {
        $this->forgetSourceDuration();
    }

    public function updatedPrompt(): void
    {
        unset($this->estimatedPrice);
    }

    /**
     * Загруженная запись сразу читается: её длительность и есть число
     * единиц тарификации, поэтому цена появляется вместе с записью.
     */
    public function updatedSourceFile(): void
    {
        $this->forgetSourceDuration();
    }

    /**
     * Убрать загруженную запись: цена вместе с ней исчезает.
     */
    public function clearSourceFile(): void
    {
        $this->sourceFile = null;
        $this->resetErrorBag('sourceFile');

        $this->forgetSourceDuration();
    }

    /**
     * Запуск генерации. Отказ показывается формулировкой причины с её мерой.
     */
    public function startGeneration(StartAudioGeneration $startAudioGeneration): void
    {
        $audioModel = $this->selectedModel();

        if (! $audioModel instanceof AudioModel) {
            $this->addError(name: 'audioModelId', message: 'Выберите доступную модель.');

            return;
        }

        $this->validate();

        $result = $startAudioGeneration->handle(
            user: $this->account(),
            request: new AudioGenerationRequestData(
                audioModelId: $audioModel->id,
                prompt: $audioModel->acceptsPrompt() ? $this->prompt : '',
                lyrics: $this->lyrics === '' ? null : $this->lyrics,
                audioVoiceId: $this->audioVoiceId,
                durationSeconds: $audioModel->offersDuration() ? $this->durationSeconds : null,
                sourceFile: $this->sourceFile,
            ),
        );

        if (! $result->isStarted) {
            $this->addError(
                name: $audioModel->kind->usesSourceFile() ? 'sourceFile' : 'prompt',
                message: $this->refusalMessage(result: $result, audioModel: $audioModel),
            );

            return;
        }

        $this->prompt = '';
        $this->lyrics = '';
        $this->sourceFile = null;
        $this->dispatch('account-updated');
        $this->dispatch('audio-generation-started', generationId: $result->generationId);
        $this->toast()->success('Генерация запущена')->send();

        unset($this->generations, $this->hasPendingGenerations);

        $this->forgetSourceDuration();
    }

    /**
     * Отмена генерации, ещё не ушедшей к провайдеру.
     */
    public function cancelGeneration(int $generationId, CancelAudioGeneration $cancelAudioGeneration): void
    {
        $generation = $this->requireGeneration($generationId);

        $cancelAudioGeneration->handle($generation->id);

        $this->dispatch('account-updated');

        unset($this->generations, $this->selectedGeneration, $this->hasPendingGenerations);
    }

    /**
     * Удаление генерации: из истории она исчезает вместе с файлом,
     * а списание в журнале остаётся.
     */
    public function deleteGeneration(int $generationId, DeleteAudioGeneration $deleteAudioGeneration): void
    {
        $deleteAudioGeneration->handle($this->requireGeneration($generationId));

        if ($this->generationId === $generationId) {
            $this->generationId = null;
            $this->showGeneration = false;
        }

        unset($this->generations, $this->selectedGeneration, $this->hasPendingGenerations);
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
        return view('livewire.audio.audios');
    }

    /**
     * Забыть прочитанную длительность и всё, что из неё следует: цену
     * и признак негодной записи.
     */
    private function forgetSourceDuration(): void
    {
        $this->resolvedSourceDurationSeconds = false;

        unset($this->estimatedPrice, $this->sourceDurationSeconds, $this->isSourceUnreadable);
    }

    private function selectFirstModel(): void
    {
        $firstModel = $this->models()[0] ?? null;

        if ($firstModel !== null) {
            $this->selectModel($firstModel->id);
        }
    }

    /**
     * Первый голос отобранного списка: без выбранного голоса озвучка
     * не запускается.
     */
    private function selectFirstVoice(): void
    {
        $voices = $this->voices();
        $selected = null;

        foreach ($voices as $voice) {
            if ($voice->id === $this->audioVoiceId) {
                $selected = $voice->id;
            }
        }

        $this->audioVoiceId = $selected ?? ($voices[0]->id ?? null);
    }

    /**
     * Причина отказа словами пользователя: что произошло и что с этим делать.
     */
    private function refusalMessage(AudioGenerationStartResultData $result, AudioModel $audioModel): string
    {
        return match ($result->refusalReason) {
            MediaGenerationRefusalReason::ModelUnavailable => 'Модель больше не принимает запросы. Выберите другую.',
            MediaGenerationRefusalReason::ConcurrencyLimit => sprintf(
                'Одновременно выполняется %d генерации. Дождитесь окончания хотя бы одной.',
                $result->pendingCount,
            ),
            MediaGenerationRefusalReason::InsufficientFunds => sprintf(
                'Не хватает %s на балансе. Пополните баланс и повторите запуск.',
                Money::format($result->shortfallAmount),
            ),
            MediaGenerationRefusalReason::VoiceUnavailable => 'Выберите голос: этот больше не доступен.',
            MediaGenerationRefusalReason::PromptTooLong => sprintf(
                'Текст длиннее, чем принимает модель: не больше %d знаков.',
                $audioModel->max_prompt_characters ?? 0,
            ),
            MediaGenerationRefusalReason::SourceFileMissing => 'Загрузите запись для расшифровки.',
            MediaGenerationRefusalReason::SourceAudioUnreadable => 'Запись не прочитана. Попробуйте другой файл: mp3, wav, m4a или ogg.',
            null => 'Генерация не запущена. Попробуйте ещё раз.',
        };
    }

    /**
     * Генерация пользователя или отказ: действие над чужой и несуществующей
     * генерацией одинаково недоступно.
     */
    private function requireGeneration(int $generationId): AudioGeneration
    {
        $generation = AudioGeneration::query()
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->find($generationId);

        if (! $generation instanceof AudioGeneration) {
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
