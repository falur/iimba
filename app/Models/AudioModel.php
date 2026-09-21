<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\Audio\AudioPriceRuleData;
use App\Enums\AudioDurationSource;
use App\Enums\AudioDurationUnit;
use App\Enums\AudioKind;
use App\Enums\MediaSourceFileField;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use Carbon\CarbonImmutable;
use Database\Factories\AudioModelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Запись каталога аудио-моделей. Одна запись — один эндпоинт провайдера,
 * поэтому вид — озвучка, музыка, эффекты или расшифровка — является
 * её свойством: категория провайдера этих видов не различает.
 *
 * Провайдерские поля перезаписывает синхронизация, наши — активность,
 * наценку, название, описание и порядок — она не трогает. Цена за единицу
 * хранится в тысячных долях копейки, а формула количества единиц — правилом
 * расчёта.
 *
 * @property int $id
 * @property ModelProvider $provider
 * @property string $model_code
 * @property AudioKind $kind
 * @property string $provider_name
 * @property string|null $provider_description
 * @property ModelProviderStatus $provider_status
 * @property bool $is_listed
 * @property bool $is_active
 * @property int|null $markup_percent
 * @property string|null $name
 * @property string|null $description
 * @property int $sort_order
 * @property AudioPriceRuleData|null $price_rule
 * @property AudioDurationSource $duration_source
 * @property string|null $provider_billing_unit
 * @property int|null $provider_unit_price
 * @property string|null $prompt_field
 * @property MediaSourceFileField|null $source_file_field
 * @property string|null $lyrics_field
 * @property string|null $voice_field
 * @property string|null $duration_field
 * @property AudioDurationUnit|null $duration_unit
 * @property int|null $duration_min
 * @property int|null $duration_max
 * @property int|null $max_prompt_characters
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, AudioVoice> $voices
 * @property-read Collection<int, AudioGeneration> $generations
 */
#[Fillable([
    'provider',
    'model_code',
    'kind',
    'provider_name',
    'provider_description',
    'provider_status',
    'is_listed',
    'is_active',
    'markup_percent',
    'name',
    'description',
    'sort_order',
    'price_rule',
    'duration_source',
    'provider_billing_unit',
    'provider_unit_price',
    'prompt_field',
    'source_file_field',
    'lyrics_field',
    'voice_field',
    'duration_field',
    'duration_unit',
    'duration_min',
    'duration_max',
    'max_prompt_characters',
    'synced_at',
])]
final class AudioModel extends Model
{
    /** @use HasFactory<AudioModelFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => ModelProvider::class,
            'kind' => AudioKind::class,
            'provider_status' => ModelProviderStatus::class,
            'is_listed' => 'boolean',
            'is_active' => 'boolean',
            'markup_percent' => 'integer',
            'sort_order' => 'integer',
            'price_rule' => AudioPriceRuleData::class,
            'duration_source' => AudioDurationSource::class,
            'provider_unit_price' => 'integer',
            'source_file_field' => MediaSourceFileField::class,
            'duration_unit' => AudioDurationUnit::class,
            'duration_min' => 'integer',
            'duration_max' => 'integer',
            'max_prompt_characters' => 'integer',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * Голоса модели. Перечень принадлежит модели: один и тот же
     * идентификатор голоса у разных моделей — разные голоса.
     *
     * @return HasMany<AudioVoice, $this>
     */
    public function voices(): HasMany
    {
        return $this->hasMany(AudioVoice::class);
    }

    /**
     * Генерации, запущенные на этой модели.
     *
     * @return HasMany<AudioGeneration, $this>
     */
    public function generations(): HasMany
    {
        return $this->hasMany(AudioGeneration::class);
    }

