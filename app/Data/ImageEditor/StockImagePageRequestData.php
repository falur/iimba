<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use App\Enums\StockImageOrder;
use App\Enums\StockImageType;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Запрос страницы стоковой выдачи: вид картинки, строка поиска, порядок
 * и номер страницы. Пустая строка поиска — вся выдача выбранного вида
 * в заданном порядке, а не ошибка ввода. Не названный порядок — «последние»:
 * вкладка открывается свежими работами источника.
 */
final class StockImagePageRequestData extends Data
{
    /** Наибольшая длина строки поиска: длиннее источник её всё равно не принимает. */
    public const int MAX_QUERY_LENGTH = 100;

    public function __construct(
        #[Required]
        public StockImageType $type,
        #[Nullable, StringType, Max(self::MAX_QUERY_LENGTH)]
        public ?string $query = null,
        public StockImageOrder $order = StockImageOrder::Latest,
        #[IntegerType, Min(1)]
        public int $page = 1,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'type' => 'вид картинки',
            'query' => 'строка поиска',
            'order' => 'порядок выдачи',
            'page' => 'номер страницы',
        ];
    }
}
