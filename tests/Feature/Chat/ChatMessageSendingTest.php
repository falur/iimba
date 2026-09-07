<?php

declare(strict_types=1);

use App\Actions\Chat\SendChatMessage;
use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\ChatMessageRole;
use App\Enums\ChatMessageStatus;
use App\Enums\ChatSendRefusalReason;
use App\Enums\ModelProviderStatus;
use App\Livewire\Chat\Chats;
use App\Models\BalanceOperation;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatModel;
use App\Models\User;
use App\Support\ChatStopSignal;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    Config::set('openrouter.key', 'test-key');
    Config::set('openrouter.base_url', 'https://provider.test/api/v1');
    Config::set('openrouter.proxy', 'http://proxy.test:4888');
    Config::set('billing.usd_rate_kopecks', 10000);
    Config::set('billing.chat_hold_surcharge_kopecks', 1000);
    Config::set('billing.chat_hold_lifetime_minutes', 15);

    Http::preventStrayRequests();
});

/**
 * Ответ провайдера потоком: фрагменты текста и статистика запроса — расход
 * токенов и себестоимость в кредитах аккаунта провайдера.
 *
 * @param  array<int, string>  $chunks
 */
function fakeCompletion(array $chunks, ?int $promptTokens = 100, ?int $completionTokens = 200, ?float $cost = 0.0123): void
{
    $events = [];

    foreach ($chunks as $chunk) {
        $events[] = 'data: '.json_encode([
            'id' => 'gen-777',
            'choices' => [['delta' => ['content' => $chunk]]],
        ], JSON_THROW_ON_ERROR);
    }

    if ($promptTokens !== null && $completionTokens !== null) {
        $usage = ['prompt_tokens' => $promptTokens, 'completion_tokens' => $completionTokens];

        if ($cost !== null) {
            $usage['cost'] = $cost;
        }

        $events[] = 'data: '.json_encode([
            'id' => 'gen-777',
            'choices' => [['delta' => []]],
            'usage' => $usage,
        ], JSON_THROW_ON_ERROR);
    }

    $events[] = 'data: [DONE]';

    Http::fake([
        'provider.test/api/v1/chat/completions' => Http::response(
            implode('', array_map(static fn (string $event): string => $event."\n\n", $events)),
            200,
            ['Content-Type' => 'text/event-stream'],
        ),
    ]);
}

/**
 * Чат пользователя с балансом на доступной модели.
 */
function chatWithBalance(int $balance = 500_00, int $contextDepth = Chat::DEFAULT_CONTEXT_DEPTH): Chat
{
    $user = User::factory()->create(['balance' => $balance]);

    $chatModel = ChatModel::factory()->create([
        'input_price_per_million_tokens' => 3_000_000,
        'output_price_per_million_tokens' => 15_000_000,
        'markup_percent' => 100,
        'context_length' => 200000,
    ]);

    return Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => $chatModel->getKey(),
        'context_depth' => $contextDepth,
    ]);
}

