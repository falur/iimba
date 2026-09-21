<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Log;

/** Закреплённый адрес обратного прокси: шлюз сети окружения, с которого приходит фронт. */
const PROXY_ADDRESS = '10.20.0.1';

/** Адрес настоящего клиента, который прокси называет в заголовке. */
const CLIENT_ADDRESS = '203.0.113.9';

/*
 * Источник запроса — то самое значение, по которому считается предел «10 кодов в час
 * с одного источника»: и здесь, и во входе по коду это `request()->ip()`. Видно его
 * в записи отказа во входе в служебную часть — единственном месте, где приложение
 * показывает источник наружу.
 */
test('источником запроса становится адрес клиента из заголовка доверенного прокси', function (): void {
    config(['trustedproxy.proxies' => PROXY_ADDRESS]);
    Log::spy();

    $user = User::factory()->withPassword()->create();

    $this->withServerVariables(['REMOTE_ADDR' => PROXY_ADDRESS])
        ->actingAs($user)
        ->get('/admin', ['X-Forwarded-For' => CLIENT_ADDRESS])
        ->assertForbidden();

    Log::shouldHaveReceived('warning')->withArgs(
        static fn (string $message, array $context): bool => $context['request_source'] === CLIENT_ADDRESS,
    );
});

test('тот же заголовок от постороннего адреса не принимается', function (): void {
    config(['trustedproxy.proxies' => PROXY_ADDRESS]);
    Log::spy();

    $user = User::factory()->withPassword()->create();

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->actingAs($user)
        ->get('/admin', ['X-Forwarded-For' => CLIENT_ADDRESS])
        ->assertForbidden();

    Log::shouldHaveReceived('warning')->withArgs(
        static fn (string $message, array $context): bool => $context['request_source'] === '198.51.100.7',
    );
});

test('схема запроса приходит из заголовка доверенного прокси', function (): void {
    config(['trustedproxy.proxies' => PROXY_ADDRESS]);

    $response = $this->withServerVariables(['REMOTE_ADDR' => PROXY_ADDRESS])
        ->get('/admin', ['X-Forwarded-Proto' => 'https'])
        ->assertRedirect();

    expect($response->headers->get('Location'))->toStartWith('https://');
});

test('схема от постороннего адреса не принимается', function (): void {
    config(['trustedproxy.proxies' => PROXY_ADDRESS]);

    $response = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->get('/admin', ['X-Forwarded-Proto' => 'https'])
        ->assertRedirect();

    expect($response->headers->get('Location'))->toStartWith('http://');
});

test('доверенный прокси рабочего сервера совпадает со шлюзом сети окружения', function (): void {
    // Адрес источника запроса приложение берёт из `TRUSTED_PROXIES`, а сам адрес
    // задаётся разметкой сети в плейбуке: фронт живёт на хосте и приходит к цвету
    // через шлюз. Разойдись два файла — выкат и обе проверки здоровья пройдут молча,
    // а сайт соберёт ссылки по `http` на странице, открытой по `https`, и посчитает
    // всех пользователей одним источником.
    $example = (string) file_get_contents(base_path('deploy/production/env.example'));
    $playbook = (string) file_get_contents(base_path('deploy/production/playbook.yml'));

    preg_match(pattern: '/^TRUSTED_PROXIES=(\S+)$/m', subject: $example, matches: $trusted);
    preg_match(pattern: '/^\s*docker_network_gateway:\s*(\S+)$/m', subject: $playbook, matches: $gateway);

    expect($gateway[1] ?? null)->not->toBeNull()
        ->and($trusted[1] ?? null)->toBe($gateway[1] ?? null);
});
