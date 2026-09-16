<?php

declare(strict_types=1);

namespace App\Data\Editor;

use App\Enums\MediaGenerationStatus;
use App\Models\ImageGeneration;
use App\Support\ImageResultSize;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Генерация пользователя в перечне редактора: чем она была, чем закончилась
 * и какие изображения из неё можно взять на холст. Себестоимость провайдера
 * и наценка наружу не уходят.
 */
final class EditorGenerationData extends Data
{
    /**
     * @param  array<int, EditorGenerationImageData>  $images  изображения результата
     */
    public function __construct(
        public int $id,
        public MediaGenerationStatus $status,
        public string $statusLabel,
        public string $prompt,
        public string $modelName,
        public ?CarbonImmutable $createdAt,
        public ?string $failureMessage,
        #[DataCollectionOf(EditorGenerationImageData::class)]
        public array $images,
    ) {}

    /**
     * Сборка ответа из записи генерации: перечень и отдельная генерация
     * описывают её одинаково.
     */
    public static function fromGeneration(ImageGeneration $generation): self
    {
        $images = [];

        foreach ($generation->resultImages() as $media) {
            $size = ImageResultSize::of(generation: $generation, media: $media);

            $images[] = new EditorGenerationImageData(
                url: $media->getUrl(),
                width: $size->width,
                height: $size->height,
            );
        }

        return new self(
            id: $generation->id,
            status: $generation->status,
            statusLabel: $generation->status->label(),
            prompt: $generation->prompt,
            modelName: $generation->imageModel->displayName(),
            createdAt: $generation->created_at,
            failureMessage: $generation->failure_reason?->label(),
            images: $images,
        );
    }
}