test('успешная отправка сохраняет переписку, токены и списание', function (): void {
    $chat = chatWithBalance();
    fakeCompletion(['Привет', ', мир!']);

    $received = [];

    $result = app(SendChatMessage::class)->handle($chat, 'Как дела?', function (string $chunk) use (&$received): void {
        $received[] = $chunk;
    });

    $chat->refresh();
    $answer = ChatMessage::query()->where('role', ChatMessageRole::Assistant)->firstOrFail();
    $question = ChatMessage::query()->where('role', ChatMessageRole::User)->firstOrFail();

    // Провайдер прислал себестоимость 0,0123 доллара: по курсу 100 ₽ это
    // 123 копейки, а с наценкой 100% — 246 копеек списания.
    $expectedProviderCost = 123;
    $expectedCharge = 246;

    expect($received)->toBe(['Привет', ', мир!'])
        ->and($result->isSent)->toBeTrue()
        ->and($result->answerStatus)->toBe(ChatMessageStatus::Completed)
        ->and($question->content)->toBe('Как дела?')
        ->and($answer->content)->toBe('Привет, мир!')
        ->and($answer->status)->toBe(ChatMessageStatus::Completed)
        ->and($answer->prompt_tokens)->toBe(100)
        ->and($answer->completion_tokens)->toBe(200)
        ->and($answer->charged_amount)->toBe($expectedCharge)
        ->and($answer->provider_cost)->toBe($expectedProviderCost)
        ->and($answer->provider_generation_id)->toBe('gen-777')
        ->and($answer->chat_model_id)->toBe($chat->chat_model_id)
        ->and($chat->last_message_at)->not->toBeNull();

    $user = $chat->user->refresh();

    expect($user->balance)->toBe(500_00 - $expectedCharge)
        ->and($user->availableBalance())->toBe(500_00 - $expectedCharge)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Charge)->count())->toBe(1)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Hold)->where('status', BalanceOperationStatus::Active)->count())->toBe(0);
});

test('название нового чата берётся из начала первого сообщения', function (): void {
    $chat = chatWithBalance();
    fakeCompletion(['Ответ']);

    app(SendChatMessage::class)->handle($chat, 'Расскажи о погоде в Москве', fn (string $chunk) => null);

    expect($chat->refresh()->title)->toBe('Расскажи о погоде в Москве');
});

test('переименованный чат название не меняет', function (): void {
    $chat = chatWithBalance();
    $chat->title = 'Моё название';
    $chat->is_title_manual = true;
    $chat->save();
    fakeCompletion(['Ответ']);

    app(SendChatMessage::class)->handle($chat, 'Совсем другой вопрос', fn (string $chunk) => null);

    expect($chat->refresh()->title)->toBe('Моё название');
});

test('остановка во время генерации сохраняет частичный текст', function (): void {
    $chat = chatWithBalance();
    fakeCompletion(['Начало', ' продолжение']);

    $result = app(SendChatMessage::class)->handle($chat, 'Длинный вопрос', function (string $chunk) use ($chat): void {
        app(ChatStopSignal::class)->request($chat->getKey());
    });

    $answer = ChatMessage::query()->where('role', ChatMessageRole::Assistant)->firstOrFail();

    expect($result->answerStatus)->toBe(ChatMessageStatus::Stopped)
        ->and($answer->status)->toBe(ChatMessageStatus::Stopped)
        ->and($answer->content)->toBe('Начало')
        ->and(app(ChatStopSignal::class)->isRequested($chat->getKey()))->toBeFalse();
});

test('остановленный ответ со статистикой токенов списывает фактический расход', function (): void {
    $chat = chatWithBalance();

    $events = [
        'data: '.json_encode([
            'id' => 'gen-777',
            'choices' => [['delta' => ['content' => 'Начало']]],
            'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 10, 'cost' => 0.0055],
        ], JSON_THROW_ON_ERROR),
        'data: '.json_encode([
            'id' => 'gen-777',
            'choices' => [['delta' => ['content' => ' продолжение']]],
        ], JSON_THROW_ON_ERROR),
        'data: [DONE]',
    ];

    Http::fake([
        'provider.test/api/v1/chat/completions' => Http::response(
            implode('', array_map(static fn (string $event): string => $event."\n\n", $events)),
            200,
            ['Content-Type' => 'text/event-stream'],
        ),
    ]);

    app(SendChatMessage::class)->handle($chat, 'Длинный вопрос', function (string $chunk) use ($chat): void {
        app(ChatStopSignal::class)->request($chat->getKey());
    });

    $answer = ChatMessage::query()->where('role', ChatMessageRole::Assistant)->firstOrFail();

    // Себестоимость 0,0055 доллара — 55 копеек, с наценкой 100% — 110 копеек.
    $expectedCharge = 110;

    expect($answer->status)->toBe(ChatMessageStatus::Stopped)
        ->and($answer->content)->toBe('Начало')
        ->and($answer->prompt_tokens)->toBe(50)
        ->and($answer->provider_cost)->toBe(55)
        ->and($answer->charged_amount)->toBe($expectedCharge)
        ->and($chat->user->refresh()->balance)->toBe(500_00 - $expectedCharge)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Charge)->count())->toBe(1);
});

