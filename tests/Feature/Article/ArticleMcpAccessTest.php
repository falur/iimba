<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Config::set('articles.mcp_token', 'pravilnyy-token');
});

/**
 * Обращение к точке MCP так, как его шлёт клиент: рукопожатие сервера.
 */
function mcpRequest(?string $token = null): TestResponse
{
    $headers = ['Accept' => 'application/json, text/event-stream'];

    if ($token !== null) {
        $headers['Authorization'] = 'Bearer '.$token;
    }

    return test()->withHeaders($headers)->postJson(route('mcp.articles'), [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-06-18',
            'capabilities' => [],
            'clientInfo' => ['name' => 'Тест', 'version' => '1.0.0'],
        ],
    ]);
}

test('клиент с верным токеном получает от сервера его описание', function (): void {
    $response = mcpRequest('pravilnyy-token');

    $response->assertOk();

    expect((string) $response->getContent())->toContain('Записки ИИмба');
});

test('клиент без токена и с чужим токеном получает 401', function (?string $token): void {
    mcpRequest($token)->assertUnauthorized();
})->with([
    'без токена' => null,
    'чужой токен' => 'chuzhoy-token',
]);

test('при незаполненном токене точка закрыта для всех', function (): void {
    Config::set('articles.mcp_token', '');

    mcpRequest('pravilnyy-token')->assertUnauthorized();
    mcpRequest()->assertUnauthorized();
});

test('отказ по токену попадает в журнал предупреждением без самого токена', function (): void {
    Log::spy();

    mcpRequest('chuzhoy-token')->assertUnauthorized();

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            return $message === 'Обращение к точке MCP отклонено: токен не подошёл.'
                && array_keys($context) === ['request_source', 'request_path']
                && $context['request_path'] === 'mcp/articles';
        });
});

test('успешное обращение к точке MCP в журнал не пишется', function (): void {
    Log::spy();

    mcpRequest('pravilnyy-token')->assertOk();

    Log::shouldNotHaveReceived('warning');
    Log::shouldNotHaveReceived('info');
});

test('частота обращений к точке MCP ограничена', function (): void {
    Config::set('articles.mcp_requests_per_minute', 2);

    mcpRequest('pravilnyy-token')->assertOk();
    mcpRequest('pravilnyy-token')->assertOk();

    mcpRequest('pravilnyy-token')->assertStatus(429);
});

test('маршрут точки MCP живёт вне группы web', function (): void {
    $route = Route::getRoutes()->getByName('mcp.articles');

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->not->toContain('web')
        ->and($route->methods())->toContain('POST');
});
