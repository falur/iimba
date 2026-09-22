<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Data\Telegram\BotMessageButtonData;
use App\Data\Telegram\TelegramIdentityData;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Support\MiniAppLink;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Подключение Telegram к аккаунту. Оба пути подключения — вход во встроенном
 * приложении и переход по ссылке из кабинета — приходят сюда.
 *
 * Подключение однозначно с обеих сторон, поэтому новое снимает прежние обе:
 * и то, что было у этого аккаунта, и то, что было у этого Telegram. Иначе
 * один Telegram обслуживал бы несколько аккаунтов, и адресат сообщения стал бы
 * неоднозначным. Снятие и создание идут одной транзакцией: между ними
 * уникальности базы не должны отвергнуть запись.
 *
 * Право писать человеку даёт не подключение, а его запуск бота, и узнать это
 * можно только попыткой. Поэтому подключение ставит в очередь подтверждающее
 * сообщение: его исход и решает, получатель ли это.
 */
final class LinkTelegramAccount
{
    use AsAction;

    /** Подпись кнопки подтверждающего сообщения. */
    private const string ENTRY_BUTTON_LABEL = 'Открыть кабинет';

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly SendBotMessage $sendBotMessage,
        private readonly MiniAppLink $miniAppLink,
    ) {}

    /**
     * Подключить Telegram к аккаунту и поставить подтверждающее сообщение
     * в очередь.
     */
    public function handle(User $account, TelegramIdentityData $identity, string $confirmationText): TelegramAccount
    {
        $telegramAccount = $this->connection->transaction(
            fn (): TelegramAccount => $this->link(account: $account, identity: $identity),
        );

        $this->sendBotMessage->dispatchJob(
            telegramUserId: $identity->telegramUserId,
            text: $confirmationText,
            button: new BotMessageButtonData(
                label: self::ENTRY_BUTTON_LABEL,
                url: $this->miniAppLink->entryUrl(),
            ),
        );

        return $telegramAccount;
    }

    /**
     * Снять прежние подключения обеих сторон и завести новое.
     */
    private function link(User $account, TelegramIdentityData $identity): TelegramAccount
    {
        TelegramAccount::query()
            ->where(column: 'user_id', operator: '=', value: $account->id)
            ->delete();

        TelegramAccount::query()
            ->where(column: 'telegram_user_id', operator: '=', value: $identity->telegramUserId)
            ->delete();

        $telegramAccount = new TelegramAccount;
        $telegramAccount->user_id = $account->id;
        $telegramAccount->telegram_user_id = $identity->telegramUserId;
        $telegramAccount->first_name = $identity->firstName;
        $telegramAccount->last_name = $identity->lastName;
        $telegramAccount->username = $identity->username;
        $telegramAccount->linked_at = now();
        $telegramAccount->save();

        return $telegramAccount;
    }
}
