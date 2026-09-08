<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Площадь кадра по выбранным разрешению и соотношению сторон. Она нужна там,
 * где провайдер тарифицирует токены: их число он выводит из ширины и высоты
 * результата, а сам размер отдаёт только названием разрешения.
 *
 * Разрешение задаёт короткую сторону — `720p` это 720 строк, — а соотношение
 * сторон достраивает длинную. Какая из сторон окажется шириной, для площади
 * безразлично.
 */
final class VideoFrameSize
{
    /** Строк в разрешении, названном числом линий без единиц. */
    private const int LINES_IN_4K = 2160;

    /**
     * Площадь кадра в пикселях или `null`, если её из значений не вывести.
     * Соотношение сторон разбирается здесь же: пара чисел вернулась бы
     * кортежем, а кортежи между слоями запрещены, заводить же ради двух
     * промежуточных чисел отдельный класс незачем.
     */
    public static function pixelsFor(?string $resolution, ?string $aspectRatio): ?int
    {
        $shortSide = self::shortSideOf($resolution);

        if ($shortSide === null || $aspectRatio === null) {
            return null;
        }

        if (preg_match(pattern: '/^\s*(\d+)\s*:\s*(\d+)\s*$/', subject: $aspectRatio, matches: $matches) !== 1) {
            return null;
        }

        $wider = max((int) $matches[1], (int) $matches[2]);
        $narrower = min((int) $matches[1], (int) $matches[2]);

        if ($narrower < 1) {
            return null;
        }

        return intdiv(num1: $shortSide * $shortSide * $wider + $narrower - 1, num2: $narrower);
    }

    /**
     * Короткая сторона кадра из названия разрешения: `720p`, `768P` или `4k`.
     */
    private static function shortSideOf(?string $resolution): ?int
    {
        if ($resolution === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($resolution));

        if ($normalized === '4k') {
            return self::LINES_IN_4K;
        }

        if (preg_match(pattern: '/^(\d+)p$/', subject: $normalized, matches: $matches) !== 1) {
            return null;
        }

        $lines = (int) $matches[1];

        return $lines > 0 ? $lines : null;
    }
}
