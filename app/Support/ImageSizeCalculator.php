<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImageSizeData;
use App\Data\Image\ImageSizeLimitsData;
use App\Enums\ImageParameter;

/**
 * Вывод размера изображения из выбранных параметров генерации и вписывание его
 * в ограничения модели. `image_size` даёт размер напрямую — пресетом
 * провайдера либо явной парой сторон, — а пара `aspect_ratio` и `resolution`
 * задаёт длинную сторону разрешением, короткую — соотношением. Модель, размер
 * которой из параметров не выводится, в каталог не импортируется.
 *
 * Вписывание идёт по шагам: площадь приводится пропорциональным
 * масштабированием, стороны зажимаются в свои границы, затем округляются вверх
 * до кратной и не опускаются ниже единицы. Провайдер нарушение ограничений
 * ошибкой не считает и подгоняет размер сам, поэтому вписывание — не защита
 * от отказа, а способ объявить пользователю ту же цену, по которой он будет
 * списан.
 */
final class ImageSizeCalculator
{
    /** Допуск округления: дробный множитель не должен портить целое произведение. */
    private const float ROUNDING_TOLERANCE = 0.000001;

    /**
     * Размеры пресетов провайдера.
     *
     * @return array<string, ImageSizeData>
     */
    private static function presets(): array
    {
        return [
            'square_hd' => new ImageSizeData(width: 1024, height: 1024),
            'square' => new ImageSizeData(width: 512, height: 512),
            'portrait_4_3' => new ImageSizeData(width: 768, height: 1024),
            'portrait_16_9' => new ImageSizeData(width: 576, height: 1024),
            'landscape_4_3' => new ImageSizeData(width: 1024, height: 768),
            'landscape_16_9' => new ImageSizeData(width: 1024, height: 576),
        ];
    }

    /**
     * Длинная сторона по значению разрешения.
     *
     * @return array<string, int>
     */
    private static function resolutions(): array
    {
        return [
            '0.5k' => 512,
            '480p' => 854,
            '720p' => 1280,
            '1080p' => 1920,
            '1k' => 1024,
            '2k' => 2048,
            '4k' => 4096,
        ];
    }

    /**
     * Размер одного изображения, вписанный в ограничения модели, или `null`,
     * если из параметров он не следует.
     *
     * @param  array<int, ImageGenerationParameterData>  $parameters
     */
    public static function resolve(array $parameters, ?ImageSizeLimitsData $limits = null): ?ImageSizeData
    {
        $size = self::fromImageSize(self::valueOf(parameters: $parameters, name: ImageParameter::ImageSize));

        if (! $size instanceof ImageSizeData) {
            $size = self::fromAspectRatio(
                aspectRatio: self::valueOf(parameters: $parameters, name: ImageParameter::AspectRatio),
                resolution: self::valueOf(parameters: $parameters, name: ImageParameter::Resolution),
            );
        }

        return $size instanceof ImageSizeData ? self::fit(size: $size, limits: $limits) : null;
    }

    /**
     * Размер, вписанный в ограничения модели. Модель без объявленных
     * ограничений размер не меняет.
     */
    public static function fit(ImageSizeData $size, ?ImageSizeLimitsData $limits): ImageSizeData
    {
        if (! $limits instanceof ImageSizeLimitsData) {
            return $size;
        }

        $fitted = self::scaledToArea(size: $size, limits: $limits);
        $fitted = self::clampedSides(size: $fitted, limits: $limits);
        $fitted = self::roundedToMultiple(size: $fitted, multipleOf: $limits->multipleOf);

        return new ImageSizeData(width: max(1, $fitted->width), height: max(1, $fitted->height));
    }

    /**
     * Пропорциональное масштабирование к допустимой площади: мелкий результат
     * растёт до наименьшей площади, крупный уменьшается до наибольшей.
     * Сторона округляется в сторону нужной границы, чтобы не выйти за неё
     * обратно.
     */
    private static function scaledToArea(ImageSizeData $size, ImageSizeLimitsData $limits): ImageSizeData
    {
        $pixels = $size->pixels();

        if ($pixels < 1) {
            return $size;
        }

        if ($limits->minArea !== null && $pixels < $limits->minArea) {
            return self::scaled(size: $size, factor: sqrt($limits->minArea / $pixels), roundingUp: true);
        }

        if ($limits->maxArea !== null && $pixels > $limits->maxArea) {
            return self::scaled(size: $size, factor: sqrt($limits->maxArea / $pixels), roundingUp: false);
        }

        return $size;
    }