test('ответ без себестоимости от провайдера возвращает удержание целиком', function (): void {
    $chat = chatWithBalance();
    fakeCompletion(['Ответ модели'], cost: null);

    app(SendChatMessage::class)->handle($chat, 'Вопрос', fn (string $chunk) => null);

    $answer = ChatMessage::query()->where('role', ChatMessageRole::Assistant)->firstOrFail();

    expect($answer->status)->toBe(ChatMessageStatus::Completed)
        ->and($answer->prompt_tokens)->toBe(100)
        ->and($answer->provider_cost)->toBeNull()
        ->and($answer->charged_amount)->toBeNull()
        ->and($chat->user->refresh()->balance)->toBe(500_00)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::HoldRelease)->count())->toBe(1)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Charge)->count())->toBe(0);
});

test('списание не зависит от цен каталога: считается пришедшая себестоимость', function (): void {
    $chat = chatWithBalance();
    $chat->chatModel->input_price_per_million_tokens = 1;
    $chat->chatModel->output_price_per_million_tokens = 1;
    $chat->chatModel->save();
    $chat->load('chatModel');

    fakeCompletion(['Ответ модели']);

    app(SendChatMessage::class)->handle($chat, 'Вопрос', fn (string $chunk) => null);

    $answer = ChatMessage::query()->where('role', ChatMessageRole::Assistant)->firstOrFail();

    expect($answer->provider_cost)->toBe(123)
        ->and($answer->charged_amount)->toBe(246);
});

test('остановка без статистики токенов возвращает удержание целиком', function (): void {
    $chat = chatWithBalance();
    fakeCompletion(['Начало', ' продолжение'], promptTokens: null, completionTokens: null);

    app(SendChatMessage::class)->handle($chat, 'Длинный вопрос', function (string $chunk) use ($chat): void {
        app(ChatStopSignal::class)->request($chat->getKey());
    });

    $answer = ChatMessage::query()->where('role', ChatMessageRole::Assistant)->firstOrFail();

    expect($answer->status)->toBe(ChatMessageStatus::Stopped)
        ->and($answer->charged_amount)->toBeNull()
        ->and($chat->user->refresh()->balance)->toBe(500_00)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::HoldRelease)->count())->toBe(1)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Charge)->count())->toBe(0);
});

test('сбой провайдера возвращает удержание целиком и не списывает', function (): void {
    $chat = chatWithBalance();

    Http::fake([
        'provider.test/*' => Http::response(['error' => ['message' => 'unavailable']], 503),
    ]);

    $result = app(SendChatMessage::class)->handle($chat, 'Вопрос', fn (string $chunk) => null);

    $answer = ChatMessage::query()->where('role', ChatMessageRole::Assistant)->firstOrFail();
    $user = $chat->user->refresh();

    expect($result->isSent)->toBeTrue()
        ->and($result->answerStatus)->toBe(ChatMessageStatus::Failed)
        ->and($answer->status)->toBe(ChatMessageStatus::Failed)
        ->and($answer->content)->toBe('')
        ->and($answer->charged_amount)->toBeNull()
        ->and($user->balance)->toBe(500_00)
        ->and($user->availableBalance())->toBe(500_00)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::Charge)->count())->toBe(0)
        ->and(BalanceOperation::query()->where('type', BalanceOperationType::HoldRelease)->count())->toBe(1);
});

