<?php

declare(strict_types=1);

namespace Tests\Fixtures\PHPStan;

/**
 * Свойства обычного класса: правило имён Data-объектов их не касается.
 * Файл не входит в анализируемые пути проекта и существует только ради
 * проверки самого правила.
 */
final class PlainPropertyNamingFixture
{
    public ?string $plain_failure_reason = null;

    public function __construct(
        public string $plain_model_code,
    ) {}
}
