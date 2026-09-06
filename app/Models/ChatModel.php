<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ChatModelProvider;
use App\Enums\ChatModelProviderStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ChatModelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Запись каталога чат-моделей. Провайдерские поля перезаписывает синхронизация,
 * наши — активность, наценка, название, описание и порядок — она не трогает.
 * Цены хранятся в тысячных долях копейки за 1 000 000 токенов.
 *
 * @property int $id
 * @property ChatModelProvider $provider
 * @property string $model_code
 * @property string $provider_name
 * @property string|null $provider_description
 * @property ChatModelProviderStatus $provider_status
 * @property bool $is_listed
 * @property bool $is_active
 * @property int|null $markup_percent
 * @property string|null $name
 * @property string|null $description
 * @property int $sort_order
 * @property int $context_length
 * @property int $input_price_per_million_tokens
 * @property int $output_price_per_million_tokens
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'provider',
    'model_code',
    'provider_name',
    'provider_description',
    'provider_status',
    'is_listed',
    'is_active',
    'markup_percent',
    'name',
    'description',
    'sort_order',
    'context_length',
    'input_price_per_million_tokens',
    'output_price_per_million_tokens',
    'synced_at',
])]
final class ChatModel extends Model
{
    /** @use HasFactory<ChatModelFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => ChatModelProvider::class,
            'provider_status' => ChatModelProviderStatus::class,
            'is_listed' => 'boolean',
            'is_active' => 'boolean',
            'markup_percent' => 'integer',
            'sort_order' => 'integer',
            'context_length' => 'integer',
            'input_price_per_million_tokens' => 'integer',
            'output_price_per_million_tokens' => 'integer',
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
            && $this->provider_status->isUsable();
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
