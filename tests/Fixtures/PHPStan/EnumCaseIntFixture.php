<?php

declare(strict_types=1);

namespace Tests\Fixtures\PHPStan;

/**
 * Перечисление с числовыми значениями: правило проверяет ключи, а значения
 * не трогает. Файл не входит в анализируемые пути проекта и существует
 * только ради проверки самого правила.
 */
enum EnumCaseIntFixture: int
{
    case FirstPlace = 1;

    case second_place = 2;
}
