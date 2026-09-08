<?php

declare(strict_types=1);

namespace App\Filament\Resources\VideoModels\Pages;

use App\Filament\Resources\VideoModels\VideoModelResource;
use Filament\Resources\Pages\EditRecord;

class EditVideoModel extends EditRecord
{
    protected static string $resource = VideoModelResource::class;

    /**
     * Удаление модели из административной части недоступно: генерации на ней
     * остаются доступными для чтения.
     *
     * @return array<int, never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
