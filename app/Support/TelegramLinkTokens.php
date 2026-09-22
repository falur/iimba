<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\TelegramLinkToken;
use Illuminate\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Одноразовые коды подключения к боту. Хранятся в базе: кэш по своей природе
 * может исчезнуть в любой момент, и пропавшая запись молча сломала бы ссылку,
 * которую человек получил и отложил, — а живёт она месяц.
 *
 * Набор операций тот же, что и прежде: выдать, обменять, погасить. Срок
 * годности переехал из времени жизни записи кэша в колонку и проверяется
 * при обмене.
 */
final class TelegramLinkTokens
{
    /** Длина токена: заметно меньше предела Telegram и не подбирается перебором. */
    private const int TOKEN_LENGTH = 32;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly Config $config,
    ) {}

    /**
     * Выдать аккаунту новый токен, погасив прежний. Гашение и выдача идут
     * одной транзакцией: у аккаунта не больше одного живого кода, и между
     * ними уникальность базы не должна отвергнуть запись.
     */
    public function issue(int $userId): string
    {
        $token = Str::random(self::TOKEN_LENGTH);

        $this->connection->transaction(function () use ($userId, $token): void {
            $this->revoke($userId);

            $linkToken = new TelegramLinkToken;
            $linkToken->user_id = $userId;
            $linkToken->token = $token;
            $linkToken->expires_at = now()->addMinutes($this->lifetimeMinutes());
            $linkToken->save();
        });

        return $token;
    }

    /**
     * Обменять токен на аккаунт и погасить его. Просроченный и неизвестный
     * токен ничего не открывают: разницы между ними для вызывающего нет.
     * Просроченный при этом удаляется — второй раз спрашивать о нём незачем.
     */
    public function redeem(string $token): ?int
    {
        $linkToken = TelegramLinkToken::query()
            ->where(column: 'token', operator: '=', value: $token)
            ->first();

        if (! $linkToken instanceof TelegramLinkToken) {
            return null;
        }

        $userId = $linkToken->isExpired() ? null : $linkToken->user_id;

        $linkToken->delete();

        return $userId;
    }

    /**
     * Погасить действующий токен аккаунта, если он есть.
     */
    public function revoke(int $userId): void
    {
        TelegramLinkToken::query()
            ->where(column: 'user_id', operator: '=', value: $userId)
            ->delete();
    }

    private function lifetimeMinutes(): int
    {
        return $this->config->integer('telegram.link_token_lifetime_minutes');
    }
}
