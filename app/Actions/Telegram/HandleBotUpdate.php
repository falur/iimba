<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Data\Telegram\BotMessageButtonData;
use App\Data\Telegram\BotUpdateData;
use App\Enums\BotUpdateKind;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Support\MiniAppLink;
use App\Support\TelegramLinkTokens;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Cache\Repository as Cache;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Разбор обновления бота. Бот не собеседник: он умеет запуститься, подключить
 * аккаунт и заметить, что его убрали из личного чата, — больше ничего.
 *
 * Ответное сообщение каждого случая уходит той же очередью, что и остальные
 * сообщения бота: обновление обязано получить ответ сразу, иначе Telegram
 * повторит его, а подключение к этой минуте уже сделано.
 */
final class HandleBotUpdate
{
    use AsAction;

    /** Приветствие: боту есть что открыть, даже когда подключения не случилось. */
    private const string GREETING = 'Это бот сервиса ИИмба. Откройте кабинет — генерации и баланс внутри.';

    /** Подключение состоялось: сообщение подтверждает, что бот может писать. */
    private const string LINKED = 'Аккаунт подключён. Сюда будут приходить сообщения о готовых генерациях.';

    /** Подпись кнопки открытия встроенного приложения. */
    private const string ENTRY_BUTTON_LABEL = 'Открыть кабинет';

    /** Ключ паузы между ответами одному человеку. */
    private const string COOLDOWN_KEY = 'telegram:bot:answered:';

    public function __construct(
        private readonly TelegramLinkTokens $linkTokens,
        private readonly LinkTelegramAccount $linkTelegramAccount,
        private readonly SendBotMessage $sendBotMessage,
        private readonly MiniAppLink $miniAppLink,
        private readonly Cache $cache,
        private readonly Config $config,
    ) {}

    public function handle(BotUpdateData $update): void
    {
        match ($update->kind) {
            BotUpdateKind::Start => $this->start($update),
            BotUpdateKind::BotBlocked => $this->setMuted(telegramUserId: $update->identity->telegramUserId, muted: true),
            BotUpdateKind::BotUnblocked => $this->setMuted(telegramUserId: $update->identity->telegramUserId, muted: false),
        };
    }

    /**
     * Запуск бота. С действующим токеном он подключает аккаунт, иначе просто
     * здоровается: ссылка одноразовая, и человек, открывший бота повторно,
     * получает приветствие с кнопкой, а не отповедь про недействительную
     * ссылку — подключение к этому моменту у него, скорее всего, уже есть.
     */
    private function start(BotUpdateData $update): void
    {
        // Пауза проверяется до обмена токена: иначе придержанный запуск сжёг бы
        // ссылку, ничего не подключив.
        if (! $this->isAnswerAllowed($update->identity->telegramUserId)) {
            return;
        }

        $account = $update->startToken === null ? null : $this->accountOf($update->startToken);

        if (! $account instanceof User) {
            $this->greet(telegramUserId: $update->identity->telegramUserId, text: self::GREETING);

            return;
        }

        // Подключение само ставит подтверждающее сообщение в очередь: только его
        // исход и показывает, может ли бот писать этому человеку.
        $this->linkTelegramAccount->handle(
            account: $account,
            identity: $update->identity,
            confirmationText: self::LINKED,
        );
    }

    /**
     * Не слишком ли часто бот отвечает этому человеку. Страховка от лавины:
     * сбой доставки, из-за которого одно и то же обращение разбирается
     * по кругу, не должен заваливать человека сообщениями.
     */
    private function isAnswerAllowed(int $telegramUserId): bool
    {
        return $this->cache->add(
            key: self::COOLDOWN_KEY.$telegramUserId,
            value: true,
            ttl: $this->config->integer('telegram.reply_cooldown_seconds'),
        );
    }

    /**
     * Аккаунт по токену подключения. Токен гасится обменом, поэтому повторный
     * запуск по той же ссылке аккаунта уже не найдёт. Аккаунт, исчезнувший
     * между выдачей токена и запуском, подключением не становится.
     */
    private function accountOf(string $token): ?User
    {
        $userId = $this->linkTokens->redeem($token);

        return $userId === null ? null : User::query()->whereKey($userId)->first();
    }

    /**
     * Приветствие с кнопкой открытия кабинета.
     */
    private function greet(int $telegramUserId, string $text): void
    {
        $this->sendBotMessage->dispatchJob(
            telegramUserId: $telegramUserId,
            text: $text,
            button: new BotMessageButtonData(
                label: self::ENTRY_BUTTON_LABEL,
                url: $this->miniAppLink->entryUrl(),
            ),
        );
    }

    /**
     * Отметка молчания: бот заблокирован получателем или снова в его списке.
     * Обновление о чужом, ничего не подключавшем человеке менять нечего.
     */
    private function setMuted(int $telegramUserId, bool $muted): void
    {
        $telegramAccount = TelegramAccount::query()
            ->where(column: 'telegram_user_id', operator: '=', value: $telegramUserId)
            ->first();

        if (! $telegramAccount instanceof TelegramAccount) {
            return;
        }

        $telegramAccount->muted_at = $muted ? now() : null;
        $telegramAccount->save();
    }
}