    /**
     * Годится ли модель для нового запроса: она есть в перечне приложения,
     * включена администратором, доступна у провайдера, у неё есть формула
     * и цена за единицу, формуле, считающей по длительности, известно, откуда
     * её брать, а виду с загруженной записью — поле, которым провайдер её
     * принимает.
     */
    public function isAvailableForNewRequests(): bool
    {
        return $this->is_listed
            && $this->is_active
            && $this->provider_status->isUsable()
            && $this->price_rule instanceof AudioPriceRuleData
            && $this->provider_unit_price !== null
            && (! $this->requiresDuration() || $this->hasDurationSource())
            && (! $this->kind->usesSourceFile() || $this->acceptsSourceFile());
    }

    /**
     * Название единицы тарификации у провайдера.
     */
    public function billingUnit(): ?string
    {
        return $this->provider_billing_unit;
    }

    /**
     * Цена провайдера за единицу тарификации в тысячных долях копейки.
     * Без неё генерацию посчитать нечем, и модель новых запросов не принимает.
     */
    public function unitPrice(): ?int
    {
        return $this->provider_unit_price;
    }

    /**
     * Нужна ли для расчёта длительность: она нужна формулам за секунду
     * и за минуту звучания.
     */
    public function requiresDuration(): bool
    {
        return $this->price_rule?->formula->requiresDuration() ?? false;
    }

    /**
     * Предлагает ли модель выбор длительности: поле, его единица и границы
     * приходят из схемы входа вместе.
     */
    public function offersDuration(): bool
    {
        return $this->duration_field !== null
            && $this->duration_unit instanceof AudioDurationUnit
            && $this->duration_min !== null
            && $this->duration_max !== null;
    }

    /**
     * Известно ли, откуда взять длительность: у моделей, предлагающих её
     * параметром, — из их же поля, у расшифровки — из загруженной записи.
     */
    public function hasDurationSource(): bool
    {
        return $this->readsDurationFromSourceFile()
            ? $this->acceptsSourceFile()
            : $this->offersDuration();
    }

    /**
     * Читается ли длительность из загруженной записи, а не из заказанной
     * величины.
     */
    public function readsDurationFromSourceFile(): bool
    {
        return $this->duration_source->isSourceFile();
    }

    /**
     * Принимает ли модель загруженную запись: поле для неё объявлено схемой
     * входа, и без него запрос расшифровки собрать нечем.
     */
    public function acceptsSourceFile(): bool
    {
        return $this->source_file_field instanceof MediaSourceFileField;
    }

    /**
     * Принимает ли модель основной текст. Расшифровка его не принимает:
     * весь её вход — загруженная запись.
     */
    public function acceptsPrompt(): bool
    {
        return $this->prompt_field !== null;
    }

    /**
     * Принимает ли модель текст песни отдельным полем.
     */
    public function acceptsLyrics(): bool
    {
        return $this->lyrics_field !== null;
    }

    /**
     * Выбирается ли у модели голос: он есть у озвучки, и поле для него
     * обязано быть известно.
     */
    public function acceptsVoice(): bool
    {
        return $this->kind->usesVoice() && $this->voice_field !== null;
    }

    /**
     * Укладывается ли текст в предел длины, объявленный схемой модели.
     * Модель без объявленного предела принимает текст любой длины.
     */
    public function acceptsPromptLength(int $characters): bool
    {
        return $this->max_prompt_characters === null || $characters <= $this->max_prompt_characters;
    }

    /**
     * Лежит ли длительность в границах, объявленных моделью.
     */
    public function acceptsDuration(int $seconds): bool
    {
        if (! $this->offersDuration()) {
            return false;
        }

        return $seconds >= (int) $this->duration_min && $seconds <= (int) $this->duration_max;
    }

    /**
     * Наценка модели или наценка по умолчанию, если своя не задана.
     */
    public function markupPercent(int $defaultMarkupPercent): int
    {
        return $this->markup_percent ?? $defaultMarkupPercent;
    }

    /**
     * Название для пользователя: наше, а без него — название провайдера.
     */
    public function displayName(): string
    {
        return $this->name ?? $this->provider_name;
    }

    /**
     * Описание для пользователя: наше, а без него — описание провайдера.
     */
    public function displayDescription(): ?string
    {
        return $this->description ?? $this->provider_description;
    }
}
