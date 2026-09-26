<?php

declare(strict_types=1);

use App\Enums\ModelProviderStatus;
use App\Livewire\Chat\Chats;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatModel;
use App\Models\User;
use App\Support\ChatPricing;
use App\Support\Money;
use Livewire\Livewire;

test('пользователь видит только свои чаты, свежие сверху', function (): void {
    $user = User::factory()->create();
    $chatModel = ChatModel::factory()->create();

    $old = Chat::factory()->lastMessageAt('2026-09-01 10:00:00')->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => $chatModel->getKey(),
        'title' => 'Старый чат',
    ]);
    $fresh = Chat::factory()->lastMessageAt('2026-09-05 10:00:00')->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => $chatModel->getKey(),
        'title' => 'Свежий чат',
    ]);
    $foreign = Chat::factory()->create([
        'chat_model_id' => $chatModel->getKey(),
        'title' => 'Чужой чат',
    ]);

    $component = Livewire::actingAs($user)->test(Chats::class);

    expect($component->instance()->chats()->pluck('id')->all())
        ->toBe([$fresh->getKey(), $old->getKey()]);

    $component->assertSee('Последние чаты')
        ->assertSee('Свежий чат')
        ->assertSee('Старый чат')
        ->assertDontSee('Чужой чат');
});

test('чужой чат не открывается', function (): void {
    $user = User::factory()->create();
    $foreign = Chat::factory()->create(['chat_model_id' => ChatModel::factory()->create()->getKey()]);

    $this->actingAs($user);

    // Раздел отложен, поэтому владельца проверяет маршрут: отказ из догрузки
    // пришёл бы уже пустым скелетоном, а не страницей «не найдено».
    $this->get(route('chats.show', ['chat' => $foreign->getKey()]))
        ->assertNotFound()
        ->assertDontSee('Страница загружается');
});

test('создание чата открывает выбор доступных моделей с ценами за 1000 токенов', function (): void {
    $user = User::factory()->create();

    $available = ChatModel::factory()->create([
        'provider_name' => 'Доступная модель',
        'input_price_per_million_tokens' => 3_000_000,
        'output_price_per_million_tokens' => 15_000_000,
        'markup_percent' => 100,
    ]);
    ChatModel::factory()->inactive()->create(['provider_name' => 'Выключенная модель']);
    ChatModel::factory()->providerStatus(ModelProviderStatus::Missing)->create(['provider_name' => 'Пропавшая модель']);
    ChatModel::factory()->unlisted()->create(['provider_name' => 'Снятая с перечня модель']);

    Livewire::actingAs($user)->test(Chats::class)
        ->call('openCreation')
        ->assertSee('Доступная модель')
        ->assertDontSee('Выключенная модель')
        ->assertDontSee('Пропавшая модель')
        ->assertDontSee('Снятая с перечня модель')
        ->assertSee(Money::format(ChatPricing::pricePer1000Tokens(3_000_000, 100)))
        ->assertSee(Money::format(ChatPricing::pricePer1000Tokens(15_000_000, 100)));
});

test('созданный чат открывается и получает предварительное название', function (): void {
    $user = User::factory()->create();
    $chatModel = ChatModel::factory()->create();

    Livewire::actingAs($user)->test(Chats::class)
        ->set('newChatModelId', $chatModel->getKey())
        ->call('createChat')
        ->assertRedirect();

    $chat = Chat::query()->where('user_id', $user->getKey())->firstOrFail();

    expect($chat->title)->toBe('Новый чат')
        ->and($chat->chat_model_id)->toBe($chatModel->getKey())
        ->and($chat->context_depth)->toBe(Chat::DEFAULT_CONTEXT_DEPTH)
        ->and($chat->hasAutomaticTitle())->toBeTrue();
});

test('чат не создаётся на недоступной модели', function (): void {
    $user = User::factory()->create();
    $inactive = ChatModel::factory()->inactive()->create();

    Livewire::actingAs($user)->test(Chats::class)
        ->set('newChatModelId', $inactive->getKey())
        ->call('createChat')
        ->assertHasErrors('newChatModelId');

    expect(Chat::query()->count())->toBe(0);
});

test('переименование отключает автоматическое название', function (): void {
    $user = User::factory()->create();
    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => ChatModel::factory()->create()->getKey(),
    ]);

    Livewire::actingAs($user)->test(Chats::class, ['chat' => $chat])
        ->call('openRenaming')
        ->set('title', 'Разговор о погоде')
        ->call('renameChat')
        ->assertHasNoErrors();

    $chat->refresh();

    expect($chat->title)->toBe('Разговор о погоде')
        ->and($chat->hasAutomaticTitle())->toBeFalse();
});

