<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Data\Telegram\BotMessageButtonData;
use App\Data\Telegram\BotMessageData;
use App\Data\Telegram\BotMessageResultData;
use App\Enums\QueueName;
use App\Integrations\Contracts\MessengerProvider;
use App\Models\TelegramAccount;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Отправка сообщения телеграм-бота. Единственное место, где исход отправки
 * доходит до записи подключения: право писать человеку даёт не подключение,
 * а его запуск бота, и узнать это можно только попыткой.
 *
 * Отправка живёт в очереди `default` вместе с остальными служебными задачами:
 * недоступность Telegram не должна задерживать ни завершение генерации,
 * ни ответ странице. Судьбу отправителя сообщение не меняет никогда — ни
 * статуса генерации, ни денег его неудача не трогает.
 */
final class SendBotMessage
{
    use AsAction;

    /** Срок задачи: длиннее таймаута запроса к Telegram. Секунды. */
    public const int JOB_TIMEOUT_SECONDS = 60;

    /**
     * Первая отправка и три повтора: недоступность провайдера проходит сама,
     * а вот отказ на тот же запрос повторится дословно — но отличить их
     * по одному ответу нельзя.
     */
    public const int JOB_TRIES = 4;

    /** Задержки повторов: 1, 5 и 15 минут. Секунды. */
    public const array JOB_BACKOFF = [60, 300, 900];

    public function __construct(
        private readonly MessengerProvider $messengerProvider,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Отправить сообщение в личный чат с ботом. Адресом служит идентификатор
     * пользователя Telegram, а не аккаунт приложения: бот отвечает и тому, кто
     * ещё ничего не подключил, — на запуск с негодной ссылкой, например.
     *
     * Молчащему подключению сообщение не уходит: проверка стоит здесь потому,
     * что между постановкой задачи и её работой подключение могло замолчать.
     * Отправлять в таком случае нечего, и вызов возвращает `null`.
     */
    public function handle(int $telegramUserId, string $text, ?BotMessageButtonData $button = null): ?BotMessageResultData
    {
        $telegramAccount = $this->telegramAccountOf($telegramUserId);

        if ($telegramAccount instanceof TelegramAccount && $telegramAccount->isMuted()) {
            return null;
        }

        $result = $this->messengerProvider->sendMessage(new BotMessageData(
            telegramUserId: $telegramUserId,
            text: $text,
            button: $button,
        ));

        if ($result->isBotBlocked() && $telegramAccount instanceof TelegramAccount) {
            $this->mute($telegramAccount);
        }

        return $result;
    }

    /**
     * Подключение этого Telegram, если оно есть.
     */
    private function telegramAccountOf(int $telegramUserId): ?TelegramAccount
    {
        return TelegramAccount::query()
            ->where(column: 'telegram_user_id', operator: '=', value: $telegramUserId)
            ->first();
    }

    /**
     * Пометить подключение молчащим: бот заблокирован получателем, и сообщения
     * по нему не отправляются, пока он не вернёт бота в свой список.
     */
    private function mute(TelegramAccount $telegramAccount): void
    {
        if ($telegramAccount->isMuted()) {
            return;
        }

        $telegramAccount->muted_at = now();
        $telegramAccount->save();
    }

    public function dispatchJob(int $telegramUserId, string $text, ?BotMessageButtonData $button = null): void
    {
        self::dispatch($telegramUserId, $text, $button)->afterCommit();
    }

    /**
     * Очередь `default`: сообщения бота ни к одному из медиа-доменов
     * не принадлежат.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Default->value)
            ->setTries(self::JOB_TRIES)
            ->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    /**
     * @return array<int, int>
     */
    public function getJobBackoff(): array
    {
        return self::JOB_BACKOFF;
    }

    /**
     * Исход, который может закончиться иначе, возвращает задачу в очередь
     * исключением: другого способа попросить повтор с нарастающей задержкой
     * у задачи нет. Заблокировавший бота человек от повтора не передумает,
     * поэтому его отказ задачу завершает.
     */
    public function asJob(int $telegramUserId, string $text, ?BotMessageButtonData $button = null): void
    {
        $result = $this->handle(telegramUserId: $telegramUserId, text: $text, button: $button);

        if ($result instanceof BotMessageResultData && $result->outcome->shouldRetry()) {
            throw new RuntimeException('Сообщение бота не отправлено: '.$result->outcome->value);
        }
    }

    /**
     * Исчерпанные повторы — единственное, что попадает в журнал: сообщение
     * не дошло, и повторять его больше некому. Текст сообщения в журнал
     * не идёт.
     */
    public function jobFailed(Throwable $exception, int $telegramUserId): void
    {
        $this->logger->error(message: 'Сообщение бота не отправлено после исчерпания повторов.', context: [
            'telegram_user_id' => $telegramUserId,
        ]);
    }
}
