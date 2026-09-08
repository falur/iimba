<?php

declare(strict_types=1);

namespace App\Data\System;

use Spatie\LaravelData\Data;

/**
 * Расхождение в настройках окружения: какая настройка нарушена и чем это
 * обернётся. Проверка не чинит настройки сама — значения задаются окружением
 * рабочего сервера, а не приложением.
 */
final class ConfigurationIssueData extends Data
{
    public function __construct(
        public string $setting,
        public string $problem,
    ) {}
}
