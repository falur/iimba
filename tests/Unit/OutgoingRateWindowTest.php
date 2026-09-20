<?php

declare(strict_types=1);

use App\Support\OutgoingRateWindow;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Sleep;
use Tests\TestCase;

// Окну нужны часы приложения и подменяемое ожидание, поэтому тест идёт
// в обычном окружении Laravel, но без базы: к ней окно не обращается.
uses(TestCase::class);

/**
 * Окно частоты на кэше в памяти: счётчик и блокировки того же вида, что
 * и на рабочем сервере, но без сети.
 */
function rateWindow(): OutgoingRateWindow
{
    $store = new ArrayStore;

    return new OutgoingRateWindow(cache: new Repository($store), lockProvider: $store);
}

beforeEach(function (): void {
    Sleep::fake();
});

test('предел окна соблюдён: место сверх него не выдаётся', function (): void {
    $window = rateWindow();

    $taken = [];

    foreach (range(start: 1, end: 3) as $ignored) {
        $taken[] = $window->take(
            name: 'источник',
            limit: 2,
            windowSeconds: 60,
            waitBudgetSeconds: 0,
            waitStepMilliseconds: 100,
        );
    }

    expect($taken)->toBe([true, true, false]);
});

test('ожидающий получает место, освободившееся со сменой окна', function (): void {
    $window = rateWindow();

    expect($window->take(
        name: 'источник',
        limit: 1,
        windowSeconds: 60,
        waitBudgetSeconds: 0,
        waitStepMilliseconds: 100,
    ))->toBeTrue();

    // Ожидание — единственное, что здесь двигает время: со сменой окна
    // счётчик обнуляется, и место появляется у того, кто ждал.
    Sleep::whenFakingSleep(function (): void {
        $this->travel(61)->seconds();
    });

    expect($window->take(
        name: 'источник',
        limit: 1,
        windowSeconds: 60,
        waitBudgetSeconds: 1,
        waitStepMilliseconds: 100,
    ))->toBeTrue();

    Sleep::assertSleptTimes(1);
});

test('вышедший бюджет ожидания отвечает отказом', function (): void {
    $window = rateWindow();

    expect($window->take(
        name: 'источник',
        limit: 1,
        windowSeconds: 60,
        waitBudgetSeconds: 0,
        waitStepMilliseconds: 100,
    ))->toBeTrue();

    expect($window->take(
        name: 'источник',
        limit: 1,
        windowSeconds: 60,
        waitBudgetSeconds: 1,
        waitStepMilliseconds: 100,
    ))->toBeFalse();

    Sleep::assertSleptTimes(10);
});

test('закрытое окно мест не выдаёт, пока срок не вышел', function (): void {
    $window = rateWindow();

    $window->close(name: 'источник', seconds: 30);

    expect($window->take(
        name: 'источник',
        limit: 100,
        windowSeconds: 60,
        waitBudgetSeconds: 0,
        waitStepMilliseconds: 100,
    ))->toBeFalse();
});

test('блокировка одинакового обращения не берётся дважды', function (): void {
    $window = rateWindow();

    $first = $window->lock(name: 'источник', subject: 'один и тот же запрос', seconds: 10);
    $second = $window->lock(name: 'источник', subject: 'один и тот же запрос', seconds: 10);

    expect($first->get())->toBeTrue()
        ->and($second->get())->toBeFalse();

    $first->release();

    expect($second->get())->toBeTrue();
});
