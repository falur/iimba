<?php

declare(strict_types=1);

namespace App\Filament\Resources\ChatModels\Pages;

use App\Filament\Resources\ChatModels\ChatModelResource;
use Filament\Resources\Pages\EditRecord;

class EditChatModel extends EditRecord
{
    protected static string $resource = ChatModelResource::class;

    /**
     * Удаление модели из административной части недоступно: чаты на ней
     * остаются доступными для чтения.
     *
     * @return array<int, never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
