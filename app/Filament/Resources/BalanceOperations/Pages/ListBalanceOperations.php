<?php

declare(strict_types=1);

namespace App\Filament\Resources\BalanceOperations\Pages;

use App\Filament\Resources\BalanceOperations\BalanceOperationResource;
use App\Filament\Resources\BalanceOperations\Widgets\BalanceOperationsStats;
use Filament\Resources\Pages\ListRecords;

final class ListBalanceOperations extends ListRecords
{
    protected static string $resource = BalanceOperationResource::class;

    /** @return array<class-string<BalanceOperationsStats>> */
    protected function getHeaderWidgets(): array
    {
        return [BalanceOperationsStats::class];
    }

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