test('пустое название не сохраняется', function (): void {
    $user = User::factory()->create();
    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => ChatModel::factory()->create()->getKey(),
        'title' => 'Прежнее название',
    ]);

    Livewire::actingAs($user)->test(Chats::class, ['chat' => $chat])
        ->set('title', '')
        ->call('renameChat')
        ->assertHasErrors('title');

    expect($chat->refresh()->title)->toBe('Прежнее название');
});

test('смена модели и глубины контекста сохраняется', function (): void {
    $user = User::factory()->create();
    $current = ChatModel::factory()->create();
    $another = ChatModel::factory()->create();

    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => $current->getKey(),
    ]);

    Livewire::actingAs($user)->test(Chats::class, ['chat' => $chat])
        ->call('openSettings')
        ->set('settingsChatModelId', $another->getKey())
        ->set('settingsContextDepth', 0)
        ->call('saveSettings')
        ->assertHasNoErrors();

    $chat->refresh();

    expect($chat->chat_model_id)->toBe($another->getKey())
        ->and($chat->context_depth)->toBe(0);
});

test('глубина контекста принимает границы 0 и 20 и отвергает выход за них', function (): void {
    $user = User::factory()->create();
    $chatModel = ChatModel::factory()->create();
    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => $chatModel->getKey(),
    ]);

    $component = Livewire::actingAs($user)->test(Chats::class, ['chat' => $chat]);

    $component->set('settingsChatModelId', $chatModel->getKey())
        ->set('settingsContextDepth', 20)
        ->call('saveSettings')
        ->assertHasNoErrors();

    expect($chat->refresh()->context_depth)->toBe(20);

    $component->set('settingsContextDepth', 21)
        ->call('saveSettings')
        ->assertHasErrors('settingsContextDepth');

    $component->set('settingsContextDepth', -1)
        ->call('saveSettings')
        ->assertHasErrors('settingsContextDepth');

    expect($chat->refresh()->context_depth)->toBe(20);
});

test('на недоступную модель чат не переключается', function (): void {
    $user = User::factory()->create();
    $current = ChatModel::factory()->create();
    $unavailable = ChatModel::factory()->providerStatus(ModelProviderStatus::Deprecated)->create();

    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => $current->getKey(),
    ]);

    Livewire::actingAs($user)->test(Chats::class, ['chat' => $chat])
        ->set('settingsChatModelId', $unavailable->getKey())
        ->set('settingsContextDepth', 5)
        ->call('saveSettings')
        ->assertHasErrors('settingsChatModelId');

    expect($chat->refresh()->chat_model_id)->toBe($current->getKey());
});

test('удаление скрывает чат из списка, но сохраняет его и сообщения', function (): void {
    $user = User::factory()->create();
    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => ChatModel::factory()->create()->getKey(),
    ]);
    ChatMessage::factory()->create(['chat_id' => $chat->getKey()]);

    Livewire::actingAs($user)->test(Chats::class, ['chat' => $chat])
        ->call('deleteChat')
        ->assertRedirect(route('chats.index'));

    expect(Chat::query()->count())->toBe(0)
        ->and(Chat::withTrashed()->count())->toBe(1)
        ->and(ChatMessage::query()->count())->toBe(1);

    // Удалённого чата не находит уже привязка модели маршрута, поэтому отказ
    // приходит первым ответом, а не догрузкой: до заглушки дело не доходит.
    $this->actingAs($user)
        ->get(route('chats.show', ['chat' => $chat->getKey()]))
        ->assertNotFound();
});

test('переписка на недоступной модели читается, но отправка закрыта', function (): void {
    $user = User::factory()->create();
    $unavailable = ChatModel::factory()->providerStatus(ModelProviderStatus::Missing)->create();

    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => $unavailable->getKey(),
    ]);
    ChatMessage::factory()->create([
        'chat_id' => $chat->getKey(),
        'content' => 'Сохранённое сообщение',
    ]);

    $component = Livewire::actingAs($user)->test(Chats::class, ['chat' => $chat]);

    expect($component->instance()->canSendMessages())->toBeFalse();

    $component->assertSee('Сохранённое сообщение')
        ->assertSee('Модель недоступна');
});

test('в кабинете есть ссылка на раздел чатов', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('app'))
        ->assertOk()
        ->assertSee(route('chats.index'));
});

test('гость в раздел чатов не попадает', function (): void {
    $this->get(route('chats.index'))->assertRedirect(route('login'));
});

