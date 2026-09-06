<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImageSizeData;
use App\Enums\ImageParameter;

/**
 * Вывод размера изображения из выбранных параметров генерации. Размер нужен
 * моделям с тарификацией за мегапиксель: `image_size` даёт его напрямую —
 * пресетом провайдера либо явной парой сторон, — а пара `aspect_ratio`
 * и `resolution` задаёт длинную сторону разрешением, короткую — соотношением.
 * Модель, размер которой из параметров не выводится, в каталог не импортируется.
 */
final class ImageSizeCalculator
{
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
     * Размер одного изображения или `null`, если из параметров он не следует.
     *
     * @param  array<int, ImageGenerationParameterData>  $parameters
     */
    public static function resolve(array $parameters): ?ImageSizeData
    {
        $size = self::fromImageSize(self::valueOf(parameters: $parameters, name: ImageParameter::ImageSize));

        if ($size instanceof ImageSizeData) {
            return $size;
        }

        return self::fromAspectRatio(
            aspectRatio: self::valueOf(parameters: $parameters, name: ImageParameter::AspectRatio),
            resolution: self::valueOf(parameters: $parameters, name: ImageParameter::Resolution),
        );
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
