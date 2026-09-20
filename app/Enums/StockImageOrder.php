<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Порядок стоковой выдачи. «Последние» показывают недавно загруженное,
 * «популярные» — то, что уже набрало отклик у источника.
 */
enum StockImageOrder: string
{
    /** Недавно загруженные работы. */
    case Latest = 'latest';

    /** Популярные работы: порядок самого источника. */
    case Popular = 'popular';
}
