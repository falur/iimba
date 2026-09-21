<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AudioKind;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\AudioGenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Генерация аудио. Статус и результат живут в базе, а не в состоянии
 * компонента, поэтому результат доходит независимо от открытой вкладки.
 * Удалённая пользователем генерация остаётся в системе без файлов: без записи
 * нельзя разобрать спорное списание.
 *
 * Длительность записана числом секунд при запуске у моделей, которые её
 * предлагают, и у расшифровки, где её даёт сама загруженная запись;
 * у остальных её нет вовсе. Число оплачиваемых знаков записано там же:
 * длина текста известна до запуска полностью, и списание у моделей
 * за тысячу знаков идёт по ней.
 *
 * Результат расшифровки — текст, а не файл, поэтому он лежит колонкой самой
 * записи: медиатеке класть нечего, и удалённая пользователем генерация
 * сохраняет его администратору вместе с остальными полями.
 *
 * @property int $id
 * @property int $user_id
 * @property int $audio_model_id
 * @property int|null $audio_voice_id
 * @property AudioKind $kind
 * @property MediaGenerationStatus $status
 * @property string $prompt
 * @property string|null $lyrics
 * @property string|null $transcript
 * @property int|null $duration_seconds
 * @property int $prompt_characters
 * @property int $held_amount
 * @property int $markup_percent
 * @property int|null $provider_cost
 * @property int|null $provider_actual_cost
 * @property int|null $charged_amount
 * @property string|null $provider_request_id
 * @property MediaGenerationFailureReason|null $failure_reason
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $reconciled_at
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read AudioModel $audioModel
 * @property-read AudioVoice|null $audioVoice
 * @property-read Collection<int, BalanceOperation> $balanceOperations
 */
#[Fillable([
    'user_id',
    'audio_model_id',
    'audio_voice_id',
    'kind',
    'status',
    'prompt',
    'lyrics',
    'transcript',
    'duration_seconds',
    'prompt_characters',
    'held_amount',
    'markup_percent',
    'provider_cost',
    'provider_actual_cost',
    'charged_amount',
    'provider_request_id',
    'failure_reason',
    'started_at',
    'finished_at',
    'reconciled_at',
])]
final class AudioGeneration extends Model implements HasMedia
{
    /** @use HasFactory<AudioGenerationFactory> */
    use HasFactory, InteractsWithMedia, SoftDeletes;

    /** Файл, полученный от провайдера. */
    public const string RESULT_COLLECTION = 'result';

    /** Запись, загруженная пользователем на расшифровку. */
    public const string SOURCE_COLLECTION = 'source';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AudioKind::class,
            'status' => MediaGenerationStatus::class,
            'duration_seconds' => 'integer',
            'prompt_characters' => 'integer',
            'held_amount' => 'integer',
            'markup_percent' => 'integer',
            'provider_cost' => 'integer',
            'provider_actual_cost' => 'integer',
            'charged_amount' => 'integer',
            'failure_reason' => MediaGenerationFailureReason::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'reconciled_at' => 'datetime',
        ];
    }

    /**
     * Результат генерации и загруженная на расшифровку запись. Оба живут
     * в объектном хранилище: диск приложения медиа не хранит.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::RESULT_COLLECTION)->singleFile();
        $this->addMediaCollection(self::SOURCE_COLLECTION)->singleFile();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Модель, на которой запущена генерация.
     *
     * @return BelongsTo<AudioModel, $this>
     */
    public function audioModel(): BelongsTo
    {
        return $this->belongsTo(AudioModel::class);
    }

    /**
     * Голос озвучки. У музыки и эффектов голоса нет.
     *
     * @return BelongsTo<AudioVoice, $this>
     */
    public function audioVoice(): BelongsTo
    {
        return $this->belongsTo(AudioVoice::class);
    }

    /**
     * Денежные операции этой генерации: удержание, его возврат и списание.
     *
     * @return MorphMany<BalanceOperation, $this>
     */
    public function balanceOperations(): MorphMany
    {
        return $this->morphMany(related: BalanceOperation::class, name: 'subject');
    }

    /**
     * Действующее удержание под эту генерацию, пока оно не закрыто.
     */
    public function activeHold(): ?BalanceOperation
    {
        $hold = $this->balanceOperations()
            ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
            ->where(column: 'status', operator: '=', value: BalanceOperationStatus::Active)
            ->first();

        return $hold instanceof BalanceOperation ? $hold : null;
    }

    /**
     * Ключ идемпотентности уточнения по этой генерации: общая сверка
     * различает домены только им, а повторный прогон по тому же ключу
     * денег уже не двигает.
     */
    public function reconciliationIdempotencyKey(): string
    {
        return 'audio-generation:'.$this->id.':reconcile';
    }

    /**
     * Принадлежит ли генерация этому аккаунту.
     */
    public function belongsToUser(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    /**
     * Занимает ли генерация место в пределе одновременных генераций.
     */
    public function isPending(): bool
    {
        return $this->status->isPending();
    }

    /**
     * Можно ли отменить генерацию: после начала выполнения отмена недоступна.
     */
    public function isCancellable(): bool
    {
        return $this->status->isCancellable();
    }

    /**
     * Файл результата.
     */
    public function resultAudio(): ?Media
    {
        return $this->getFirstMedia(self::RESULT_COLLECTION);
    }

    /**
     * Запись, загруженная пользователем на расшифровку.
     */
    public function sourceAudio(): ?Media
    {
        return $this->getFirstMedia(self::SOURCE_COLLECTION);
    }

    /**
     * Можно ли послушать и скачать результат. У расшифровки файла результата
     * нет: её готовность — сохранённый текст.
     */
    public function hasResult(): bool
    {
        return $this->status === MediaGenerationStatus::Succeeded
            && $this->resultAudio() instanceof Media;
    }

    /**
     * Готов ли текст расшифровки: его можно читать и копировать.
     */
    public function hasTranscript(): bool
    {
        return $this->status === MediaGenerationStatus::Succeeded
            && $this->transcript !== null
            && $this->transcript !== '';
    }
}
