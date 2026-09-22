<?php

declare(strict_types=1);

use App\Models\User;

/**
 * Счётчик посещений живёт только в разметке раскладок: сервер приложения
 * к Яндекс.Метрике не обращается, и обращения делает браузер пользователя.
 * Поэтому проверяется то, что уходит в браузер, а не вызовы кода.
 */
beforeEach(function (): void {
    config(['analytics.yandex_metrika.counter_id' => 112813144]);
});

test('счётчик посещений выводится гостю', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('mc.yandex.ru/metrika/tag.js?id=', escape: false)
        ->assertSee('112813144', escape: false);
});

test('счётчик посещений выводится в кабинете', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('app'))
        ->assertOk()
        ->assertSee('mc.yandex.ru/metrika/tag.js?id=', escape: false)
        ->assertSee('112813144', escape: false);
});

test('без номера счётчика страница к Яндекс.Метрике не обращается', function (): void {
    config(['analytics.yandex_metrika.counter_id' => 0]);

    $this->get(route('home'))
        ->assertOk()
        ->assertDontSee('mc.yandex.ru', escape: false);

    $this->actingAs(User::factory()->create())
        ->get(route('app'))
        ->assertOk()
        ->assertDontSee('mc.yandex.ru', escape: false);
});

test('счётчик переживает переход wire:navigate и досчитывает его сам', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-navigate-once', escape: false)
        ->assertSee("addEventListener('livewire:navigated'", escape: false)
        ->assertSee("'hit', location.href", escape: false);
});

test('запись действий на странице в счётчике выключена', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('webvisor: false', escape: false);
});

test('плашка про файлы cookie показывается гостю и ведёт в Политику', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('iimbaCookieNotice()', escape: false)
        ->assertSee(route('legal.personal-data'), escape: false)
        ->assertSeeText('Для улучшения работы сайта мы используем файлы cookie.')
        ->assertSeeText('Принимаю');
});

test('плашка про файлы cookie показывается в кабинете', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('app'))
        ->assertOk()
        ->assertSee('iimbaCookieNotice()', escape: false)
        ->assertSeeText('Для улучшения работы сайта мы используем файлы cookie.');
});

/**
 * Разметка зовёт фабрику по имени, а заводит его сборка скриптов. Разойдясь,
 * они не ломают ни одну страницу: Alpine молча оставляет плашку скрытой,
 * и увидеть это можно только в консоли браузера. Отсюда проверка по содержимому.
 */
test('фабрика плашки заведена сборкой скриптов', function (): void {
    $entrypoint = (string) file_get_contents(resource_path('js/app.js'));

    expect($entrypoint)->toContain("import cookieNotice from './cookie-notice'")
        ->and($entrypoint)->toContain('window.iimbaCookieNotice = cookieNotice');

    expect(file_get_contents(resource_path('views/components/cookie-notice.blade.php')))
        ->toContain('x-data="iimbaCookieNotice()"');
});

test('Политика описывает файлы cookie и веб-аналитику', function (): void {
    $this->get(route('legal.personal-data'))
        ->assertOk()
        ->assertSeeText('3.5. Сервис сохраняет в браузере Пользователя файлы cookie')
        ->assertSeeText('Яндекс.Метрика (ООО «Яндекс», Российская Федерация).')
        ->assertSeeText('трансграничной передачи при этом не происходит')
        ->assertSeeText('(«Вебвизор») отключена')
        ->assertSeeText('10.2. Дата вступления в силу настоящей редакции: 19 сентября 2026 года.');
});

test('Политика не обещает отказа от файлов cookie', function (): void {
    $this->get(route('legal.personal-data'))
        ->assertOk()
        ->assertSeeText('3.7. Файлы cookie обеих групп — условие использования Сервиса, отдельно отключить их')
        ->assertDontSee('opt-out', escape: false);
});

test('оферта отсылает к порядку работы с файлами cookie', function (): void {
    $this->get(route('legal.terms'))
        ->assertOk()
        ->assertSeeText('3.7. Сервис сохраняет в браузере Пользователя файлы cookie')
        ->assertSeeText('Работа Сервиса')
        ->assertSeeText('без файлов cookie невозможна, и отдельно отключить их нельзя')
        ->assertSeeText('7.5. Дата вступления в силу настоящей редакции: 19 сентября 2026 года.');
});