    /**
     * Размер, умноженный на долю. Точное целое произведение не должно
     * пострадать от погрешности дробного множителя, поэтому округление
     * отступает на пренебрежимо малую величину.
     */
    private static function scaled(ImageSizeData $size, float $factor, bool $roundingUp): ImageSizeData
    {
        return new ImageSizeData(
            width: self::scaledSide(side: $size->width, factor: $factor, roundingUp: $roundingUp),
            height: self::scaledSide(side: $size->height, factor: $factor, roundingUp: $roundingUp),
        );
    }

    private static function scaledSide(int $side, float $factor, bool $roundingUp): int
    {
        $scaled = $side * $factor;

        return $roundingUp
            ? (int) ceil($scaled - self::ROUNDING_TOLERANCE)
            : (int) floor($scaled + self::ROUNDING_TOLERANCE);
    }

    /**
     * Каждая сторона в своих границах.
     */
    private static function clampedSides(ImageSizeData $size, ImageSizeLimitsData $limits): ImageSizeData
    {
        return new ImageSizeData(
            width: self::clamped(side: $size->width, minimum: $limits->minWidth, maximum: $limits->maxWidth),
            height: self::clamped(side: $size->height, minimum: $limits->minHeight, maximum: $limits->maxHeight),
        );
    }

    private static function clamped(int $side, ?int $minimum, ?int $maximum): int
    {
        if ($minimum !== null && $side < $minimum) {
            $side = $minimum;
        }

        if ($maximum !== null && $side > $maximum) {
            $side = $maximum;
        }

        return $side;
    }

    /**
     * Каждая сторона, округлённая вверх до кратной.
     */
    private static function roundedToMultiple(ImageSizeData $size, ?int $multipleOf): ImageSizeData
    {
        if ($multipleOf === null || $multipleOf < 2) {
            return $size;
        }

        return new ImageSizeData(
            width: self::roundedUp(side: $size->width, multipleOf: $multipleOf),
            height: self::roundedUp(side: $size->height, multipleOf: $multipleOf),
        );
    }

    private static function roundedUp(int $side, int $multipleOf): int
    {
        return intdiv(num1: $side + $multipleOf - 1, num2: $multipleOf) * $multipleOf;
    }

    /**
     * Размер из значения `image_size`: пресета провайдера либо явной пары сторон.
     */
    private static function fromImageSize(?string $value): ?ImageSizeData
    {
        if ($value === null) {
            return null;
        }

        $preset = self::presets()[mb_strtolower($value)] ?? null;

        if ($preset instanceof ImageSizeData) {
            return $preset;
        }

        if (preg_match(pattern: '/^(\d+)\s*[x×]\s*(\d+)$/i', subject: $value, matches: $sides) === 1) {
            return new ImageSizeData(width: (int) $sides[1], height: (int) $sides[2]);
        }

        return null;
    }

    /**
     * Размер из соотношения сторон и разрешения: разрешение задаёт длинную
     * сторону, соотношение — короткую.
     */
    private static function fromAspectRatio(?string $aspectRatio, ?string $resolution): ?ImageSizeData
    {
        if ($aspectRatio === null || $resolution === null) {
            return null;
        }

        $longestSide = self::resolutions()[mb_strtolower($resolution)] ?? null;

        if ($longestSide === null || preg_match(pattern: '/^(\d+)\s*:\s*(\d+)$/', subject: $aspectRatio, matches: $sides) !== 1) {
            return null;
        }

        $width = (int) $sides[1];
        $height = (int) $sides[2];

        if ($width < 1 || $height < 1) {
            return null;
        }

        return $width >= $height
            ? new ImageSizeData(width: $longestSide, height: (int) round($longestSide * $height / $width))
            : new ImageSizeData(width: (int) round($longestSide * $width / $height), height: $longestSide);
    }

    /**
     * Выбранное значение параметра.
     *
     * @param  array<int, ImageGenerationParameterData>  $parameters
     */
    private static function valueOf(array $parameters, ImageParameter $name): ?string
    {
        foreach ($parameters as $parameter) {
            if ($parameter->name === $name) {
                return $parameter->value;
            }
        }

        return null;
    }
}