test('нехватка баланса не создаёт сообщение и сообщает недостачу', function (): void {
    $chat = chatWithBalance(balance: 1_00);
    Http::fake();

    $result = app(SendChatMessage::class)->handle($chat, 'Вопрос', fn (string $chunk) => null);

    expect($result->isSent)->toBeFalse()
        ->and($result->refusalReason)->toBe(ChatSendRefusalReason::InsufficientFunds)
        ->and($result->shortfallAmount)->toBeGreaterThan(0)
        ->and(ChatMessage::query()->count())->toBe(0);

    Http::assertNothingSent();
});

test('превышение окна контекста не создаёт сообщение и не удерживает средства', function (): void {
    $chat = chatWithBalance();
    $chat->chatModel->context_length = 10;
    $chat->chatModel->save();
    $chat->load('chatModel');

    Http::fake();

    $result = app(SendChatMessage::class)->handle($chat, str_repeat('очень длинный вопрос ', 20), fn (string $chunk) => null);

    expect($result->isSent)->toBeFalse()
        ->and($result->refusalReason)->toBe(ChatSendRefusalReason::ContextOverflow)
        ->and($result->contextLength)->toBe(10)
        ->and($result->promptEstimate)->toBeGreaterThan(10)
        ->and(ChatMessage::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0);

    Http::assertNothingSent();
});

test('недоступная модель блокирует отправку', function (): void {
    $chat = chatWithBalance();
    $chat->chatModel->provider_status = ModelProviderStatus::Missing;
    $chat->chatModel->save();
    $chat->load('chatModel');

    Http::fake();

    $result = app(SendChatMessage::class)->handle($chat, 'Вопрос', fn (string $chunk) => null);

    expect($result->isSent)->toBeFalse()
        ->and($result->refusalReason)->toBe(ChatSendRefusalReason::ModelUnavailable)
        ->and(ChatMessage::query()->count())->toBe(0);

    Http::assertNothingSent();
});

test('глубина контекста 0 отправляет только новое сообщение', function (): void {
    $chat = chatWithBalance(contextDepth: 0);

    ChatMessage::factory()->create(['chat_id' => $chat->getKey(), 'content' => 'Прошлый вопрос']);
    ChatMessage::factory()->assistant($chat->chat_model_id)->create([
        'chat_id' => $chat->getKey(),
        'content' => 'Прошлый ответ',
    ]);

    fakeCompletion(['Ответ']);

    app(SendChatMessage::class)->handle($chat, 'Новый вопрос', fn (string $chunk) => null);

    Http::assertSent(function (Request $request): bool {
        $messages = $request->data()['messages'];

        return $messages === [['role' => 'user', 'content' => 'Новый вопрос']];
    });
});

test('глубина контекста 20 отправляет двадцать последних сообщений и новое', function (): void {
    $chat = chatWithBalance(contextDepth: 20);

    foreach (range(1, 25) as $number) {
        ChatMessage::factory()->create([
            'chat_id' => $chat->getKey(),
            'content' => 'Сообщение '.$number,
        ]);
    }

    fakeCompletion(['Ответ']);

    app(SendChatMessage::class)->handle($chat, 'Новый вопрос', fn (string $chunk) => null);

    Http::assertSent(function (Request $request): bool {
        $messages = $request->data()['messages'];

        return count($messages) === 21
            && $messages[0]['content'] === 'Сообщение 6'
            && $messages[19]['content'] === 'Сообщение 25'
            && $messages[20]['content'] === 'Новый вопрос';
    });
});

