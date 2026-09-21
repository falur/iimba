<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Data\Telegram\BotUpdateData;
use App\Data\Telegram\BotUpdatesData;
use App\Data\Telegram\ReceivedBotUpdateData;
use App\Data\Telegram\TelegramIdentityData;
use App\Integrations\Contracts\MessengerProvider;
use App\Models\TelegramUpdate;
use Illuminate\Config\Repository as Config;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Опрос обновлений бота. Приложение само спрашивает Telegram, есть ли новое,
 * и делает это через тот же прокси, что и остальные обращения к Bot API.
 *
 * Вебхук здесь не годится принципиально: обновление он доставляет входящим
 * соединением от Telegram к серверу приложения, а сервер стоит в РФ, куда
 * такие соединения не доходят. Опрос оставляет одно лишь исходящее
 * направление, которое через прокси работает.
 *
 * Служба держит команду запущенной постоянно: ожидание внутри обращения
 * возвращает порцию сразу, как только она появилась, поэтому ответ бота
 * не ждёт следующего круга опроса.
 */
final class PollBotUpdates
{
    use AsAction;

    public function __construct(
        private readonly MessengerProvider $messengerProvider,
        private readonly HandleBotUpdate $handleBotUpdate,
        private readonly ConnectionInterface $connection,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Один круг опроса: забрать порцию, записать каждое пришедшее обновление
     * строкой и разобрать всё, что ещё не разобрано.
     *
     * Запись предшествует разбору, поэтому упавший круг обновление не теряет:
     * строка остаётся без отметки разбора, и её доводит до конца следующий
     * круг — Telegram об этом не спрашивают.
     */
    public function handle(): bool
    {
        $updates = $this->messengerProvider->fetchUpdates(
            offset: $this->offset(),
            waitSeconds: $this->config->integer('telegram.poll_wait_seconds'),
        );

        if (! $updates instanceof BotUpdatesData) {
            return false;
        }

        foreach ($updates->updates as $received) {
            $this->record($received);
        }

        $this->processPending();

        return true;
    }

    /**
     * Номер, с которого спрашивается следующая порция. Он же служит
     * подтверждением: получив его, Telegram удаляет у себя всё до этого
     * номера, а без подтверждения отдаёт ту же пачку на каждый запрос.
     *
     * Пустая таблица означает первый запуск: Telegram отдаст всё, что у него
     * накопилось. Число принимается и строкой: большие целые PostgreSQL
     * возвращает в их строковом виде.
     */
    private function offset(): ?int
    {
        $lastUpdateId = TelegramUpdate::query()->max('update_id');

        return is_numeric($lastUpdateId) ? (int) $lastUpdateId + 1 : null;
    }

    /**
     * Записать пришедшее обновление. Защита от повтора — уникальность номера,
     * а не проверка в коде: одно и то же обновление приходит с тем же номером
     * сколько угодно раз, и второй строки по нему не появится.
     *
     * Запись идёт вложенной транзакцией: на PostgreSQL отвергнутая вставка
     * обрывает начатую транзакцию целиком, а точка сохранения оставляет
     * её живой.
     */
    private function record(ReceivedBotUpdateData $received): void
    {
        try {
            $this->connection->transaction(function () use ($received): void {
                $update = new TelegramUpdate;
                $update->update_id = $received->updateId;
                $update->kind = $received->update?->kind;
                $update->telegram_user_id = $received->update?->identity->telegramUserId;
                $update->start_token = $received->update?->startToken;
                $update->first_name = $received->update?->identity->firstName;
                $update->last_name = $received->update?->identity->lastName;
                $update->username = $received->update?->identity->username;
                $update->payload = $received->payload;
                $update->received_at = now();
                $update->save();
            });
        } catch (UniqueConstraintViolationException) {
            // Это обновление записано прошлым кругом: второй строки по нему
            // не будет, а значит, не будет и второго ответа человеку.
        }
    }

    /**
     * Разобрать всё, что ещё не разобрано, по возрастанию номера. Сюда же
     * попадают строки, оставшиеся от прошлых кругов: остановка службы посреди
     * пачки работу не теряет.
     */
    private function processPending(): void
    {
        $pending = TelegramUpdate::query()
            ->whereNull('processed_at')
            ->orderBy('update_id')
            ->get();

        foreach ($pending as $update) {
            $this->process($update);
        }
    }

    /**
     * Разбор одной строки. Обновление вида, который приложению не нужен,
     * действия не требует: оно двигает подтверждение и сразу помечается
     * разобранным. Отметка ставится после разбора — иначе упавший разбор
     * унёс бы обновление с собой.
     */
    private function process(TelegramUpdate $update): void
    {
        $kind = $update->kind;
        $telegramUserId = $update->telegram_user_id;

        if ($kind !== null && $telegramUserId !== null) {
            $this->handleBotUpdate->handle(new BotUpdateData(
                kind: $kind,
                identity: new TelegramIdentityData(
                    telegramUserId: $telegramUserId,
                    firstName: $update->first_name,
                    lastName: $update->last_name,
                    username: $update->username,
                ),
                startToken: $update->start_token,
            ));
        }

        $update->processed_at = now();
        $update->save();
    }

    public function getCommandSignature(): string
    {
        return 'telegram:poll {--once : Сделать один круг опроса и выйти}';
    }

    public function getCommandDescription(): string
    {
        return 'Забирать у Telegram обновления бота опросом';
    }

    /**
     * Обновления опросом Telegram не отдаёт, пока за ботом числится адрес
     * вебхука, поэтому команда снимает его при запуске. Снятие безобидно
     * и когда адреса нет: повторный запуск службы ничего не ломает.
     */
    public function asCommand(Command $command): int
    {
        $this->messengerProvider->removeWebhook();

        $isOnce = (bool) $command->option('once');

        while (true) {
            $isFetched = $this->handle();

            if ($isOnce) {
                return $isFetched ? Command::SUCCESS : Command::FAILURE;
            }

            if (! $isFetched) {
                $this->backOff();
            }
        }
    }

    /**
     * Пауза после неудачного круга. Без неё недоступный Telegram или неверный
     * токен превратили бы опрос в непрерывный поток отказов.
     */
    private function backOff(): void
    {
        $seconds = $this->config->integer('telegram.poll_retry_seconds');

        $this->logger->warning(message: 'Порция обновлений бота не получена: следующая попытка позже.', context: [
            'retry_in_seconds' => $seconds,
        ]);

        sleep($seconds);
    }
}
