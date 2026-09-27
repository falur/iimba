<?php

declare(strict_types=1);

use App\Actions\Article\PruneArticleAttachments;
use App\Actions\Billing\ReconcilePendingRefunds;
use App\Actions\Billing\ResendUnsentRefunds;
use App\Actions\Billing\SendRefundToProvider;
use App\Actions\System\VerifyConfiguration;
use App\Actions\Telegram\PruneBotUpdates;
use App\Data\System\QueueJobTimingData;
use App\Support\QueueJobTimings;
use Illuminate\Support\Facades\Config;
use Symfony\Component\Console\Command\Command;

beforeEach(function (): void {
    // Тесты идут на синхронной очереди, у которой срока возврата задачи нет:
    // проверять согласованность имеет смысл на том соединении, что работает
    // на рабочем сервере.
    Config::set('queue.default', 'redis');
});

test('настройки проекта согласованы между собой', function (): void {
    expect(app(VerifyConfiguration::class)->handle())->toBeEmpty();
});

test('основной SEO-адрес должен быть origin без пути', function (): void {
    Config::set('app.url', 'https://xn--80abuau.xn--p1ai/section');

    $issues = app(VerifyConfiguration::class)->handle();

    expect($issues[0]->setting)->toBe('APP_URL');
});

test('включать индексацию можно только на production с HTTPS', function (): void {
    Config::set('seo.indexing_enabled', true);
    Config::set('app.env', 'production');
    Config::set('app.url', 'http://xn--80abuau.xn--p1ai');

    $issues = app(VerifyConfiguration::class)->handle();

    expect($issues[0]->setting)->toBe('SEO_INDEXING_ENABLED');

    Config::set('app.url', 'https://xn--80abuau.xn--p1ai');
    expect(app(VerifyConfiguration::class)->handle())->toBeEmpty();
});

test('перечень задач очереди собирается по каталогу действий, а не руками', function (string $action): void {
    $classes = array_map(
        callback: static fn (QueueJobTimingData $job): string => $job->actionClass,
        array: app(QueueJobTimings::class)->all(),
    );

    expect($classes)->toContain($action);
})->with([
    // Все четыре стояли вне перечня, набранного руками, и самая долгая задача
    // приложения — уборка вложений записок — в сверку со сроком возврата
    // не попадала вовсе.
    'уборка вложений записок' => PruneArticleAttachments::class,
    'досылка возвратов' => ResendUnsentRefunds::class,
    'досверка возвратов' => ReconcilePendingRefunds::class,
    'отправка возврата провайдеру' => SendRefundToProvider::class,
    'уборка обновлений бота' => PruneBotUpdates::class,
]);

test('каждая задача очереди объявляет свои сроки константами', function (): void {
    foreach (app(QueueJobTimings::class)->all() as $job) {
        expect($job->timeoutSeconds)->toBeInt();

        if ($job->isUnique) {
            expect($job->uniqueForSeconds)->toBeInt();
        }
    }
});

test('самая долгая задача приложения попадает в сверку со сроком возврата', function (): void {
    Config::set('queue.connections.redis.retry_after', PruneArticleAttachments::JOB_TIMEOUT_SECONDS);

    $issues = app(VerifyConfiguration::class)->handle();

    expect($issues)->not->toBeEmpty()
        ->and($issues[0]->setting)->toBe('queue.connections.redis.retry_after')
        ->and($issues[0]->problem)->toContain(PruneArticleAttachments::class);
});

test('очередь, возвращающая задачу раньше её смерти, обнаруживается', function (): void {
    Config::set('queue.connections.redis.retry_after', 60);

    $issues = app(VerifyConfiguration::class)->handle();

    expect($issues)->not->toBeEmpty()
        ->and($issues[0]->setting)->toBe('queue.connections.redis.retry_after')
        ->and($issues[0]->problem)->toContain('две задачи');
});

test('скачивание длиннее срока задачи опроса обнаруживается', function (): void {
    Config::set('fal.timeouts.download', 600);

    $issues = app(VerifyConfiguration::class)->handle();

    expect($issues)->not->toBeEmpty()
        ->and($issues[0]->setting)->toBe('fal.timeouts.download')
        ->and($issues[0]->problem)->toContain('на скачивании результата');
});

test('постановка в очередь длиннее срока задачи запуска обнаруживается', function (): void {
    Config::set('fal.timeouts.submit', 300);

    $issues = app(VerifyConfiguration::class)->handle();

    expect($issues)->not->toBeEmpty()
        ->and($issues[0]->setting)->toBe('fal.timeouts.submit')
        ->and($issues[0]->problem)->toContain('без подтверждённого запроса');
});

test('ожидание подготовительной ступени длиннее срока задачи запуска обнаруживается', function (): void {
    Config::set('fal.preparation.timeout', 300);

    $issues = app(VerifyConfiguration::class)->handle();

    expect($issues)->not->toBeEmpty()
        ->and($issues[0]->setting)->toBe('fal.preparation.timeout')
        ->and($issues[0]->problem)->toContain('обе ступени её запроса');
});

test('воркер, живущий дольше срока возврата задачи, обнаруживается', function (): void {
    Config::set('horizon.defaults.supervisor-default.timeout', 600);

    $issues = app(VerifyConfiguration::class)->handle();

    expect($issues)->not->toBeEmpty()
        ->and($issues[0]->problem)->toContain('доставлена дважды');
});

test('синхронная очередь срока возврата не имеет и расхождением не считается', function (): void {
    Config::set('queue.default', 'sync');

    expect(app(VerifyConfiguration::class)->handle())->toBeEmpty();
});

test('ожидание места в окне стока длиннее предела времени выполнения запроса обнаруживается', function (): void {
    Config::set('pixabay.rate.wait_budget', 600);

    $issues = app(VerifyConfiguration::class)->handle();

    expect($issues)->not->toBeEmpty()
        ->and($issues[0]->setting)->toBe('pixabay.rate.wait_budget')
        ->and($issues[0]->problem)->toContain('до разрыва соединения');
});

test('команда сообщает о согласованных настройках успехом', function (): void {
    $this->artisan('config:verify')
        ->expectsOutputToContain('Настройки согласованы.')
        ->assertExitCode(Command::SUCCESS);
});

test('команда останавливает выкат ненулевым кодом возврата', function (): void {
    Config::set('fal.timeouts.download', 600);

    $this->artisan('config:verify')
        ->expectsOutputToContain('на скачивании результата')
        ->assertExitCode(Command::FAILURE);
});
