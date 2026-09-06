<?php

declare(strict_types=1);

namespace App\Filament\Resources\BalanceOperations\Pages;

use App\Filament\Resources\BalanceOperations\BalanceOperationResource;
use Filament\Resources\Pages\ListRecords;

class ListBalanceOperations extends ListRecords
{
    protected static string $resource = BalanceOperationResource::class;

    /**
     * Журнал только читается: операции не заводятся вручную.
     *
     * @return array<int, never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
