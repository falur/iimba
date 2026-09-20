<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioModels\Pages;

use App\Filament\Resources\AudioModels\AudioModelResource;
use Filament\Resources\Pages\EditRecord;

class EditAudioModel extends EditRecord
{
    protected static string $resource = AudioModelResource::class;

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
