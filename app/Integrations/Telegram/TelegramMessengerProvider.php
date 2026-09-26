<?php

declare(strict_types=1);

namespace App\Integrations\Telegram;

use App\Data\Telegram\BotMessageData;
use App\Data\Telegram\BotMessageResultData;
use App\Data\Telegram\BotUpdateData;
use App\Data\Telegram\BotUpdatesData;
use App\Data\Telegram\MiniAppLaunchData;
use App\Data\Telegram\ReceivedBotUpdateData;
use App\Data\Telegram\TelegramIdentityData;
use App\Data\Telegram\WebhookRegistrationResultData;
use App\Enums\BotUpdateKind;
use App\Integrations\Contracts\MessengerProvider;
use Carbon\CarbonImmutable;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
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

    /**
     * Единственное поле данных запуска, не участвующее в проверяемой строке.
     * Остальные входят в неё все, включая подпись `signature` открытым ключом
     * Telegram: её исключает проверка этим ключом, а проверка ключом бота
     * считает хэш вместе с ней.
     */
    private const string LAUNCH_DATA_HASH_FIELD = 'hash';

    /**
     * Виды обновлений, нужные боту: запуск с ссылки приходит сообщением,
     * блокировка и разблокировка — сменой положения бота в личном чате.
     * Остальные виды приложению не нужны и опросом не запрашиваются.
     */
    private const array BOT_UPDATE_KINDS = ['message', 'my_chat_member'];

    /**
     * Запас к сроку ответа сверх заказанного ожидания: Telegram держит
     * соединение ровно столько, сколько попросили, и обрывать его самим
     * на этой же секунде нельзя.
     */
    private const int UPDATES_RESPONSE_GRACE_SECONDS = 10;

    /** Команда запуска бота: с токеном подключения или без него. */
    private const string START_COMMAND = '/start';

    /**
     * Предел стартового параметра у Telegram: длиннее он в ссылку на бота
     * не помещается. Знаки.
     */
    private const int START_PARAMETER_LENGTH_LIMIT = 64;

    /** Положения бота в личном чате, при которых писать человеку нельзя. */
    private const array BLOCKED_STATUSES = ['kicked', 'left'];

    /** Вид чата, о положении бота в котором приложение делает выводы. */
    private const string PRIVATE_CHAT = 'private';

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

    public function fetchUpdates(?int $offset, int $waitSeconds): ?BotUpdatesData
    {
        $request = $this->request($waitSeconds + self::UPDATES_RESPONSE_GRACE_SECONDS);

        if (! $request instanceof PendingRequest) {
            return null;
        }

        $body = [
            'timeout' => $waitSeconds,
            'allowed_updates' => self::BOT_UPDATE_KINDS,
        ];

        if ($offset !== null) {
            $body['offset'] = $offset;
        }

        try {
            $response = $request->post(url: $this->endpoint('getUpdates'), data: $body);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            $this->logger->error(message: 'Telegram отказал в выдаче обновлений бота.', context: [
                'status' => $response->status(),
            ]);

            return null;
        }

        return $this->updatesOf($response->json('result'));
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
            $this->refuseLaunch('подпись данных запуска не сошлась с ключом бота');

            return null;
        }

        $authorizedAt = $this->authorizedAtOf($fields);

        if (! $authorizedAt instanceof CarbonImmutable) {
            $this->refuseLaunch('в данных запуска нет отметки времени');

            return null;
        }

        if ($this->hasExpired($authorizedAt)) {
            $this->refuseLaunch('данные запуска просрочены');

            return null;
        }

        $user = $this->userOf($fields);
        $telegramUserId = is_array($user) && is_int($user['id'] ?? null) ? $user['id'] : null;

        if ($telegramUserId === null) {
            $this->refuseLaunch('в данных запуска нет идентификатора человека');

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
     * Причина отказа во входе из встроенного приложения. Наружу она не уходит:
     * ответ один на все причины, — но без неё разбор отказа на рабочем сервере
     * сводится к гаданию. Сами данные запуска в журнал не попадают.
     */
    private function refuseLaunch(string $reason): void
    {
        $this->logger->warning(message: 'Вход из встроенного приложения отклонён.', context: [
            'reason' => $reason,
        ]);
    }

    /**
     * Разбор порции обновлений. Наружу выходят все пришедшие, а не только
     * разобранные: неинтересный вид тоже считается полученным, иначе Telegram
     * отдавал бы его снова и снова. Обновление без номера пропускается —
     * ни подтвердить, ни отличить от повтора его нечем.
     */
    private function updatesOf(mixed $result): BotUpdatesData
    {
        if (! is_array($result)) {
            return new BotUpdatesData(updates: []);
        }

        $updates = [];

        foreach ($result as $payload) {
            if (! is_array($payload)) {
                continue;
            }

            $updateId = $payload['update_id'] ?? null;

            if (! is_int($updateId)) {
                continue;
            }

            $updates[] = new ReceivedBotUpdateData(
                updateId: $updateId,
                payload: $this->payloadOf($payload),
                update: $this->updateOf($payload),
            );
        }

        return new BotUpdatesData(updates: $updates);
    }

    /**
     * Тело обновления строкой. Оно хранится ровно как пришло и нужно только
     * для разбора происшествий постфактум, поэтому непредставимый байт
     * заменяется, а не роняет круг опроса: иначе одно негодное обновление
     * встало бы поперёк всей порции и повторялось бы бесконечно.
     *
     * @param  array<array-key, mixed>  $payload
     */
    private function payloadOf(array $payload): string
    {
        $encoded = json_encode(value: $payload, flags: JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return is_string($encoded) ? $encoded : '';
    }

    /**
     * Разбор одного обновления. Приложению нужны только запуск и смена
     * положения бота в личном чате — пришедшее сверх того разбору
     * не подлежит.
     *
     * @param  array<array-key, mixed>  $payload
     */
    private function updateOf(array $payload): ?BotUpdateData
    {
        $text = $this->textAt(payload: $payload, path: 'message.text');

        if (str_starts_with(haystack: $text, needle: self::START_COMMAND)) {
            return $this->startUpdateOf(payload: $payload, text: $text);
        }

        $status = $this->textAt(payload: $payload, path: 'my_chat_member.new_chat_member.status');

        if ($status === '') {
            return null;
        }

        return $this->membershipUpdateOf(payload: $payload, status: $status);
    }

    /**
     * Запуск бота. Стартовый параметр приходит вторым словом команды: Telegram
     * подставляет его сам из ссылки, по которой человек пришёл.
     *
     * @param  array<array-key, mixed>  $payload
     */
    private function startUpdateOf(array $payload, string $text): ?BotUpdateData
    {
        $identity = $this->identityOf(Arr::get(array: $payload, key: 'message.from'));

        if (! $identity instanceof TelegramIdentityData) {
            return null;
        }

        return new BotUpdateData(
            kind: BotUpdateKind::Start,
            identity: $identity,
            startToken: $this->startTokenOf($text),
        );
    }

    /**
     * Код подключения из команды запуска. Стартовый параметр Telegram
     * ограничивает 64 знаками, а текст сообщения — нет: человек вправе
     * написать боту «/start» и сколько угодно слов следом. Такой текст кодом
     * подключения быть не может, поэтому запуск остаётся приветствием.
     */
    private function startTokenOf(string $text): ?string
    {
        $token = trim(mb_substr(string: $text, start: mb_strlen(self::START_COMMAND)));

        if ($token === '' || mb_strlen($token) > self::START_PARAMETER_LENGTH_LIMIT) {
            return null;
        }

        return $token;
    }

    /**
     * Смена положения бота в личном чате: человек заблокировал его или вернул.
     *
     * Это же обновление приходит, когда бота добавили в группу или убрали
     * оттуда, и статусы там те же самые. О личном чате групповое обновление
     * не говорит ничего, поэтому разбору подлежит только личное: иначе бот,
     * убранный из группы, погасил бы сообщения тому, кто в личном чате
     * его не трогал.
     *
     * @param  array<array-key, mixed>  $payload
     */
    private function membershipUpdateOf(array $payload, string $status): ?BotUpdateData
    {
        if (Arr::get(array: $payload, key: 'my_chat_member.chat.type') !== self::PRIVATE_CHAT) {
            return null;
        }

        $identity = $this->identityOf(Arr::get(array: $payload, key: 'my_chat_member.from'));

        if (! $identity instanceof TelegramIdentityData) {
            return null;
        }

        return new BotUpdateData(
            kind: in_array(needle: $status, haystack: self::BLOCKED_STATUSES, strict: true)
                ? BotUpdateKind::BotBlocked
                : BotUpdateKind::BotUnblocked,
            identity: $identity,
        );
    }

    /**
     * Строковое поле обновления по вложенному пути: отсутствующее и любое
     * нестроковое значение считаются пустой строкой.
     *
     * @param  array<array-key, mixed>  $payload
     */
    private function textAt(array $payload, string $path): string
    {
        $value = Arr::get(array: $payload, key: $path);

        return is_string($value) ? trim($value) : '';
    }

    /**
     * Кто прислал обновление. Обновление без идентификатора человека ничего
     * не значит: адресовать по нему нечего.
     */
    private function identityOf(mixed $from): ?TelegramIdentityData
    {
        if (! is_array($from) || ! is_int($from['id'] ?? null)) {
            return null;
        }

        return new TelegramIdentityData(
            telegramUserId: $from['id'],
            firstName: $this->stringOf(payload: $from, key: 'first_name'),
            lastName: $this->stringOf(payload: $from, key: 'last_name'),
            username: $this->stringOf(payload: $from, key: 'username'),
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
     * из всех полей, кроме самого хэша, по возрастанию имени поля.
     *
     * @param  array<string, string>  $fields
     */
    private function hasValidSignature(array $fields, string $hash, string $token): bool
    {
        $signed = $fields;
        unset($signed[self::LAUNCH_DATA_HASH_FIELD]);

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
     *
     * Срок ответа задаёт вызывающий только там, где он заведомо иной: опрос
     * держит соединение открытым дольше обычного обращения.
     */
    private function request(?int $timeoutSeconds = null): ?PendingRequest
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
            ->timeout($timeoutSeconds ?? $this->config->integer('telegram.timeout'));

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
