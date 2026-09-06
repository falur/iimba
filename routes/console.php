<?php

declare(strict_types=1);

use App\Actions\Billing\CloseExpiredHolds;
use App\Actions\Billing\ReconcileImageCharges;
use App\Actions\Chat\SyncChatModels;
use App\Actions\Image\SyncImageModels;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Lorisleiva\Actions\Facades\Actions;

Artisan::command(signature: 'inspire', callback: function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Actions::registerCommands();

Schedule::command(SyncChatModels::class)->dailyAt('04:00');
Schedule::command(SyncImageModels::class)->dailyAt('04:15');
Schedule::command(CloseExpiredHolds::class)->everyFiveMinutes();
Schedule::command(ReconcileImageCharges::class)->dailyAt('04:30');
