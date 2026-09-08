<?php

declare(strict_types=1);

namespace App\Integrations\OpenRouter;

use App\Data\Provider\ChatCompletionMessageData;
use App\Data\Provider\ChatCompletionRequestData;
use App\Data\Provider\ChatCompletionResultData;
use App\Data\Provider\ChatModelCatalogData;
use App\Enums\ChatCompletionFailureReason;
use App\Integrations\Contracts\ChatProvider;
use Closure;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;

/**
 * Реализация контракта чат-моделей для OpenRouter. Единственное место, знающее
 * о его протоколе и путях. Наружу уходят только роль и текст сообщений:
 * ни идентификатора пользователя, ни чата, ни сведений о балансе в запросе нет.
 */
final class OpenRouterChatProvider implements ChatProvider
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly Config $config,
        private readonly Application $application,
        private readonly LoggerInterface $logger,
        private readonly OpenRouterChatModelCatalog $catalog,
        private readonly OpenRouterCompletionStreamReader $streamReader,
    ) {}

    public function chatModelDescriptions(array $modelCodes): ChatModelCatalogData
    {
        $proxy = $this->proxy();

        if ($proxy === null && $this->isProxyRequired()) {
            $this->logger->error(message: 'Каталог моделей не запрошен: прокси к провайдеру не задан.', context: [
                'reason' => ChatCompletionFailureReason::ProxyUnavailable->value,
            ]);

            return ChatModelCatalogData::unavailable();
        }

        try {
            $response = $this->request(proxy: $proxy, timeout: 'catalog')->get($this->endpoint('models'));
        } catch (ConnectionException $exception) {
            $this->logger->error(message: 'Каталог моделей провайдера не получен.', context: [
                'reason' => $this->connectionFailureReason($exception)->value,
            ]);

            return ChatModelCatalogData::unavailable();
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Провайдер ответил ошибкой на запрос каталога моделей.', context: [
                'reason' => ChatCompletionFailureReason::ProviderError->value,
                'status' => $response->status(),
            ]);

            return ChatModelCatalogData::unavailable();
        }

        return $this->catalog->fromPayload(payload: $response->json(), modelCodes: $modelCodes);
    }

    public function streamChatCompletion(ChatCompletionRequestData $request, Closure $onChunk): ChatCompletionResultData
    {
        $proxy = $this->proxy();

        if ($proxy === null && $this->isProxyRequired()) {
            $this->logger->error(message: 'Запрос к провайдеру не отправлен: прокси не задан.', context: [
                'reason' => ChatCompletionFailureReason::ProxyUnavailable->value,
            ]);

            return ChatCompletionResultData::failed(ChatCompletionFailureReason::ProxyUnavailable);
        }

        try {
            $response = $this->request(proxy: $proxy, timeout: 'stream')
                ->withOptions(['stream' => true])
                ->post(url: $this->endpoint('chat_completions'), data: $this->completionBody($request));
        } catch (ConnectionException $exception) {
            $reason = $this->connectionFailureReason($exception);

            $this->logger->error(message: 'Запрос дополнения к провайдеру не выполнен.', context: [
                'reason' => $reason->value,
            ]);

            return ChatCompletionResultData::failed($reason);
        }

        if ($response->failed()) {
            $this->logger->error(message: 'Провайдер ответил ошибкой на запрос дополнения.', context: [
                'reason' => ChatCompletionFailureReason::ProviderError->value,
                'status' => $response->status(),
            ]);

            return ChatCompletionResultData::failed(ChatCompletionFailureReason::ProviderError);
        }

        return $this->streamReader->read(body: $this->bodyOf($response), onChunk: $onChunk);
    }

    /**
     * Тело запроса дополнения. Статистику токенов провайдер присылает
     * последним событием только по явному запросу.
     *
     * @return array<string, mixed>
     */
    private function completionBody(ChatCompletionRequestData $request): array
    {
        return [
            'model' => $request->modelCode,
            'messages' => array_map(
                static fn (ChatCompletionMessageData $message): array => [
                    'role' => $message->role->value,
                    'content' => $message->content,
                ],
                $request->messages,
            ),
            'stream' => true,
            'usage' => ['include' => true],
        ];
    }

    private function request(?string $proxy, string $timeout): PendingRequest
    {
        $request = $this->http
            ->withToken($this->config->string('openrouter.key'))
            ->acceptJson()
            ->timeout($this->config->integer('openrouter.timeouts.'.$timeout));

        return $proxy === null ? $request : $request->withOptions(['proxy' => $proxy]);
    }

    /**
     * Обязателен ли прокси. Прямые обращения допускает только локальная
     * разработка: в остальных окружениях запрос без прокси уйдёт с адреса
     * приложения, а такие обращения к провайдеру запрещены.
     */
    private function isProxyRequired(): bool
    {
        return ! $this->application->environment('local');
    }

    /**
     * Адрес прокси или `null`, если он не задан: в рабочем окружении без него
     * запрос не уходит вовсе, в локальной разработке идёт напрямую.
     */
    private function proxy(): ?string
    {
        $proxy = trim($this->config->string('openrouter.proxy'));

        return $proxy === '' ? null : $proxy;
    }

    private function endpoint(string $path): string
    {
        return rtrim(string: $this->config->string('openrouter.base_url'), characters: '/')
            .'/'
            .ltrim(string: $this->config->string('openrouter.paths.'.$path), characters: '/');
    }

    private function bodyOf(Response $response): StreamInterface
    {
        return $response->toPsrResponse()->getBody();
    }

    /**
     * Истёкший срок ожидания и недоступность прокси приходят одним типом
     * исключения, а различает их только текст сообщения транспорта.
     */
    private function connectionFailureReason(ConnectionException $exception): ChatCompletionFailureReason
    {
        $message = mb_strtolower($exception->getMessage());

        return str_contains(haystack: $message, needle: 'timed out') || str_contains(haystack: $message, needle: 'timeout')
            ? ChatCompletionFailureReason::Timeout
            : ChatCompletionFailureReason::ProxyUnavailable;
    }
}
