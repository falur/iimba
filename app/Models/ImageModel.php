<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImageModelParameterData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImageSizeLimitsData;
use App\Enums\ImageGenerationMode;
use App\Enums\ImageParameter;
use App\Enums\MediaSourceFileField;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ImageModelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\LaravelData\DataCollection;

/**
 * Запись каталога моделей изображений. Одна запись — один эндпоинт провайдера,
 * поэтому режим является её свойством. Провайдерские поля перезаписывает
 * синхронизация, наши — активность, наценку, название, описание и порядок —
 * она не трогает. Цена за единицу хранится в тысячных долях копейки, а формула
 * количества единиц — правилом расчёта.
 *
 * @property int $id
 * @property ModelProvider $provider
 * @property string $model_code
 * @property ImageGenerationMode $mode
 * @property string $provider_name
 * @property string|null $provider_description
 * @property ModelProviderStatus $provider_status
 * @property bool $is_listed
 * @property bool $is_active
 * @property int|null $markup_percent
 * @property string|null $name
 * @property string|null $description
 * @property int $sort_order
 * @property ImagePriceRuleData|null $price_rule
 * @property string|null $provider_billing_unit
 * @property int|null $provider_unit_price
 * @property ImageSizeLimitsData|null $size_limits
 * @property MediaSourceFileField|null $source_image_field
 * @property int $max_images
 * @property DataCollection<int, ImageModelParameterData> $parameters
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
    'size_limits',
    'source_image_field',
    'max_images',
    'parameters',
    'synced_at',
])]
final class ImageModel extends Model
{
    /** @use HasFactory<ImageModelFactory> */
    use HasFactory;

    /** Наибольшее число изображений за одну генерацию, независимо от возможностей модели. */
    public const int MAX_IMAGES_PER_GENERATION = 4;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => ModelProvider::class,
            'mode' => ImageGenerationMode::class,
            'provider_status' => ModelProviderStatus::class,
            'is_listed' => 'boolean',
            'is_active' => 'boolean',
            'markup_percent' => 'integer',
            'sort_order' => 'integer',
            'price_rule' => ImagePriceRuleData::class,
            'provider_unit_price' => 'integer',
            'size_limits' => ImageSizeLimitsData::class,
            'source_image_field' => MediaSourceFileField::class,
            'max_images' => 'integer',
            'parameters' => DataCollection::class.':'.ImageModelParameterData::class.',default',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * Годится ли модель для нового запроса: она есть в перечне приложения,
     * включена администратором и доступна у провайдера.
     */
    public function isAvailableForNewRequests(): bool
    {
        return $this->is_listed
            && $this->is_active
            && $this->provider_status->isUsable()
            && $this->price_rule instanceof ImagePriceRuleData
            && $this->provider_unit_price !== null
            && ($this->mode !== ImageGenerationMode::ImageEdit || $this->source_image_field instanceof MediaSourceFileField);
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
     * Нужен ли для расчёта размер изображения: он нужен формулам, считающим
     * площадь результата.
     */
    public function requiresImageSize(): bool
    {
        return $this->price_rule?->formula->requiresImageSize() ?? false;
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
     * Отдаёт ли модель больше одного изображения за генерацию: иначе выбор
     * количества пользователю не показывается.
     */
    public function supportsMultipleImages(): bool
    {
        return $this->max_images > 1;
    }

    /**
     * Принимает ли модель такое число изображений за одну генерацию.
     */
    public function allowsImagesCount(int $imagesCount): bool
    {
        return $imagesCount >= 1 && $imagesCount <= $this->max_images;
    }

    /**
     * Выбранные значения параметров, которые модель принимает. Значение, которого
     * нет в её схеме входа, отбрасывается: провайдер его не примет, а цена
     * посчиталась бы не за тот результат.
     *
     * @param  array<int, ImageGenerationParameterData>  $parameters  выбранные значения
     * @return array<int, ImageGenerationParameterData>
     */
    public function allowedParameters(array $parameters): array
    {
        $allowed = [];

        foreach ($parameters as $parameter) {
            if ($this->parameter($parameter->name)?->allows($parameter->value) === true) {
                $allowed[] = $parameter;
            }
        }

        return $allowed;
    }

    /**
     * Описание параметра генерации с его допустимыми значениями.
     */
    public function parameter(ImageParameter $name): ?ImageModelParameterData
    {
        foreach ($this->parameters as $parameter) {
            if ($parameter->name === $name) {
                return $parameter;
            }
        }

        return null;
    }
}
