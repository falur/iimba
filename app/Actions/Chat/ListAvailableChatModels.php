<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Data\Chat\ChatModelOptionData;
use App\Enums\ChatModelProviderStatus;
use App\Models\ChatModel;
use App\Support\ApplicationSettings;
use App\Support\ChatPricing;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Модели, доступные для нового запроса, с ценами за 1000 токенов.
 * Выключенные и недоступные у провайдера модели в выбор не попадают.
 */
final class ListAvailableChatModels
{
    use AsAction;

    public function __construct(private readonly ApplicationSettings $settings) {}

    /**
     * @return array<int, ChatModelOptionData>
     */
    public function handle(): array
    {
        $defaultMarkupPercent = $this->settings->defaultMarkupPercent();

        return ChatModel::query()
            ->where(column: 'is_listed', operator: '=', value: true)
            ->where(column: 'is_active', operator: '=', value: true)
            ->where(column: 'provider_status', operator: '=', value: ChatModelProviderStatus::Available)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ChatModel $chatModel): ChatModelOptionData => new ChatModelOptionData(
                id: $chatModel->id,
                name: $chatModel->displayName(),
                description: $chatModel->displayDescription(),
                inputPricePer1000Tokens: ChatPricing::pricePer1000Tokens(
                    pricePerMillionTokens: $chatModel->input_price_per_million_tokens,
                    markupPercent: $chatModel->markupPercent($defaultMarkupPercent),
                ),
                outputPricePer1000Tokens: ChatPricing::pricePer1000Tokens(
                    pricePerMillionTokens: $chatModel->output_price_per_million_tokens,
                    markupPercent: $chatModel->markupPercent($defaultMarkupPercent),
                ),
                contextLength: $chatModel->context_length,
            ))
            ->all();
    }
}
