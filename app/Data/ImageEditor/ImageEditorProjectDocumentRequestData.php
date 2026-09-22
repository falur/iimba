<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use App\Models\ImageEditorProject;
use Closure;
use Spatie\LaravelData\Attributes\MergeValidationRules;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Сохраняемый документ сцены. Для приложения он непрозрачен: приходит строкой
 * JSON и в массив и в объект сцены не превращается. Проверяется здесь только
 * то, о чём приложению судить по силам, — что документ есть, что он
 * разбирается и что он не переполняет хранилище. Устройство сцены не
 * проверяется: о нём знает один редактор.
 */
#[MergeValidationRules]
final class ImageEditorProjectDocumentRequestData extends Data
{
    public function __construct(
        #[Required, StringType]
        public string $document,
    ) {}

    /**
     * @return array<string, array<int, Closure>>
     */
    public static function rules(): array
    {
        return [
            'document' => [self::documentSizeRule(), self::documentJsonRule()],
        ];
    }

    /**
     * Правило размера документа: атрибутами оно не выражается — `max` считает
     * строку в знаках, а место в базе занимают байты, и кириллица в надписях
     * сцены разводит эти две меры втрое.
     */
    public static function documentSizeRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value)) {
                return;
            }

            if (strlen($value) > ImageEditorProject::MAX_DOCUMENT_BYTES) {
                $fail(sprintf(
                    'Сцена слишком велика: в проекте помещается не больше %d МБ.',
                    intdiv(num1: ImageEditorProject::MAX_DOCUMENT_BYTES, num2: 1024 * 1024),
                ));
            }
        };
    }

    /**
     * Правило разбираемости документа: колонка хранит его типом `jsonb`,
     * и неразбираемая строка отказывала бы ошибкой базы — ответом 500
     * и записью о сбое системы в журнале, — тогда как это обычная ошибка
     * ввода. Дальше разбираемости приложение не идёт: устройство сцены знает
     * только редактор.
     */
    public static function documentJsonRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value)) {
                return;
            }

            if (! json_validate($value)) {
                $fail('Документ сцены не разобран: ожидается JSON.');
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'document' => 'документ сцены',
        ];
    }
}
