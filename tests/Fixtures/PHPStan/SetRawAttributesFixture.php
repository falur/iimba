<?php

declare(strict_types=1);

namespace Tests\Fixtures\PHPStan;

use App\Models\ImageGeneration;

/**
 * Разбираемые правилом случаи. Файл не входит в анализируемые пути проекта
 * и существует только ради проверки самого правила.
 */
final class SetRawAttributesFixture
{
    public function forbiddenRawAttributes(ImageGeneration $generation, ImageGeneration $locked): void
    {
        $generation->setRawAttributes($locked->getAttributes());
    }

    public function allowedPropertyAssignment(ImageGeneration $generation, ImageGeneration $locked): void
    {
        $generation->status = $locked->status;
        $generation->save();
    }

    public function allowedAttributesRead(ImageGeneration $generation): int
    {
        return count($generation->getAttributes());
    }
}
