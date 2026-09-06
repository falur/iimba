<?php

declare(strict_types=1);

const SCHEDULE_COMMAND_FIXTURE = 'ScheduleCommandFixture.php';

test('правило требует задавать команду расписания классом Action', function (): void {
    $reported = analysePHPStanFixture(SCHEDULE_COMMAND_FIXTURE, 'iimba.scheduleCommandClass');

    $forbidden = [
        'строка на фасаде расписания' => "ScheduleFacade::command('chat-models:sync')",
        'строка на объекте расписания' => "\$schedule->command('billing:close-expired-holds')",
    ];

    $expected = array_map(
        static fn (string $code): int => phpstanFixtureLineOf(SCHEDULE_COMMAND_FIXTURE, $code),
        array_values($forbidden),
    );

    sort($expected);
    sort($reported);

    expect($reported)->toBe($expected);
})->group('static-analysis');

test('правило не трогает команду расписания, заданную классом', function (): void {
    $reported = analysePHPStanFixture(SCHEDULE_COMMAND_FIXTURE, 'iimba.scheduleCommandClass');

    $allowed = [
        'класс на фасаде расписания' => 'ScheduleFacade::command(SyncChatModels::class)',
        'класс на объекте расписания' => '$schedule->command(CloseExpiredHolds::class)',
    ];

    $allowedLines = array_map(
        static fn (string $code): int => phpstanFixtureLineOf(SCHEDULE_COMMAND_FIXTURE, $code),
        array_values($allowed),
    );

    expect(array_intersect($reported, $allowedLines))->toBeEmpty();
})->group('static-analysis');
