<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\Video\VideoGenerationParameterData;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationStatus;
use App\Enums\VideoGenerationMode;
use App\Enums\VideoParameter;
use App\Models\Contracts\BelongsToUser;
use Carbon\CarbonImmutable;
use Database\Factories\VideoGenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\LaravelData\DataCollection;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Генерация видео. Статус и результат живут в базе, а не в состоянии
 * компонента, поэтому результат доходит независимо от открытой вкладки.
 * Удалённая пользователем генерация остаётся в системе без файлов: без записи
 * нельзя разобрать спорное списание.
 *
 * Длительность записана числом секунд при запуске: у моделей, предлагающих
 * её параметром, это выбранное значение, у остальных — длина исходного ролика.
 * Дальше она и есть единственный источник расчёта.
 *
 * @property int $id
 * @property int $user_id
 * @property int $video_model_id
 * @property VideoGenerationMode $mode
 * @property MediaGenerationStatus $status
 * @property string $prompt
 * @property DataCollection<int, VideoGenerationParameterData> $parameters
 * @property int $duration_seconds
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
 * @property-read VideoModel $videoModel
 * @property-read Collection<int, BalanceOperation> $balanceOperations
 */
#[Fillable([
    'user_id',
    'video_model_id',
    'mode',
    'status',
    'prompt',
    'parameters',
    'duration_seconds',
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
final class VideoGeneration extends Model implements BelongsToUser, HasMedia
{
    /** @use HasFactory<VideoGenerationFactory> */
    use HasFactory, InteractsWithMedia, SoftDeletes;

    /** Исходный файл режима, которому он нужен. */
    public const string SOURCE_COLLECTION = 'source';

    /** Ролик, полученный от провайдера. */
    public const string RESULT_COLLECTION = 'result';

    /** Свойство медиатеки с длительностью ролика в секундах. */
    public const string DURATION_PROPERTY = 'duration_seconds';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => VideoGenerationMode::class,
            'status' => MediaGenerationStatus::class,
            'parameters' => DataCollection::class.':'.VideoGenerationParameterData::class.',default',
            'duration_seconds' => 'integer',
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
     * Файлы генерации: исходный файл в своей коллекции, результат — в своей.
     * Обе живут в объектном хранилище: диск приложения медиа не хранит.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::SOURCE_COLLECTION)->singleFile();
        $this->addMediaCollection(self::RESULT_COLLECTION)->singleFile();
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
     * @return BelongsTo<VideoModel, $this>
     */
    public function videoModel(): BelongsTo
    {
        return $this->belongsTo(VideoModel::class);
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
     * Снято ли удержание под эту генерацию до её завершения. Так выглядит
     * удержание, закрытое фоновой операцией по истечении срока: сама
     * генерация ещё не завершена, а средства пользователю уже вернулись.
     * Отмена и отказ закрывают удержание вместе с генерацией, поэтому
     * у незавершённой записи закрытое удержание означает ровно истёкший срок.
     */
    public function hasReleasedHold(): bool
    {
        return $this->balanceOperations()
            ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
            ->where(column: 'status', operator: '=', value: BalanceOperationStatus::Closed)
            ->exists();
    }

    /**
     * Возвращено ли удержание под эту генерацию без списания: так кончаются
     * отказ и отмена. Пока генерация не завершена, удержание ещё держится,
     * а у готовой на его месте стоит списание.
     */
    public function isHoldReturned(): bool
    {
        return $this->charged_amount === null && $this->status->isFinished();
    }

    /**
     * Ключ идемпотентности уточнения по этой генерации: общая сверка
     * различает домены только им, а повторный прогон по тому же ключу
     * денег уже не двигает.
     */
    public function reconciliationIdempotencyKey(): string
    {
        return 'video-generation:'.$this->id.':reconcile';
    }

    /**
     * Запросы провайдера, из счетов которых складывается фактическая
     * себестоимость генерации: обращение здесь одно.
     *
     * @return array<int, string>
     */
    public function reconciliationRequestIds(): array
    {
        return $this->provider_request_id === null ? [] : [$this->provider_request_id];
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
     * Можно ли отправить результат на изменение: годится только готовая
     * генерация, у которой остался файл.
     */
    public function isReusableAsSource(): bool
    {
        return $this->status === MediaGenerationStatus::Succeeded
            && $this->resultVideo() instanceof Media;
    }

    /**
     * Исходный файл режима, которому он нужен.
     */
    public function sourceFile(): ?Media
    {
        return $this->getFirstMedia(self::SOURCE_COLLECTION);
    }

    /**
     * Ролик результата.
     */
    public function resultVideo(): ?Media
    {
        return $this->getFirstMedia(self::RESULT_COLLECTION);
    }

    /**
     * Выбранное значение параметра генерации.
     */
    public function parameterValue(VideoParameter $name): ?string
    {
        foreach ($this->parameters as $parameter) {
            if ($parameter->name === $name) {
                return $parameter->value;
            }
        }

        return null;
    }
}
