<?php

declare(strict_types=1);

use App\Actions\Billing\CloseExpiredHolds;
use App\Actions\Chat\SyncChatModels;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Lorisleiva\Actions\Facades\Actions;

Artisan::command(signature: 'inspire', callback: function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Actions::registerCommands();

Schedule::command(SyncChatModels::class)->dailyAt('04:00');
Schedule::command(CloseExpiredHolds::class)->everyFiveMinutes();
