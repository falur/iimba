<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Actions\Article\ArticleImageRejectedException;
use App\Actions\Article\ArticleNotFoundException;
use App\Actions\Article\ArticleWithoutPreviewImageException;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Spatie\LaravelData\Data;

/**
 * Общая часть инструментов записок. Ошибку ввода инструмент возвращает
 * вызывающему понятным текстом и в журнал не пишет: недопустимый тип файла,
 * занятый адрес и ненайденная записка — не сбой системы.
 */
abstract class ArticleTool extends Tool
{
    /**
     * Выполнить работу инструмента, превратив отказ домена в ответ с ошибкой.
     *
     * @param  callable(): Response  $operation
     */
    protected function answering(callable $operation): Response
    {
        try {
            return $operation();
        } catch (
            ArticleNotFoundException|
            ArticleImageRejectedException|
            ArticleWithoutPreviewImageException $rejection
        ) {
            return Response::error($rejection->getMessage());
        }
    }

    /**
     * Ответ инструмента — Data-объект в JSON: форму ответа задаёт он,
     * а не разметка самого инструмента.
     */
    protected static function answerWith(Data $data): Response
    {
        return Response::text((string) json_encode(
            value: $data->toArray(),
            flags: JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));
    }
}
