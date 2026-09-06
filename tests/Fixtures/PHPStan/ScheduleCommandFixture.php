<?php

declare(strict_types=1);

namespace Tests\Fixtures\PHPStan;

use App\Actions\Billing\CloseExpiredHolds;
use App\Actions\Chat\SyncChatModels;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;

/**
 * Разбираемые правилом случаи. Файл не входит в анализируемые пути проекта
 * и существует только ради проверки самого правила.
 */
final class ScheduleCommandFixture
{
    public function forbiddenStringOnFacade(): void
    {
        ScheduleFacade::command('chat-models:sync')->dailyAt('04:00');
    }

    public function forbiddenStringOnSchedule(Schedule $schedule): void
    {
        $schedule->command('billing:close-expired-holds')->everyFiveMinutes();
    }

    public function allowedClassOnFacade(): void
    {
        ScheduleFacade::command(SyncChatModels::class)->dailyAt('04:00');
    }

    public function allowedClassOnSchedule(Schedule $schedule): void
    {
        $schedule->command(CloseExpiredHolds::class)->everyFiveMinutes();
    }
}
