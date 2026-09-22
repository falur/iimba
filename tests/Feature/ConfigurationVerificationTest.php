<?php

declare(strict_types=1);

use App\Actions\System\VerifyConfiguration;
use App\Actions\Telegram\PruneBotUpdates;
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

test('очередь, возвращающая задачу раньше её смерти, обнаруживается', function (): void {
    Config::set('queue.connections.redis.retry_after', 60);

    $issues = app(VerifyConfiguration::class)->handle();

    expect($issues)->not->toBeEmpty()
        ->and($issues[0]->setting)->toBe('queue.connections.redis.retry_after')
        ->and($issues[0]->problem)->toContain('две задачи');
});

test('возврат задачи не позже срока уборки обновлений бота обнаруживается', function (): void {
    // Сроки задач расписания проверка обязана знать все: не попавшая в перечень
    // задача проходит мимо неё молча, и выкат одобрит несогласованные настройки.
    Config::set('queue.connections.redis.retry_after', PruneBotUpdates::JOB_TIMEOUT_SECONDS);

    $issues = app(VerifyConfiguration::class)->handle();

    expect($issues)->not->toBeEmpty()
        ->and($issues[0]->setting)->toBe('queue.connections.redis.retry_after')
        ->and($issues[0]->problem)->toContain(sprintf('живёт %d с', PruneBotUpdates::JOB_TIMEOUT_SECONDS));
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
