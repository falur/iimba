<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImageSizeData;
use App\Models\ImageGeneration;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Стороны готового изображения генерации. Завершение генерации сохраняет их
 * свойствами файла; у генераций, сделанных раньше, берётся объявленный размер —
 * именно он был обещан пользователю при запуске. Нулевые стороны означают,
 * что размер неизвестен и его придётся прочитать из самого файла.
 */
final class ImageResultSize
{
    public static function of(ImageGeneration $generation, Media $media): ImageSizeData
    {
        $width = $media->getCustomProperty(ImageGeneration::WIDTH_PROPERTY);
        $height = $media->getCustomProperty(ImageGeneration::HEIGHT_PROPERTY);

        if (is_int($width) && is_int($height) && $width > 0 && $height > 0) {
            return new ImageSizeData(width: $width, height: $height);
        }

        $declared = ImageSizeCalculator::resolve(
            parameters: self::parametersOf($generation),
            limits: $generation->imageModel->size_limits,
        );

        return $declared instanceof ImageSizeData
            ? $declared
            : new ImageSizeData(width: 0, height: 0);
    }

    /**
     * Выбранные значения параметров генерации.
     *
     * @return array<int, ImageGenerationParameterData>
     */
    private static function parametersOf(ImageGeneration $generation): array
    {
        $parameters = [];

        foreach ($generation->parameters as $parameter) {
            $parameters[] = $parameter;
        }

        return $parameters;
    }
}
