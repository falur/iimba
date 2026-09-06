<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Data\Chat\ChatModelSyncResultData;
use App\Data\Provider\ChatModelDescriptionData;
use App\Enums\ChatModelProvider;
use App\Enums\ChatModelProviderStatus;
use App\Integrations\Contracts\ChatProvider;
use App\Models\ChatModel;
use Illuminate\Config\Repository as Config;
use Illuminate\Console\Command;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Синхронизация каталога чат-моделей с провайдером. Обновляет только его данные:
 * активность, наценку, название, описание и порядок задаёт администратор,
 * и синхронизация их не затрагивает. Недоступность провайдера оставляет
 * каталог на последних известных данных.
 */
final class SyncChatModels
{
    use AsAction;

    public function __construct(
        private readonly ChatProvider $chatProvider,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(): ChatModelSyncResultData
    {
        $modelCodes = $this->listedModelCodes();
        $catalog = $this->chatProvider->chatModelDescriptions($modelCodes);

        if (! $catalog->isAvailable) {
            return ChatModelSyncResultData::unavailable();
        }

        $unlisted = $this->unlistRemovedModels($modelCodes);
        $created = 0;
        $updated = 0;

        foreach ($catalog->descriptions as $description) {
            $this->store($description) ? $created++ : $updated++;
        }

        $missing = $this->markMissing($catalog->missingModelCodes);

        $result = ChatModelSyncResultData::completed(created: $created, updated: $updated, missing: $missing, unlisted: $unlisted);

        $this->logger->info(message: 'Каталог чат-моделей синхронизирован.', context: [
            'created' => $result->created,
            'updated' => $result->updated,
            'missing' => $result->missing,
            'unlisted' => $result->unlisted,
        ]);

        return $result;
    }

    /**
     * Коды моделей перечня приложения.
     *
     * @return array<int, string>
     */
    private function listedModelCodes(): array
    {
        return array_values(array_filter(
            array: $this->config->array('openrouter.chat_models'),
            callback: static fn (mixed $modelCode): bool => is_string($modelCode) && $modelCode !== '',
        ));
    }

    /**
     * Сохранить данные провайдера. Возвращает `true`, если запись создана.
     */
    private function store(ChatModelDescriptionData $description): bool
    {
        $stored = ChatModel::query()
            ->where(column: 'provider', operator: '=', value: ChatModelProvider::OpenRouter)
            ->where(column: 'model_code', operator: '=', value: $description->modelCode)
            ->first();

        $isNew = ! $stored instanceof ChatModel;
        $chatModel = $stored ?? new ChatModel;

        $chatModel->provider = ChatModelProvider::OpenRouter;
        $chatModel->model_code = $description->modelCode;
        $chatModel->provider_name = $description->name;
        $chatModel->provider_description = $description->description;
        $chatModel->provider_status = $description->isDeprecated
            ? ChatModelProviderStatus::Deprecated
            : ChatModelProviderStatus::Available;
        $chatModel->is_listed = true;
        $chatModel->context_length = $description->contextLength;
        $chatModel->input_price_per_million_tokens = $description->inputPricePerMillionTokens;
        $chatModel->output_price_per_million_tokens = $description->outputPricePerMillionTokens;
        $chatModel->synced_at = now();

        $chatModel->save();

        return $isNew;
    }

    /**
     * Модель перечня, которой у провайдера нет, для новых запросов недоступна.
     *
     * @param  array<int, string>  $modelCodes
     */
    private function markMissing(array $modelCodes): int
    {
        if ($modelCodes === []) {
            return 0;
        }

        return ChatModel::query()
            ->where(column: 'provider', operator: '=', value: ChatModelProvider::OpenRouter)
            ->whereIn(column: 'model_code', values: $modelCodes)
            ->update([
                'provider_status' => ChatModelProviderStatus::Missing,
                'is_listed' => true,
                'synced_at' => now(),
            ]);
    }

    /**
     * Модель, убранная из перечня приложения, из каталога не исчезает:
     * она теряет признак перечня и больше не принимает новых запросов.
     *
     * @param  array<int, string>  $modelCodes
     */
    private function unlistRemovedModels(array $modelCodes): int
    {
        return ChatModel::query()
            ->where(column: 'provider', operator: '=', value: ChatModelProvider::OpenRouter)
            ->where(column: 'is_listed', operator: '=', value: true)
            ->whereNotIn(column: 'model_code', values: $modelCodes)
            ->update(['is_listed' => false]);
    }

    public function getCommandSignature(): string
    {
        return 'chat-models:sync';
    }

    public function getCommandDescription(): string
    {
        return 'Синхронизировать каталог чат-моделей с провайдером';
    }

    public function asCommand(Command $command): int
    {
        $result = $this->handle();

        if (! $result->isProviderAvailable) {
            $command->error('Провайдер недоступен: каталог оставлен на прежних данных.');

            return Command::FAILURE;
        }

        $command->info(sprintf(
            'Каталог синхронизирован: создано %d, обновлено %d, недоступно %d, снято с перечня %d.',
            $result->created,
            $result->updated,
            $result->missing,
            $result->unlisted,
        ));

        return Command::SUCCESS;
    }
}
