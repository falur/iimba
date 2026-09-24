<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Дорожка разделённой записи. Провайдер называет дорожки своими именами
 * прямо в ответе, а пользователю они показываются по-русски: имя дорожки —
 * единственное, чем один файл результата отличается от другого.
 *
 * Перечень закрыт именами, которые приложение знает; незнакомое имя
 * показывается как есть — новая дорожка провайдера не должна ломать показ
 * готовой генерации.
 */
enum AudioTrack: string
{
    case Vocals = 'vocals';

    case Drums = 'drums';

    case Bass = 'bass';

    case Guitar = 'guitar';

    case Piano = 'piano';

    case Other = 'other';

    /**
     * Название дорожки для пользователя.
     */
    public function label(): string
    {
        return match ($this) {
            self::Vocals => 'Вокал',
            self::Drums => 'Ударные',
            self::Bass => 'Бас',
            self::Guitar => 'Гитара',
            self::Piano => 'Фортепиано',
            self::Other => 'Остальное',
        };
    }

    /**
     * Название дорожки по имени, пришедшему от провайдера.
     */
    public static function titleOf(string $name): string
    {
        return self::tryFrom($name)?->label() ?? $name;
    }

    /**
     * Имя файла дорожки в медиатеке. Ключ ответа провайдера сюда не переносится:
     * он приходит с той же стороны, которой приложение не доверяет в вопросе
     * формата, и ключ, уже несущий расширение, дал бы `vocals.wav.mp3`.
     * Незнакомая дорожка называется своим местом в ответе.
     */
    public static function fileNameOf(string $name, int $position): string
    {
        $track = self::tryFrom($name);

        return $track instanceof self ? $track->value : 'track-'.$position;
    }
}
