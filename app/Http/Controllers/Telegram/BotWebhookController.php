<?php

declare(strict_types=1);

namespace App\Http\Controllers\Telegram;

use App\Actions\Telegram\HandleBotUpdate;
use App\Data\Telegram\BotUpdateData;
use App\Data\Telegram\TelegramIdentityData;
use App\Enums\BotUpdateKind;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Обновления телеграм-бота. Не Livewire-страница, поэтому обычный контроллер:
 * обращается сюда не браузер, а сам Telegram, и подлинность обращения
 * подтверждает секретный заголовок — его проверяет middleware маршрута.
 *
 * Принятое обновление всегда получает ответ без содержимого: повторять его
 * Telegram не должен, потому что подключение к этой минуте уже сделано,
 * а ответное сообщение отправляет очередь. Неинтересное обновление получает
 * тот же ответ: повтор ничего не изменит.
 */
final class BotWebhookController extends Controller
{
    /** Команда запуска бота: с токеном подключения или без него. */
    private const string START_COMMAND = '/start';

    /** Положения бота в личном чате, при которых писать человеку нельзя. */
    private const array BLOCKED_STATUSES = ['kicked', 'left'];

    /** Вид чата, о положении бота в котором приложение делает выводы. */
    private const string PRIVATE_CHAT = 'private';

    public function __invoke(Request $request, HandleBotUpdate $handleBotUpdate): Response
    {
        $update = $this->updateOf($request);

        if ($update instanceof BotUpdateData) {
            $handleBotUpdate->handle($update);
        }

        return response()->noContent();
    }

    /**
     * Разбор обновления. Приложению нужны только запуск и смена положения бота
     * в личном чате — остальные виды вебхуком не запрашиваются вовсе,
     * и пришедшее сверх того разбору не подлежит.
     */
    private function updateOf(Request $request): ?BotUpdateData
    {
        $text = $request->string('message.text')->trim()->toString();

        if (str_starts_with(haystack: $text, needle: self::START_COMMAND)) {
            return $this->startUpdate(request: $request, text: $text);
        }

        $status = $request->string('my_chat_member.new_chat_member.status')->toString();

        if ($status === '') {
            return null;
        }

        return $this->membershipUpdate(request: $request, status: $status);
    }

    /**
     * Запуск бота. Стартовый параметр приходит вторым словом команды: Telegram
     * подставляет его сам из ссылки, по которой человек пришёл.
     */
    private function startUpdate(Request $request, string $text): ?BotUpdateData
    {
        $identity = $this->identityOf(request: $request, prefix: 'message.from');

        if (! $identity instanceof TelegramIdentityData) {
            return null;
        }

        $token = trim(mb_substr(string: $text, start: mb_strlen(self::START_COMMAND)));

        return new BotUpdateData(
            kind: BotUpdateKind::Start,
            identity: $identity,
            startToken: $token === '' ? null : $token,
        );
    }

    /**
     * Смена положения бота в личном чате: человек заблокировал его или вернул.
     *
     * Это же обновление приходит, когда бота добавили в группу или убрали
     * оттуда, и статусы там те же самые. О личном чате групповое обновление
     * не говорит ничего, поэтому разбору подлежит только личное: иначе бот,
     * убранный из группы, погасил бы сообщения тому, кто в личном чате
     * его не трогал.
     */
    private function membershipUpdate(Request $request, string $status): ?BotUpdateData
    {
        if ($request->string('my_chat_member.chat.type')->toString() !== self::PRIVATE_CHAT) {
            return null;
        }

        $identity = $this->identityOf(request: $request, prefix: 'my_chat_member.from');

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
     * Кто прислал обновление. Обновление без идентификатора человека ничего
     * не значит: адресовать по нему нечего.
     */
    private function identityOf(Request $request, string $prefix): ?TelegramIdentityData
    {
        $telegramUserId = $request->integer($prefix.'.id');

        if ($telegramUserId === 0) {
            return null;
        }

        return new TelegramIdentityData(
            telegramUserId: $telegramUserId,
            firstName: $this->textOf(request: $request, key: $prefix.'.first_name'),
            lastName: $this->textOf(request: $request, key: $prefix.'.last_name'),
            username: $this->textOf(request: $request, key: $prefix.'.username'),
        );
    }

    /**
     * Строковое поле обновления: пустая строка значением не считается.
     */
    private function textOf(Request $request, string $key): ?string
    {
        $value = $request->string($key)->trim()->toString();

        return $value === '' ? null : $value;
    }
}
