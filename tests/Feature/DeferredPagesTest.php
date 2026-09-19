<?php

declare(strict_types=1);

use App\Models\BalanceOperation;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatModel;
use App\Models\ImageGeneration;
use App\Models\User;
use App\Models\VideoGeneration;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * Адрес страницы раздела, наполненного данными. Разделы наполняются по одному:
 * заглушка общая, а проверяется в ней отсутствие данных именно этой страницы.
 */
function deferredSectionUrl(string $section, User $user): string
{
    return match ($section) {
        'чаты' => route('chats.show', ['chat' => Chat::factory()->create([
            'user_id' => $user->getKey(),
            'chat_model_id' => ChatModel::factory()->create()->getKey(),
            'title' => 'Мой диалог',
        ])->getKey()]),
        'изображения' => route('images.show', ['generation' => ImageGeneration::factory()
            ->for($user)
            ->create(['prompt' => 'Кот в скафандре'])
            ->getKey()]),
        'видео' => route('videos.show', ['generation' => VideoGeneration::factory()
            ->for($user)
            ->create(['prompt' => 'Ролик про кота'])
            ->getKey()]),
        'журнал операций' => deferredTransactionsUrl($user),
        default => throw new RuntimeException('Неизвестный раздел: '.$section),
    };
}

/**
 * Журнал операций со списанием за ответ в чате: по нему видно и сумму,
 * и название чата, за который списано.
 */
function deferredTransactionsUrl(User $user): string
{
    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => ChatModel::factory()->create()->getKey(),
        'title' => 'Мой диалог',
    ]);

    BalanceOperation::factory()
        ->for($user)
        ->charge(123)
        ->for(ChatMessage::factory()->for($chat)->create(), 'subject')
        ->create();

    return route('transactions');
}

/**
 * Слово со страницы раздела: в заглушке его быть не должно, в догрузке — должно.
 */
function deferredSectionMarker(string $section): string
{
    return match ($section) {
        'чаты', 'журнал операций' => 'Мой диалог',
        'изображения' => 'Кот в скафандре',
        'видео' => 'Ролик про кота',
        default => throw new RuntimeException('Неизвестный раздел: '.$section),
    };
}

/**
 * Таблица, из которой страница раздела берёт своё содержимое.
 */
function deferredSectionTable(string $section): string
{
    return match ($section) {
        'чаты' => 'chats',
        'изображения' => 'image_generations',
        'видео' => 'video_generations',
        default => throw new RuntimeException('У раздела нет собственной таблицы: '.$section),
    };
}

/**
 * Адрес раздела без записи в адресе: разбирать в нём нечего, поэтому
 * первый ответ обязан обойтись вовсе без обращений к таблице раздела.
 */
function deferredSectionIndexUrl(string $section): string
{
    return match ($section) {
        'чаты' => route('chats.index'),
        'изображения' => route('images.index'),
        'видео' => route('videos.index'),
        default => throw new RuntimeException('Неизвестный раздел: '.$section),
    };
}

test('первый ответ отложенной страницы приходит раскладкой со скелетоном и без данных', function (string $section): void {
    $user = User::factory()->create();
    $url = deferredSectionUrl($section, $user);

    $response = $this->actingAs($user)->get($url);

    $response->assertOk()
        ->assertSee('Страница загружается')
        ->assertSee(route('home'), escape: false)
        ->assertSee(route('chats.index'), escape: false)
        ->assertSee(route('images.index'), escape: false)
        ->assertSee(route('videos.index'), escape: false)
        ->assertDontSee(deferredSectionMarker($section));

    // Раскладка чатов подвала не показывает: раздел занимает высоту экрана целиком.
    if ($section !== 'чаты') {
        $response->assertSee(route('legal.terms'), escape: false)
            ->assertSee(route('contacts'), escape: false);
    }
})->with(['чаты', 'изображения', 'видео', 'журнал операций']);

test('первый ответ отложенной страницы не ходит за данными раздела', function (string $section): void {
    $user = User::factory()->create();
    $table = deferredSectionTable($section);

    // Раздел наполнен: первый ответ обязан пройти мимо этих записей.
    deferredSectionUrl($section, $user);

    $statements = [];
    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        $statements[] = $query->sql;
    });

    $this->actingAs($user)->get(deferredSectionIndexUrl($section))->assertOk();

    expect(array_filter($statements, fn (string $sql): bool => str_contains($sql, $table)))->toBe([]);
})->with(['чаты', 'изображения', 'видео']);

test('первый ответ журнала операций не читает журнал сверх того, что читает кабинет', function (): void {
    $user = User::factory()->create();
    $url = deferredTransactionsUrl($user);

    $statements = [];
    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        $statements[] = $query->sql;
    });

    $this->actingAs($user)->get(route('app'))->assertOk();
    $dashboard = count(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'balance_operations')));

    $statements = [];
    $this->get($url)->assertOk();
    $deferred = count(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'balance_operations')));

    expect($deferred)->toBe($dashboard);
});

test('догрузка отдаёт настоящее содержимое отложенной страницы', function (string $section): void {
    $user = User::factory()->create();
    $url = deferredSectionUrl($section, $user);

    $this->actingAs($user);

    expect(deferredPageHtml($url))->toContain(deferredSectionMarker($section));
})->with(['чаты', 'изображения', 'видео', 'журнал операций']);

test('проверки доступа отложенного маршрута работают до заглушки', function (string $route): void {
    $this->get(route($route))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->withoutProfile()->create())
        ->get(route($route))
        ->assertRedirect(route('profile'));

    $this->actingAs(User::factory()->blocked()->create())
        ->get(route($route))
        ->assertRedirect(route('login'));
})->with(['chats.index', 'images.index', 'videos.index', 'transactions']);
