<?php

declare(strict_types=1);

namespace App\Integrations\Telegram;

use App\Data\Telegram\BotMessageData;
use App\Data\Telegram\BotMessageResultData;
use App\Data\Telegram\MiniAppLaunchData;
use App\Data\Telegram\WebhookRegistrationResultData;
use App\Integrations\Contracts\MessengerProvider;
use Carbon\CarbonImmutable;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Psr\Log\LoggerInterface;

/**
 * Реализация контракта мессенджера для Telegram. Единственное место, знающее
 * о протоколе Bot API, его путях и способе подписи данных запуска встроенного
 * приложения.
 *
 * Запрос идёт через тот же прокси, что и запросы к AI-провайдерам:
 * доступность api.telegram.org с российских адресов не гарантирована. Пустой
 * токен бота выключает режим целиком — незаполненная настройка не должна
 * ни открывать вход, ни отправлять сообщения.
 */
final class TelegramMessengerProvider implements MessengerProvider
{
    /**
     * Ключ подписи данных запуска встроенного приложения выводится из токена
     * бота с этой солью — так задано протоколом.
     */
    private const string LAUNCH_DATA_SALT = 'WebAppData';

    /** Поля данных запуска, не участвующие в проверяемой строке. */
    private const array LAUNCH_DATA_UNSIGNED_FIELDS = ['hash', 'signature'];

