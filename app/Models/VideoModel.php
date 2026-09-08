<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\Video\VideoModelParameterData;
use App\Data\Video\VideoPriceRuleData;
use App\Enums\MediaSourceFileField;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use App\Enums\VideoGenerationMode;
use App\Enums\VideoParameter;
use Carbon\CarbonImmutable;
use Database\Factories\VideoModelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\LaravelData\DataCollection;

/**
 * Запись каталога моделей видео. Одна запись — один эндпоинт провайдера,
 * поэтому режим является её свойством. Провайдерские поля перезаписывает
 * синхронизация, наши — активность, наценку, название, описание и порядок —
 * она не трогает. Цена за единицу хранится в тысячных долях копейки, а формула
 * количества единиц — правилом расчёта.
 *
 * @property int $id
 * @property ModelProvider $provider
 * @property string $model_code
 * @property VideoGenerationMode $mode
 * @property string $provider_name
 * @property string|null $provider_description
 * @property ModelProviderStatus $provider_status
 * @property bool $is_listed
 * @property bool $is_active
 * @property int|null $markup_percent
 * @property string|null $name
 * @property string|null $description
 * @property int $sort_order
 * @property VideoPriceRuleData|null $price_rule
 * @property string|null $provider_billing_unit
 * @property int|null $provider_unit_price
 * @property MediaSourceFileField|null $source_file_field
 * @property DataCollection<int, VideoModelParameterData> $parameters
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'provider',
    'model_code',
    'mode',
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
    'provider_billing_unit',
    'provider_unit_price',
    'source_file_field',
    'parameters',
    'synced_at',
])]
final class VideoModel extends Model
{
    /** @use HasFactory<VideoModelFactory> */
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
            'mode' => VideoGenerationMode::class,
            'provider_status' => ModelProviderStatus::class,
            'is_listed' => 'boolean',
            'is_active' => 'boolean',
            'markup_percent' => 'integer',
            'sort_order' => 'integer',
            'price_rule' => VideoPriceRuleData::class,
            'provider_unit_price' => 'integer',
            'source_file_field' => MediaSourceFileField::class,
            'parameters' => DataCollection::class.':'.VideoModelParameterData::class.',default',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * Годится ли модель для нового запроса: она есть в перечне приложения,
     * включена администратором, доступна у провайдера, у неё есть формула
     * и цена за единицу, а режиму с исходным файлом известно поле,
     * которым провайдер его принимает.
     */
    public function isAvailableForNewRequests(): bool
    {
        return $this->is_listed
            && $this->is_active
            && $this->provider_status->isUsable()
            && $this->price_rule instanceof VideoPriceRuleData
            && $this->provider_unit_price !== null
            && (! $this->mode->requiresSourceFile() || $this->source_file_field instanceof MediaSourceFileField);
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
     * Нужна ли для расчёта длительность ролика: она нужна формуле за секунду.
     */
    public function requiresDuration(): bool
    {
        return $this->price_rule?->formula->requiresDuration() ?? false;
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

    /**
     * Описание параметра генерации с его допустимыми значениями.
     */
    public function parameter(VideoParameter $name): ?VideoModelParameterData
    {
        foreach ($this->parameters as $parameter) {
            if ($parameter->name === $name) {
                return $parameter;
            }
        }

        return null;
    }
}
