<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Image\ImageSizeData;
use Spatie\Image\Enums\Fit;
use Spatie\Image\Image;

/**
 * Уменьшение картинки до предельной стороны прямо в файле. Пропорции
 * и формат исходного файла сохраняются, картинка меньше потолка
 * не увеличивается.
 *
 * Уменьшение идёт в самом запросе загрузки, а не очередью: ответ обязан
 * принести готовую картинку — её тут же кладут на холст.
 */
final class ImageDownscaler
{
    /**
     * Привести обе стороны картинки к потолку и вернуть размер хранимого
     * файла. `null` — формат файла средствами PHP не читается, и трогать
     * такой файл нечем.
     */
    public function downscale(string $path, int $maxSide): ?ImageSizeData
    {
        $size = $this->sizeOfFile($path);

        if (! $size instanceof ImageSizeData) {
            return null;
        }

        if ($size->width <= $maxSide && $size->height <= $maxSide) {
            return $size;
        }

        Image::load($path)
            ->fit(fit: Fit::Max, desiredWidth: $maxSide, desiredHeight: $maxSide)
            ->save();

        return $this->sizeOfFile($path) ?? $size;
    }

    /**
     * Размер картинки из заголовка файла: он читается до распаковки,
     * поэтому тяжёлый файл в память не попадает.
     */
    private function sizeOfFile(string $path): ?ImageSizeData
    {
        $size = @getimagesize($path);

        if (! is_array($size) || (int) $size[0] < 1 || (int) $size[1] < 1) {
            return null;
        }

        return new ImageSizeData(width: (int) $size[0], height: (int) $size[1]);
    }
}