    /**
     * Виды обновлений, нужные боту: запуск с ссылки приходит сообщением,
     * блокировка и разблокировка — сменой положения бота в личном чате.
     * Остальные виды приложению не нужны и вебхуком не запрашиваются.
     */
    private const array WEBHOOK_UPDATE_KINDS = ['message', 'my_chat_member'];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Config $config,
        private readonly Application $application,
        private readonly LoggerInterface $logger,
    ) {}

    public function sendMessage(BotMessageData $message): BotMessageResultData
    {
        $request = $this->request();

        if (! $request instanceof PendingRequest) {
            return BotMessageResultData::unavailable();
        }

        try {
            $response = $request->post(url: $this->endpoint('sendMessage'), data: $this->messageBody($message));
        } catch (ConnectionException) {
            return BotMessageResultData::unavailable();
        }

        if ($response->successful()) {
            return BotMessageResultData::sent();
        }

        if ($this->isRecipientUnreachable($response)) {
            return BotMessageResultData::botBlocked();
        }

        if ($response->serverError()) {
            return BotMessageResultData::unavailable();
        }

        return BotMessageResultData::refused();
    }

    public function registerWebhook(string $url): WebhookRegistrationResultData
    {
        $secret = $this->config->string('telegram.webhook_secret');

        if (trim($secret) === '') {
            return WebhookRegistrationResultData::failed(
                'Секрет вебхука не задан: без него маршрут обновлений закрыт для всех.',
            );
        }

        return $this->applyWebhook(method: 'setWebhook', body: [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => self::WEBHOOK_UPDATE_KINDS,
        ]);
    }

    public function removeWebhook(): WebhookRegistrationResultData
    {
        return $this->applyWebhook(method: 'deleteWebhook', body: []);
    }

    public function verifyLaunchData(string $initData): ?MiniAppLaunchData
    {
        $token = $this->botToken();

        if ($token === null) {
            return null;
        }

        $fields = $this->launchDataFields($initData);
        $hash = $fields['hash'] ?? null;

        if ($hash === null || ! $this->hasValidSignature(fields: $fields, hash: $hash, token: $token)) {
            return null;
        }

        $authorizedAt = $this->authorizedAtOf($fields);

        if (! $authorizedAt instanceof CarbonImmutable || $this->hasExpired($authorizedAt)) {
            return null;
        }

        $user = $this->userOf($fields);
        $telegramUserId = is_array($user) && is_int($user['id'] ?? null) ? $user['id'] : null;

        if ($telegramUserId === null) {
            return null;
        }

        return new MiniAppLaunchData(
            telegramUserId: $telegramUserId,
            authorizedAt: $authorizedAt,
            firstName: $this->stringOf(payload: $user, key: 'first_name'),
            lastName: $this->stringOf(payload: $user, key: 'last_name'),
            username: $this->stringOf(payload: $user, key: 'username'),
            startParam: $fields['start_param'] ?? null,
        );
    }

    /**
     * Тело запроса отправки сообщения. Кнопка открытия встроенного приложения
     * допустима только в личном чате — а другого чата у бота и нет.
     *
     * @return array<string, mixed>
     */
    private function messageBody(BotMessageData $message): array
    {
        $body = [
            'chat_id' => $message->telegramUserId,
            'text' => $message->text,
        ];

        if ($message->button === null) {
            return $body;
        }

        $body['reply_markup'] = [
            'inline_keyboard' => [
                [
                    [
                        'text' => $message->button->label,
                        'web_app' => ['url' => $message->button->url],
                    ],
                ],
            ],
        ];

        return $body;
    }

    /**
     * Нельзя ли писать этому человеку вовсе. Заблокировавший бота, удалённый
     * аккаунт и не открывавший с ботом личного чата отвечают разными кодами,
     * но означают одно: подключение молчит, и повторять отправку незачем.
     */
    private function isRecipientUnreachable(Response $response): bool
    {
        if ($response->forbidden()) {
            return true;
        }

        $description = $this->stringOf(payload: $response->json(), key: 'description');

        return $description !== null
            && str_contains(haystack: mb_strtolower($description), needle: 'chat not found');
    }

    /**
     * Регистрация или снятие адреса вебхука. Отказ не роняет вызывающего:
     * команда выката называет причину словами Telegram и возвращает код отказа.
     *
     * @param  array<string, mixed>  $body
     */
    private function applyWebhook(string $method, array $body): WebhookRegistrationResultData
    {
        $request = $this->request();

        if (! $request instanceof PendingRequest) {
            return WebhookRegistrationResultData::failed('Токен бота не задан или прокси к Telegram недоступен.');
        }

        try {
            $response = $request->post(url: $this->endpoint($method), data: $body);
        } catch (ConnectionException $exception) {
            $this->logger->error(message: 'Адрес вебхука бота не применён: Telegram недоступен.', context: [
                'method' => $method,
            ]);

            return WebhookRegistrationResultData::failed($exception->getMessage());
        }

        if ($response->successful()) {
            return WebhookRegistrationResultData::applied();
        }

        $this->logger->error(message: 'Telegram отказал в применении адреса вебхука бота.', context: [
            'method' => $method,
            'status' => $response->status(),
        ]);

        return WebhookRegistrationResultData::failed($this->stringOf(payload: $response->json(), key: 'description'));
    }

    /**
     * Поля данных запуска в их разобранном виде. Порядок здесь не важен:
     * проверяемая строка собирается по именам полей.
     *
     * @return array<string, string>
     */
    private function launchDataFields(string $initData): array
    {
        $fields = [];

        foreach (explode(separator: '&', string: $initData) as $pair) {
            if ($pair === '') {
                continue;
            }

            $parts = explode(separator: '=', string: $pair, limit: 2);

            $fields[urldecode($parts[0])] = urldecode($parts[1] ?? '');
        }

        return $fields;
    }

    /**
     * Подписаны ли данные ключом этого бота. Проверяемая строка собирается
     * из всех полей, кроме самой подписи, по возрастанию имени поля.
     *
     * @param  array<string, string>  $fields
     */
    private function hasValidSignature(array $fields, string $hash, string $token): bool
    {
        $signed = array_diff_key($fields, array_flip(self::LAUNCH_DATA_UNSIGNED_FIELDS));

        ksort($signed);

        $checkString = implode(separator: "\n", array: array_map(
            static fn (string $key, string $value): string => $key.'='.$value,
            array_keys($signed),
            $signed,
        ));

        $secret = hash_hmac(algo: 'sha256', data: $token, key: self::LAUNCH_DATA_SALT, binary: true);

        return hash_equals(
            known_string: hash_hmac(algo: 'sha256', data: $checkString, key: $secret),
            user_string: $hash,
        );
    }

    /**
     * Момент, когда Telegram подписал данные запуска.
     *
     * @param  array<string, string>  $fields
     */
    private function authorizedAtOf(array $fields): ?CarbonImmutable
    {
        $authDate = $fields['auth_date'] ?? null;

        if ($authDate === null || ! ctype_digit($authDate)) {
            return null;
        }

        return CarbonImmutable::createFromTimestampUTC((int) $authDate);
    }

    /**
     * Протухли ли данные запуска. Срок отсекает повтор перехваченных данных:
     * подпись сама по себе бессрочна.
     */
    private function hasExpired(CarbonImmutable $authorizedAt): bool
    {
        $lifetimeMinutes = $this->config->integer('telegram.launch_data_lifetime_minutes');

        return $authorizedAt->addMinutes($lifetimeMinutes)->isPast();
    }

    /**
     * Описание пользователя из данных запуска: Telegram кладёт его в поле
     * вложенным объектом JSON.
     *
     * @param  array<string, string>  $fields
     */
    private function userOf(array $fields): mixed
    {
        $user = $fields['user'] ?? null;

        return $user === null ? null : json_decode(json: $user, associative: true);
    }

    /**
     * Строковое значение ключа: пустая строка значением не считается.
     */
    private function stringOf(mixed $payload, string $key): ?string
    {
        if (! is_array($payload)) {
            return null;
        }

        $value = $payload[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Готовый запрос к Bot API или `null`, когда обращаться нельзя: без токена
     * бота режим выключен целиком, а без прокси запрос ушёл бы с адреса
     * приложения — такие обращения из рабочих окружений запрещены.
     */
    private function request(): ?PendingRequest
    {
        if ($this->botToken() === null) {
            $this->logger->error('Обращение к Telegram не отправлено: токен бота не задан.');

            return null;
        }

        $proxy = $this->proxy();

        if ($proxy === null && $this->isProxyRequired()) {
            $this->logger->error('Обращение к Telegram не отправлено: прокси не задан.');

            return null;
        }

        $request = $this->http
            ->acceptJson()
            ->timeout($this->config->integer('telegram.timeout'));

        return $proxy === null ? $request : $request->withOptions(['proxy' => $proxy]);
    }

    /**
     * Обязателен ли прокси. Прямые обращения допускает только локальная
     * разработка: в остальных окружениях запрос без прокси уйдёт с адреса
     * приложения, а доступность Telegram с него не гарантирована.
     */
    private function isProxyRequired(): bool
    {
        return ! $this->application->environment('local');
    }

    private function proxy(): ?string
    {
        $proxy = trim($this->config->string('telegram.proxy'));

        return $proxy === '' ? null : $proxy;
    }

    /**
     * Токен бота или `null`, когда режим выключен.
     */
    private function botToken(): ?string
    {
        $token = trim($this->config->string('telegram.bot_token'));

        return $token === '' ? null : $token;
    }

    private function endpoint(string $method): string
    {
        return rtrim(string: $this->config->string('telegram.api_url'), characters: '/')
            .'/bot'.$this->botToken()
            .'/'.$method;
    }
}
