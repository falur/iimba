<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\ImageEditor\ImageGenerationImageData;
use App\Data\ImageEditor\ImageGenerationViewData;
use App\Models\ImageGeneration;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Генерация изображения в форме, пригодной для редактора: состояние словами,
 * промпт, модель, дата и изображения результата с адресом и сторонами.
 * Проверок прав не делает: чья это генерация, решает точка входа.
 */
final class DescribeImageGeneration
{
    use AsAction;

    public function handle(ImageGeneration $generation): ImageGenerationViewData
    {
        return new ImageGenerationViewData(
            id: $generation->id,
            status: $generation->status,
            statusLabel: $generation->status->label(),
            prompt: $generation->prompt,
            modelName: $generation->imageModel->displayName(),
            createdAt: $generation->created_at,
            failureMessage: $generation->failure_reason?->label(),
            images: $this->images($generation),
        );
    }

    /**
     * Изображения результата с постоянным адресом файла.
     *
     * @return array<int, ImageGenerationImageData>
     */
    private function images(ImageGeneration $generation): array
    {
        $images = [];

        foreach ($generation->resultImages() as $media) {
            $images[] = new ImageGenerationImageData(
                url: $media->getUrl(),
                width: $this->side(media: $media, property: ImageGeneration::WIDTH_PROPERTY),
                height: $this->side(media: $media, property: ImageGeneration::HEIGHT_PROPERTY),
            );
        }

        return $images;
    }

    /**
     * Сторона изображения, записанная завершением генерации. У генераций,
     * завершённых до появления этих свойств, её нет: стороны прочитает
     * браузер из самого файла.
     */
    private function side(Media $media, string $property): ?int
    {
        $value = $media->getCustomProperty($property);

        return is_int($value) && $value > 0 ? $value : null;
    }
}
