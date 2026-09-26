<?php

declare(strict_types=1);

use App\Actions\Article\PruneArticleAttachments;
use App\Actions\Audio\SyncAudioModels;
use App\Actions\Billing\CloseExpiredHolds;
use App\Actions\Billing\ReconcileMediaCharges;
use App\Actions\Billing\ReconcilePendingPayments;
use App\Actions\Billing\ReconcilePendingRefunds;
use App\Actions\Billing\ResendUnsentRefunds;
use App\Actions\Chat\SyncChatModels;
use App\Actions\Image\SyncImageModels;
use App\Actions\Media\ResumeAbandonedMediaGenerations;
use App\Actions\Telegram\PruneBotUpdates;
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

// Событие расписания работу не выполняет: оно ставит задачу в очередь
// и завершается, а сетевой обход каталога делает воркер своей очереди.
// Имя событию даёт сигнатура одноимённой команды.
Schedule::call(static function (SyncChatModels $syncChatModels): void {
    $syncChatModels->dispatchJob();
})->name('chat-models:sync')->dailyAt('04:00');

Schedule::call(static function (SyncImageModels $syncImageModels): void {
    $syncImageModels->dispatchJob();
})->name('image-models:sync')->dailyAt('04:15');

Schedule::call(static function (SyncVideoModels $syncVideoModels): void {
    $syncVideoModels->dispatchJob();
})->name('video-models:sync')->dailyAt('04:20');

Schedule::call(static function (SyncAudioModels $syncAudioModels): void {
    $syncAudioModels->dispatchJob();
})->name('audio-models:sync')->dailyAt('04:25');

Schedule::call(static function (CloseExpiredHolds $closeExpiredHolds): void {
    $closeExpiredHolds->dispatchJob();
})->name('billing:close-expired-holds')->everyFiveMinutes();

Schedule::call(static function (ResumeAbandonedMediaGenerations $resumeAbandonedMediaGenerations): void {
    $resumeAbandonedMediaGenerations->dispatchJob();
})->name('media:resume-abandoned-generations')->everyMinute();

Schedule::call(static function (ReconcileMediaCharges $reconcileMediaCharges): void {
    $reconcileMediaCharges->dispatchJob();
})->name('billing:reconcile-media-charges')->dailyAt('04:30');

Schedule::call(static function (ReconcilePendingPayments $reconcilePendingPayments): void {
    $reconcilePendingPayments->dispatchJob();
})->name('payments:reconcile-pending')->everyMinute();

Schedule::call(static function (ReconcilePendingRefunds $reconcilePendingRefunds): void {
    $reconcilePendingRefunds->dispatchJob();
})->name('refunds:reconcile-pending')->everyMinute();

Schedule::call(static function (ResendUnsentRefunds $resendUnsentRefunds): void {
    $resendUnsentRefunds->dispatchJob();
})->name('refunds:resend-unsent')->everyTenMinutes();

Schedule::call(static function (PruneArticleAttachments $pruneArticleAttachments): void {
    $pruneArticleAttachments->dispatchJob();
})->name('articles:prune-attachments')->dailyAt('04:45');

Schedule::call(static function (PruneBotUpdates $pruneBotUpdates): void {
    $pruneBotUpdates->dispatchJob();
})->name('telegram:prune-updates')->dailyAt('04:50');

// Панель очередей рисует метрики по снимкам: без них графики пропускной способности
// и времени ожидания остаются пустыми. Снимок — единственное событие, которое
// работу выполняет само: метрики очереди не должны зависеть от её работоспособности.
Schedule::command(SnapshotCommand::class)->everyFiveMinutes();
