<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Data\Telegram\BotMessageButtonData;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
use App\Models\AudioGeneration;
use App\Models\ImageGeneration;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Support\MiniAppLink;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Сообщение о завершении генерации: человек узнаёт о готовом результате, пока
 * не смотрит на страницу. Ставится в очередь после фиксации транзакции
 * завершения и отказа.
 *
 * Наружу уходят только вид генерации, её исход, причина отказа понятной
 * формулировкой и адрес страницы этой генерации — кнопкой. Ни промпта,
 * ни ответа модели, ни адреса почты, ни сведений о балансе в сообщении нет:
 * его читает не только владелец аккаунта — уведомление показывает текст
 * на заблокированном экране.
 *
 * Судьбу генерации сообщение не меняет никогда: недоставленное сообщение
 * не трогает ни статус, ни списание, ни возврат удержания.
 */
final class NotifyGenerationFinished
{
    use AsAction;

    /** Подпись кнопки: она открывает эту генерацию во встроенном приложении. */
    private const string BUTTON_LABEL = 'Открыть';

    public function __construct(
        private readonly SendBotMessage $sendBotMessage,
        private readonly MiniAppLink $miniAppLink,
        private readonly UrlGenerator $urlGenerator,
    ) {}

    public function handle(MediaGenerationKind $kind, int $generationId): void
    {
        $generation = $this->generationOf(kind: $kind, generationId: $generationId);

        if (! $generation instanceof AudioGeneration
            && ! $generation instanceof ImageGeneration
            && ! $generation instanceof VideoGeneration) {
            return;
        }

        $text = $this->textOf(kind: $kind, status: $generation->status, reason: $generation->failure_reason);

        if ($text === null) {
            return;
        }

        $telegramAccount = $this->recipientOf($generation->user);

        if (! $telegramAccount instanceof TelegramAccount) {
            return;
        }

        $this->sendBotMessage->dispatchJob(
            telegramUserId: $telegramAccount->telegram_user_id,
            text: $text,
            button: new BotMessageButtonData(
                label: self::BUTTON_LABEL,
                url: $this->miniAppLink->entryUrl($this->generationPath(kind: $kind, generationId: $generationId)),
            ),
        );
    }

    /**
     * Запись генерации своего вида.
     */
    private function generationOf(MediaGenerationKind $kind, int $generationId): ?Model
    {
        return match ($kind) {
            MediaGenerationKind::Image => ImageGeneration::query()->whereKey($generationId)->first(),
            MediaGenerationKind::Video => VideoGeneration::query()->whereKey($generationId)->first(),
            MediaGenerationKind::Audio => AudioGeneration::query()->whereKey($generationId)->first(),
        };
    }

    /**
     * Получатель сообщения: подключение владельца, если оно есть и не молчит.
     */
    private function recipientOf(User $owner): ?TelegramAccount
    {
        return $owner->isTelegramMessageRecipient() ? $owner->telegramAccount : null;
    }

    /**
     * Текст сообщения по виду генерации и её исходу. Отменённая пользователем
     * генерация сообщения не порождает: отменил он её сам, — как и всякая
     * незавершённая.
     */
    private function textOf(
        MediaGenerationKind $kind,
        MediaGenerationStatus $status,
        ?MediaGenerationFailureReason $reason,
    ): ?string {
        $subject = match ($kind) {
            MediaGenerationKind::Image => 'Изображение',
            MediaGenerationKind::Video => 'Видео',
            MediaGenerationKind::Audio => 'Аудио',
        };

        return match ($status) {
            MediaGenerationStatus::Succeeded => $subject.' готово.',
            MediaGenerationStatus::Failed => sprintf(
                '%s не получилось: %s.',
                $subject,
                mb_strtolower($reason?->label() ?? 'генерация не удалась'),
            ),
            default => null,
        };
    }

    /**
     * Путь страницы этой генерации: кнопка открывает её во встроенном
     * приложении, а не на сайте.
     */
    private function generationPath(MediaGenerationKind $kind, int $generationId): string
    {
        return $this->urlGenerator->route(
            name: match ($kind) {
                MediaGenerationKind::Image => 'images.show',
                MediaGenerationKind::Video => 'videos.show',
                MediaGenerationKind::Audio => 'audio.show',
            },
            parameters: ['generation' => $generationId],
            absolute: false,
        );
    }
}
