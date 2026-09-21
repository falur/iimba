<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Data\Telegram\BotUpdatesData;
use App\Integrations\Contracts\MessengerProvider;
use Illuminate\Config\Repository as Config;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Repository as Cache;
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

    /** Где хранится номер, с которого спрашивается следующая порция. */
    private const string OFFSET_KEY = 'telegram:bot:updates-offset';

    /**
     * Отметка продолжения переживает перезапуск службы, но не живёт вечно:
     * заброшенный бот не должен получить порцию месячной давности.
     */
    private const int OFFSET_LIFETIME_DAYS = 7;

    public function __construct(
        private readonly MessengerProvider $messengerProvider,
        private readonly HandleBotUpdate $handleBotUpdate,
        private readonly Cache $cache,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Один круг опроса: забрать порцию, разобрать каждое обновление и сдвинуть
     * отметку продолжения. Отметка двигается только после разбора: упавший
     * круг обязан повторить обновление, а не потерять его.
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

        foreach ($updates->updates as $update) {
            $this->handleBotUpdate->handle($update);
        }

        if ($updates->nextOffset !== null) {
            $this->cache->put(
                key: self::OFFSET_KEY,
                value: $updates->nextOffset,
                ttl: now()->addDays(self::OFFSET_LIFETIME_DAYS),
            );
        }

        return true;
    }

    /**
     * Номер, с которого спрашивается следующая порция. Пустая отметка означает
     * первый запуск: Telegram отдаст всё, что у него накопилось.
     *
     * Число принимается и строкой: хранилище Redis возвращает числовые значения
     * в их строковом виде, и строгая проверка на целое отбросила бы отметку —
     * Telegram отдавал бы одну и ту же порцию снова и снова.
     */
    private function offset(): ?int
    {
        $offset = $this->cache->get(self::OFFSET_KEY);

        return is_numeric($offset) ? (int) $offset : null;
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