test('ответ со статусом ошибки без текста в контекст не попадает', function (): void {
    $chat = chatWithBalance();

    ChatMessage::factory()->create(['chat_id' => $chat->getKey(), 'content' => 'Вопрос пользователя']);
    ChatMessage::factory()->status(ChatMessageStatus::Failed, '')->create([
        'chat_id' => $chat->getKey(),
        'chat_model_id' => $chat->chat_model_id,
    ]);
    ChatMessage::factory()->status(ChatMessageStatus::Failed, 'Начало прерванного ответа')->create([
        'chat_id' => $chat->getKey(),
        'chat_model_id' => $chat->chat_model_id,
    ]);

    fakeCompletion(['Ответ']);

    app(SendChatMessage::class)->handle($chat, 'Новый вопрос', fn (string $chunk) => null);

    Http::assertSent(function (Request $request): bool {
        $contents = array_column($request->data()['messages'], 'content');

        return $contents === ['Вопрос пользователя', 'Начало прерванного ответа', 'Новый вопрос'];
    });
});

test('отправка сразу показывает вопрос в переписке и откладывает запрос к провайдеру', function (): void {
    $chat = chatWithBalance();
    Http::fake();

    Livewire::actingAs($chat->user)->test(Chats::class, ['chat' => $chat])
        ->set('draft', 'Вопрос из интерфейса')
        ->call('sendMessage')
        ->assertHasNoErrors()
        ->assertSet('draft', '')
        ->assertSet('pendingQuestion', 'Вопрос из интерфейса')
        ->assertSet('isGenerating', true)
        ->assertSee('Вопрос из интерфейса')
        ->assertSee('Модель отвечает')
        ->assertJs('$wire.generateAnswer()');

    expect(ChatMessage::query()->count())->toBe(0);

    Http::assertNothingSent();
});

test('компонент отправляет сообщение и показывает списанную сумму', function (): void {
    $chat = chatWithBalance();
    fakeCompletion(['Ответ модели']);

    Livewire::actingAs($chat->user)->test(Chats::class, ['chat' => $chat])
        ->set('draft', 'Вопрос из интерфейса')
        ->call('sendMessage')
        ->call('generateAnswer')
        ->assertHasNoErrors()
        ->assertSet('pendingQuestion', '')
        ->assertSet('isGenerating', false)
        ->assertSee('Вопрос из интерфейса')
        ->assertSee('Ответ модели')
        ->assertSee('Списано');

    expect(ChatMessage::query()->count())->toBe(2);
});

test('компонент показывает отказ по нехватке баланса и сохраняет черновик', function (): void {
    $chat = chatWithBalance(balance: 0);
    Http::fake();

    Livewire::actingAs($chat->user)->test(Chats::class, ['chat' => $chat])
        ->set('draft', 'Вопрос без денег')
        ->call('sendMessage')
        ->call('generateAnswer')
        ->assertHasErrors('draft')
        ->assertSet('draft', 'Вопрос без денег')
        ->assertSet('isGenerating', false);

    expect(ChatMessage::query()->count())->toBe(0);
});

test('кнопка остановки ставит флаг для чата', function (): void {
    $chat = chatWithBalance();

    Livewire::actingAs($chat->user)->test(Chats::class, ['chat' => $chat])
        ->call('stopGeneration');

    expect(app(ChatStopSignal::class)->isRequested($chat->getKey()))->toBeTrue();
});

test('остановка объявлена параллельным действием и не перерисовывает страницу', function (): void {
    $chat = chatWithBalance();

    $component = Livewire::actingAs($chat->user)->test(Chats::class, ['chat' => $chat]);

    // Очередь запросов живёт в браузере, и без него её не воспроизвести: проверяем
    // ответ сервера, по которому браузер решает не ставить остановку в очередь
    // за долгим `sendMessage`.
    expect($component->snapshot['memo']['async'] ?? [])->toContain('stopGeneration');

    $component->call('stopGeneration');

    expect($component->effects)->not->toHaveKey('html');
});

test('остановка не возвращает отправленный текст в поле ввода', function (): void {
    $chat = chatWithBalance();

    Livewire::actingAs($chat->user)->test(Chats::class, ['chat' => $chat])
        ->set('draft', 'Уже отправленный вопрос')
        ->call('stopGeneration')
        ->assertSet('draft', '');
});