test('переписка экранирует HTML в названии и сообщениях', function (): void {
    $user = User::factory()->create();
    $unsafe = '<script>alert("chat")</script>';
    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => ChatModel::factory()->create()->getKey(),
        'title' => $unsafe,
    ]);
    ChatMessage::factory()->create([
        'chat_id' => $chat->getKey(),
        'content' => $unsafe,
    ]);

    $this->actingAs($user);

    $page = deferredPageHtml(route('chats.show', ['chat' => $chat->getKey()]));

    expect($page)->toContain(e($unsafe))->not->toContain($unsafe);
});

test('ответ модели форматирует Markdown и блокирует исполняемый HTML и опасные ссылки', function (): void {
    $user = User::factory()->create();
    $model = ChatModel::factory()->create();
    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => $model->getKey(),
    ]);
    ChatMessage::factory()->assistant($model->getKey())->create([
        'chat_id' => $chat->getKey(),
        'content' => "### Ответ\n\n**Выделение**\n\n<script>alert(1)</script>\n\n[Ссылка](javascript:alert(1))",
    ]);

    $this->actingAs($user);

    $page = deferredPageHtml(route('chats.show', ['chat' => $chat->getKey()]));

    expect($page)
        ->toContain('<h3>Ответ</h3>')
        ->toContain('<strong>Выделение</strong>')
        ->toContain(e('<script>alert(1)</script>'))
        ->not->toContain('<script>alert(1)</script>')
        ->not->toContain('href="javascript:');
});

test('контекст из шапки сохраняется без смены модели и потери черновика', function (int $depth): void {
    $user = User::factory()->create();
    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => ChatModel::factory()->inactive()->create()->getKey(),
    ]);
    $another = ChatModel::factory()->create();

    Livewire::actingAs($user)->test(Chats::class, ['chat' => $chat])
        ->set('draft', 'Мой черновик')
        ->set('settingsChatModelId', $another->getKey())
        ->set('settingsContextDepth', $depth)
        ->call('saveContextDepth')
        ->assertHasNoErrors()
        ->assertSet('draft', 'Мой черновик');

    $this->assertDatabaseHas('chats', [
        'id' => $chat->getKey(),
        'chat_model_id' => $chat->chat_model_id,
        'context_depth' => $depth,
    ]);
})->with([0, 20]);

test('контекст из шапки не сохраняет значение вне допустимого диапазона', function (int $depth): void {
    $user = User::factory()->create();
    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => ChatModel::factory()->create()->getKey(),
    ]);

    Livewire::actingAs($user)->test(Chats::class, ['chat' => $chat])
        ->set('settingsContextDepth', $depth)
        ->call('saveContextDepth')
        ->assertHasErrors('settingsContextDepth');

    expect($chat->refresh()->context_depth)->toBe(Chat::DEFAULT_CONTEXT_DEPTH);
})->with([-1, 21]);

test('контекст из шапки не меняет чужой чат при подмене идентификатора', function (): void {
    $user = User::factory()->create();
    $foreign = Chat::factory()->create([
        'chat_model_id' => ChatModel::factory()->create()->getKey(),
    ]);

    Livewire::actingAs($user)->test(Chats::class)
        ->set('chatId', $foreign->getKey())
        ->set('settingsContextDepth', 0)
        ->call('saveContextDepth')
        ->assertNotFound();

    expect($foreign->refresh()->context_depth)->toBe(Chat::DEFAULT_CONTEXT_DEPTH);
});

test('полноэкранный редактор сохраняет черновик при сворачивании и закрывается после отправки', function (): void {
    $user = User::factory()->create();
    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => ChatModel::factory()->create()->getKey(),
    ]);

    Livewire::actingAs($user)->test(Chats::class, ['chat' => $chat])
        ->set('showComposer', true)
        ->call('sendMessage')
        ->assertHasErrors('draft')
        ->assertSet('showComposer', true)
        ->set('draft', "Первая строка\nВторая строка")
        ->set('showComposer', false)
        ->assertSet('draft', "Первая строка\nВторая строка")
        ->set('showComposer', true)
        ->call('sendMessage')
        ->assertHasNoErrors()
        ->assertSet('showComposer', false)
        ->assertSet('pendingQuestion', "Первая строка\nВторая строка")
        ->assertSet('draft', '');
});

test('пустой диалог скрывает последние чаты и показывает контекст рядом с моделью', function (): void {
    $user = User::factory()->create();
    $chat = Chat::factory()->create([
        'user_id' => $user->getKey(),
        'chat_model_id' => ChatModel::factory()->create()->getKey(),
        'context_depth' => 5,
    ]);

    Livewire::actingAs($user)->test(Chats::class, ['chat' => $chat])
        ->assertDontSee('Последние чаты')
        ->assertSee('Контекст: 5')
        ->assertDontSeeHtml('id="header-context-depth"')
        ->call('openSettings')
        ->assertSet('showSettings', true)
        ->assertSet('settingsContextDepth', 5);
});
