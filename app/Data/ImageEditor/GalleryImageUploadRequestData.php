<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Closure;
use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\MergeValidationRules;
use Spatie\LaravelData\Attributes\Validation\File;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Mimes;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;

/**
 * Загружаемая в галерею картинка. Правила галереи собственные и с правилами
 * исходного изображения раздела изображений не связаны: на холст кладут
 * съёмочные кадры, которые в генерацию не уходят.
 *
 * Потолок точек стоит рядом с потолком размера файла потому, что GD
 * распаковывает картинку в память целиком: без него тяжёлый файл упёрся бы
 * в предел памяти PHP уже на рабочем сервере. Число точек читается
 * из заголовка файла, до распаковки.
 */
#[MergeValidationRules]
final class GalleryImageUploadRequestData extends Data
{
    /** Наибольший размер загружаемого файла, килобайт. */
    public const int MAX_FILE_KILOBYTES = 102400;

    /** Наибольшее число точек в загружаемой картинке — примерно 10000 × 8000. */
    public const int MAX_PIXELS = 80_000_000;

    public function __construct(
        #[Required, File, Mimes('jpeg', 'png', 'webp'), Max(self::MAX_FILE_KILOBYTES)]
        public UploadedFile $file,
    ) {}

    /**
     * Правило потолка точек: атрибутами оно не выражается — Laravel проверяет
     * стороны по отдельности, а в память картинку кладёт их произведение.
     *
     * @return array<string, array<int, Closure>>
     */
    public static function rules(): array
    {
        return [
            'file' => [
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }

                    $path = $value->getRealPath();

                    if ($path === false) {
                        return;
                    }

                    $size = @getimagesize($path);

                    // Нечитаемый заголовок — забота правила типа файла:
                    // оно уже отвечает за то, что пришла картинка.
                    if (! is_array($size)) {
                        return;
                    }

                    if ((int) $size[0] * (int) $size[1] > self::MAX_PIXELS) {
                        $fail(sprintf(
                            'Картинка слишком большая: в ней больше %d миллионов точек.',
                            intdiv(num1: self::MAX_PIXELS, num2: 1_000_000),
                        ));
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'file' => 'картинка',
        ];
    }
}
