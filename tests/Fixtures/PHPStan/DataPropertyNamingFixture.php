<?php

declare(strict_types=1);

namespace Tests\Fixtures\PHPStan;

use Spatie\LaravelData\Data;

/**
 * Разбираемые правилом свойства Data-объекта. Файл не входит в анализируемые
 * пути проекта и существует только ради проверки самого правила.
 */
final class DataPropertyNamingFixture extends Data
{
    public ?string $failure_reason = null;

    public function __construct(
        public int $chatModelId,
        public bool $isProviderAvailable,
        public int $inputPricePer1000Tokens,
        public int $chat_model_id,
        public string $ContextDepth,
        public string $providerID,
    ) {}
}
