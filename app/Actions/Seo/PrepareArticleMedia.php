<?php

declare(strict_types=1);

namespace App\Actions\Seo;

use App\Models\Article;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\MediaLibrary\Conversions\FileManipulator;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

final class PrepareArticleMedia
{
    use AsAction;

    public function __construct(private readonly FileManipulator $fileManipulator) {}

    /** @return array<int, int> IDs of media that could not be prepared. */
    public function handle(): array
    {
        $failed = [];

        Media::query()
            ->where(column: 'model_type', operator: '=', value: Article::class)
            ->whereIn(column: 'collection_name', values: [Article::PREVIEW_COLLECTION, Article::BODY_COLLECTION])
            ->chunkById(count: 100, callback: function ($mediaItems) use (&$failed): void {
                foreach ($mediaItems as $media) {
                    try {
                        $this->prepareOne($media);
                    } catch (Throwable) {
                        $mediaId = $media->getKey();
                        $failed[] = is_int($mediaId) ? $mediaId : 0;
                    }
                }
            });

        return $failed;
    }

    public function prepareOne(Media $media): void
    {
        try {
            if ($media->mime_type === 'image/svg+xml' || ! str_starts_with(haystack: $media->mime_type, needle: 'image/')) {
                return;
            }

            if ($media->getCustomProperty('width') === null || $media->getCustomProperty('height') === null) {
                $contents = Storage::disk($media->disk)->get($media->getPathRelativeToRoot());
                $dimensions = $contents === null ? false : getimagesizefromstring($contents);

                if ($dimensions === false) {
                    throw new \RuntimeException('Невозможно определить размер изображения.');
                }

                $media->setCustomProperty(name: 'width', value: $dimensions[0]);
                $media->setCustomProperty(name: 'height', value: $dimensions[1]);
                $media->save();
            }

            if ($media->collection_name === Article::PREVIEW_COLLECTION
                && ! $media->hasGeneratedConversion(Article::SEO_CONVERSION)) {
                $this->fileManipulator->createDerivedFiles(media: $media, onlyConversionNames: [Article::SEO_CONVERSION], onlyMissing: true, withResponsiveImages: false, queueAll: false);
            }

            if ($media->collection_name === Article::BODY_COLLECTION
                && ! $media->hasGeneratedConversion(Article::ARTICLE_MOBILE_CONVERSION)) {
                $this->fileManipulator->createDerivedFiles(media: $media, onlyConversionNames: [Article::ARTICLE_MOBILE_CONVERSION], onlyMissing: true, withResponsiveImages: false, queueAll: false);
            }
        } catch (Throwable $exception) {
            Log::warning(sprintf(
                'Не удалось подготовить изображение записки: article_id=%d media_id=%d reason=%s',
                is_int($media->model_id) ? $media->model_id : 0,
                is_int($media->getKey()) ? $media->getKey() : 0,
                get_class($exception),
            ));

            throw $exception;
        }
    }

    public function getCommandSignature(): string
    {
        return 'seo:prepare-media';
    }

    public function getCommandDescription(): string
    {
        return 'Подготовить размеры и SEO-копии изображений записок';
    }

    public function asCommand(Command $command): int
    {
        $failed = $this->handle();

        if ($failed !== []) {
            $command->error('Не подготовлены media ID: '.implode(separator: ', ', array: $failed));

            return Command::FAILURE;
        }

        $command->info('Изображения записок подготовлены.');

        return Command::SUCCESS;
    }
}
