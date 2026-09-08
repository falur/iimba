<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\MediaSourceFileField;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Запрос генерации к провайдеру. Содержит только то, что уходит наружу:
 * код модели, промпт, значения параметров и содержимое исходного файла.
 * Идентификаторов пользователя, генерации и чата, адреса почты, сведений
 * о балансе и имён файлов в запросе нет.
 *
 * Вид носителя запрос не называет: число изображений, размер и длительность —
 * такие же параметры провайдера, как остальные, и различает их только имя
 * поля, под которым домен их передал.
 */
final class MediaGenerationRequestData extends Data
{
    /**
     * @param  array<int, MediaParameterData>  $parameters  выбранные значения параметров
     */
    public function __construct(
        public string $modelCode,
        public string $prompt,
        #[DataCollectionOf(MediaParameterData::class)]
        public array $parameters,
        public ?MediaSourceFileData $sourceFile = null,
        public ?MediaSourceFileField $sourceFileField = null,
    ) {}
}
