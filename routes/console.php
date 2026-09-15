<?php

declare(strict_types=1);

use App\Actions\Billing\CloseExpiredHolds;
use App\Actions\Billing\ReconcileMediaCharges;
use App\Actions\Chat\SyncChatModels;
use App\Actions\Image\SyncImageModels;
use App\Actions\Media\ResumeAbandonedMediaGenerations;
use App\Actions\Video\SyncVideoModels;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Laravel\Horizon\Console\SnapshotCommand;
use Lorisleiva\Actions\Facades\Actions;

Artisan::command(signature: 'inspire', callback: function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Actions::registerCommands();

Schedule::command(SyncChatModels::class)->dailyAt('04:00');
Schedule::command(SyncImageModels::class)->dailyAt('04:15');
Schedule::command(SyncVideoModels::class)->dailyAt('04:20');
Schedule::command(CloseExpiredHolds::class)->everyFiveMinutes();
Schedule::command(ResumeAbandonedMediaGenerations::class)->everyMinute();
Schedule::command(ReconcileMediaCharges::class)->dailyAt('04:30');

// Панель очередей рисует метрики по снимкам: без них графики пропускной способности
// и времени ожидания остаются пустыми.
Schedule::command(SnapshotCommand::class)->everyFiveMinutes();
