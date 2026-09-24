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
 *
 * Имя поля основного текста тоже приходит извне: у аудио-моделей оно
 * называется несколькими разными именами, и выбирать его по виду носителя
 * значило бы завести в интеграции знание о домене.
 *
 * Запрос бывает двухступенчатым: тогда исходный файл уходит подготовительной
 * ступени, а её результат подставляется в основной запрос объявленным полем.
 *
 * Исходный файл уходит содержимым внутри запроса, а у моделей, которые такой
 * ссылки не принимают, — загрузкой в хранилище провайдера. Какой из двух
 * способов нужен, знает домен: это свойство конкретной модели, а не вида
 * носителя.
 */
final class MediaGenerationRequestData extends Data
{
    /** Имя поля основного текста у большинства моделей. */
    public const string DEFAULT_PROMPT_FIELD = 'prompt';

    /**
     * @param  string  $prompt  основной текст; пустая строка означает, что модель текста
     *                          не принимает вовсе — тогда поле текста в запрос не попадает
     * @param  array<int, MediaParameterData>  $parameters  выбранные значения параметров
     * @param  string  $promptField  имя поля, которым провайдер принимает основной текст
     * @param  MediaPreparationStepData|null  $preparation  первая ступень запроса, если обращений два
     * @param  bool  $uploadsSourceFile  уходит ли исходный файл загрузкой в хранилище
     *                                   провайдера, а не содержимым внутри запроса
     */
    public function __construct(
        public string $modelCode,
        public string $prompt,
        #[DataCollectionOf(MediaParameterData::class)]
        public array $parameters,
        public ?MediaSourceFileData $sourceFile = null,
        public ?MediaSourceFileField $sourceFileField = null,
        public string $promptField = self::DEFAULT_PROMPT_FIELD,
        public ?MediaPreparationStepData $preparation = null,
        public bool $uploadsSourceFile = false,
    ) {}
}
