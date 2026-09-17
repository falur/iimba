<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\DescribeImageGeneration;
use App\Data\ImageEditor\ImageGenerationViewData;
use App\Http\Controllers\Controller;
use App\Models\ImageGeneration;
use Illuminate\Contracts\Auth\Guard;

/**
 * Состояние генерации: её редактор опрашивает после запуска, пока генерация
 * не завершилась. Чужая и несуществующая генерация неотличимы — обе дают 404.
 */
final class ImageGenerationStatusController extends Controller
{
    public function __invoke(
        ImageGeneration $generation,
        Guard $guard,
        DescribeImageGeneration $describeImageGeneration,
    ): ImageGenerationViewData {
        if (! $generation->belongsToUser($this->account($guard))) {
            abort(404);
        }

        return $describeImageGeneration->handle($generation);
    }
}
