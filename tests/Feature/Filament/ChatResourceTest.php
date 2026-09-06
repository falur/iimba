<?php

declare(strict_types=1);

use App\Enums\BalanceOperationType;
use App\Enums\ChatMessageStatus;
use App\Enums\Permission;
use App\Filament\Resources\Chats\ChatResource;
use App\Filament\Resources\Chats\Pages\ListChats;
use App\Models\BalanceOperation;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatModel;
use App\Models\User;
use App\Support\Money;
use Livewire\Livewire;

beforeEach(function (): void {
    applyDeploymentData();
});

test('раздел чатов открывается администратору', function (): void {
    $this->actingAs(administrator())
        ->get(ChatResource::getUrl('index'))
        ->assertOk();

    expect(ChatResource::canAccess())->toBeTrue();
});

test('раздел чатов закрыт от аккаунта без права просмотра', function (): void {
    $user = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($user);

    expect(ChatResource::canAccess())->toBeFalse();

    $this->get(ChatResource::getUrl('index'))->assertForbidden();
});

test('карточка чата закрыта от аккаунта без права на карточку', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::ChatsViewAny,
    );
    $chat = Chat::factory()->create(['chat_model_id' => ChatModel::factory()->create()->getKey()]);

    $this->actingAs($user);

    expect($user->can('view', $chat))->toBeFalse();

    $this->get(ChatResource::getUrl('view', ['record' => $chat->getKey()]))->assertForbidden();
});

test('изменение чатов и отправка от имени пользователя недоступны', function (): void {
    $administrator = administrator();
    $chat = Chat::factory()->create(['chat_model_id' => ChatModel::factory()->create()->getKey()]);

    $this->actingAs($administrator);

    expect($administrator->can('create', Chat::class))->toBeFalse()
        ->and($administrator->can('update', $chat))->toBeFalse()
        ->and($administrator->can('delete', $chat))->toBeFalse()
        ->and(array_keys(ChatResource::getPages()))->toBe(['index', 'view']);
});

test('список фильтруется по пользователю, модели и периоду', function (): void {
    $this->actingAs(administrator());

    $owner = User::factory()->create();
    $chatModel = ChatModel::factory()->create();
    $anotherModel = ChatModel::factory()->create();

    $chat = Chat::factory()->lastMessageAt('2026-09-05 10:00:00')->create([
        'user_id' => $owner->getKey(),
        'chat_model_id' => $chatModel->getKey(),
    ]);
    $foreign = Chat::factory()->create(['chat_model_id' => $chatModel->getKey()]);
    $onAnotherModel = Chat::factory()->create([
        'user_id' => $owner->getKey(),
        'chat_model_id' => $anotherModel->getKey(),
    ]);
    $old = Chat::factory()->create([
        'user_id' => $owner->getKey(),
        'chat_model_id' => $chatModel->getKey(),
        'created_at' => now()->subMonth(),
    ]);

    Livewire::test(ListChats::class)
        ->filterTable('user_id', $owner->getKey())
        ->assertCanSeeTableRecords([$chat, $onAnotherModel, $old])
        ->assertCanNotSeeTableRecords([$foreign])
        ->filterTable('chat_model_id', $chatModel->getKey())
        ->assertCanSeeTableRecords([$chat, $old])
        ->assertCanNotSeeTableRecords([$onAnotherModel]);

    Livewire::test(ListChats::class)
        ->filterTable('period', ['from' => now()->subWeek()->toDateString()])
        ->assertCanSeeTableRecords([$chat, $foreign])
        ->assertCanNotSeeTableRecords([$old]);
});

test('список фильтруется по статусу последнего ответа', function (): void {
    $this->actingAs(administrator());

    $chatModel = ChatModel::factory()->create();

    $completed = Chat::factory()->create(['chat_model_id' => $chatModel->getKey()]);
    ChatMessage::factory()->status(ChatMessageStatus::Failed, 'Прерванный')->create(['chat_id' => $completed->getKey()]);
    ChatMessage::factory()->assistant($chatModel->getKey())->create(['chat_id' => $completed->getKey()]);

    $failed = Chat::factory()->create(['chat_model_id' => $chatModel->getKey()]);
    ChatMessage::factory()->assistant($chatModel->getKey())->create(['chat_id' => $failed->getKey()]);
    ChatMessage::factory()->status(ChatMessageStatus::Failed, '')->create(['chat_id' => $failed->getKey()]);

    Livewire::test(ListChats::class)
        ->filterTable('last_answer_status', ChatMessageStatus::Failed->value)
        ->assertCanSeeTableRecords([$failed])
        ->assertCanNotSeeTableRecords([$completed]);
});

test('удалённый пользователем чат остаётся виден администратору', function (): void {
    $this->actingAs(administrator());

    $chat = Chat::factory()->create(['chat_model_id' => ChatModel::factory()->create()->getKey()]);
    $chat->delete();

    Livewire::test(ListChats::class)
        ->assertCanSeeTableRecords([$chat]);

    $this->get(ChatResource::getUrl('view', ['record' => $chat->getKey()]))->assertOk();
});

test('карточка чата показывает переписку с моделью, стоимостью и ссылкой на списание', function (): void {
    $this->actingAs(administrator());

    $owner = User::factory()->create();
    $chatModel = ChatModel::factory()->create(['model_code' => 'anthropic/claude-opus-5']);
    $chat = Chat::factory()->create([
        'user_id' => $owner->getKey(),
        'chat_model_id' => $chatModel->getKey(),
        'title' => 'Разговор о Сибири',
    ]);

    ChatMessage::factory()->create([
        'chat_id' => $chat->getKey(),
        'content' => 'Вопрос пользователя',
    ]);

    $answer = ChatMessage::factory()->assistant($chatModel->getKey(), 12_00)->create([
        'chat_id' => $chat->getKey(),
        'content' => 'Ответ модели',
    ]);

    BalanceOperation::factory()->charge(12_00, 6_00)->create([
        'user_id' => $owner->getKey(),
        'subject_type' => $answer->getMorphClass(),
        'subject_id' => $answer->getKey(),
    ]);

    $this->get(ChatResource::getUrl('view', ['record' => $chat->getKey()]))
        ->assertOk()
        ->assertSee('Разговор о Сибири')
        ->assertSee('Вопрос пользователя')
        ->assertSee('Ответ модели')
        ->assertSee('anthropic/claude-opus-5')
        ->assertSee(Money::format(12_00))
        ->assertSee(Money::format(6_00))
        ->assertSee('Открыть в журнале');

    expect(BalanceOperation::query()->where('type', BalanceOperationType::Charge)->count())->toBe(1);
});

test('пункт меню чатов скрыт от аккаунта без права на раздел', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::RolesViewAny,
    );

    $this->actingAs($user)
        ->get('/admin')
        ->assertOk()
        ->assertDontSeeText('Чаты');
});
