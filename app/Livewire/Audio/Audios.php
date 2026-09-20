<?php

declare(strict_types=1);

namespace App\Livewire\Audio;

use App\Actions\Audio\CancelAudioGeneration;
use App\Actions\Audio\DeleteAudioGeneration;
use App\Actions\Audio\EstimateAudioGenerationPrice;
use App\Actions\Audio\ListAvailableAudioModels;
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
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/**
 * Раздел аудио: форма генерации и история с деталями. Пользователь видит
 * только свои генерации, а результат доходит независимо от открытой вкладки —
 * страница опрашивает состояние, пока среди генераций есть незавершённые.
 *
 * Вид — озвучка, музыка или эффекты — ограничивает список моделей, а форма
 * показывает поля выбранной модели: текст, текст песни, голос и длительность
 * там, где модель их принимает.
 */
#[Layout('components.layouts.app')]
#[Title('Аудио')]
final class Audios extends Component
{
    use Interactions;

    /** Открытая генерация; `null` — раздел без деталей. */
    public ?int $generationId = null;

    public bool $showGeneration = false;

    /** Выбранный вид: озвучка, музыка, эффекты. */
    public string $kind = AudioKind::Speech->value;

    public ?int $audioModelId = null;

    public ?int $audioVoiceId = null;

    /** Язык, по которому отбираются голоса; пустая строка — все языки. */
    public string $language = '';

    #[Validate('required|string|min:1|max:20000', as: 'текст')]
    public string $prompt = '';

    #[Validate('nullable|string|max:5000', as: 'текст песни')]
    public string $lyrics = '';

    #[Validate(as: 'длительность')]
    public ?int $durationSeconds = null;

    private Guard $guard;

    private ListAvailableAudioModels $listAvailableAudioModels;

    private EstimateAudioGenerationPrice $estimateAudioGenerationPrice;

    /**
     * Зависимости приходят на каждом запросе: у Livewire-компонента
     * конструктора нет, а вычисляемым свойствам контейнер аргументы
     * не передаёт.
     */
    public function boot(
        Guard $guard,
        ListAvailableAudioModels $listAvailableAudioModels,
        EstimateAudioGenerationPrice $estimateAudioGenerationPrice,
    ): void {
        $this->guard = $guard;
        $this->listAvailableAudioModels = $listAvailableAudioModels;
        $this->estimateAudioGenerationPrice = $estimateAudioGenerationPrice;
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
     * Границы длительности проверяет сервер, а не только разметка поля:
     * значение приходит с клиента, и атрибуты `min` и `max` его не держат.
     * Без проверки длительность вне границ модели дошла бы до запуска
     * и вернулась бы отказом «модель недоступна» — советом, который ошибку
     * в собственном поле не исправляет.
     *
     * @return array<string, string>
     */
    protected function rules(): array
    {
        $audioModel = $this->selectedModel();

        if (! $audioModel instanceof AudioModel || ! $audioModel->offersDuration()) {
            return [];
        }

        return ['durationSeconds' => sprintf(
            'required|integer|min:%d|max:%d',
            (int) $audioModel->duration_min,
            (int) $audioModel->duration_max,
        )];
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
            promptCharacters: mb_strlen($this->prompt),
            durationSeconds: $audioModel->offersDuration() ? $this->durationSeconds : null,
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
        $this->lyrics = '';
        $this->durationSeconds = null;
        $this->resetErrorBag();

        unset($this->models, $this->selectedKind, $this->selectedModel, $this->voices, $this->languages, $this->estimatedPrice);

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

        unset($this->estimatedPrice);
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
        unset($this->estimatedPrice);
    }

    public function updatedPrompt(): void
    {
        unset($this->estimatedPrice);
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
                prompt: $this->prompt,
                lyrics: $this->lyrics === '' ? null : $this->lyrics,
                audioVoiceId: $this->audioVoiceId,
                durationSeconds: $audioModel->offersDuration() ? $this->durationSeconds : null,
            ),
        );

        if (! $result->isStarted) {
            $this->addError(name: 'prompt', message: $this->refusalMessage(result: $result, audioModel: $audioModel));

            return;
        }

        $this->prompt = '';
        $this->lyrics = '';
        $this->dispatch('account-updated');
        $this->dispatch('audio-generation-started', generationId: $result->generationId);
        $this->toast()->success('Генерация запущена')->send();

        unset($this->generations, $this->hasPendingGenerations, $this->estimatedPrice);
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
            // Исходного файла раздел аудио не принимает: причина недостижима
            // и разбирается общим отказом.
            MediaGenerationRefusalReason::SourceFileMissing,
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
