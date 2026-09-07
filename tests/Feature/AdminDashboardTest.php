<?php

declare(strict_types=1);

use App\Enums\BalanceOperationDirection;
use App\Enums\BalanceOperationType;
use App\Enums\ChatMessageStatus;
use App\Enums\Permission;
use App\Filament\Widgets\BalanceChart;
use App\Filament\Widgets\GenerationStats;
use App\Filament\Widgets\LatestUsers;
use App\Filament\Widgets\RegistrationsChart;
use App\Models\BalanceOperation;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ImageGeneration;
use App\Models\User;
use Filament\Widgets\FilamentInfoWidget;
use Livewire\Livewire;

beforeEach(function (): void {
    applyDeploymentData();
    $this->travelTo(now()->setDate(year: 2026, month: 9, day: 7)->setTime(hour: 12, minute: 0));
});

test('главная показывает статистику и пользователей вместо рекламы Filament', function (): void {
    $this->actingAs(administrator())->get('/admin')
        ->assertSeeLivewire(GenerationStats::class)
        ->assertSeeLivewire(RegistrationsChart::class)
        ->assertSeeLivewire(BalanceChart::class)
        ->assertSeeLivewire(LatestUsers::class)
        ->assertDontSeeLivewire(FilamentInfoWidget::class);
});

test('виджеты скрыты без прав на соответствующие разделы', function (): void {
    $user = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($user)->get('/admin')
        ->assertDontSeeLivewire(GenerationStats::class)
        ->assertDontSeeLivewire(RegistrationsChart::class)
        ->assertDontSeeLivewire(BalanceChart::class)
        ->assertDontSeeLivewire(LatestUsers::class);
});

test('таблица показывает ровно десять последних пользователей с датой регистрации', function (): void {
    $admin = administrator();
    $admin->created_at = now()->subDays(40);
    $admin->save();
    $this->actingAs($admin);
    $old = User::factory()->create(['created_at' => now()->subDays(2)]);
    $latest = User::factory()->count(10)->create(['created_at' => now()->subDay()]);

    $component = Livewire::test(LatestUsers::class)
        ->assertCanSeeTableRecords($latest->sortByDesc('id'), inOrder: true)
        ->assertCanNotSeeTableRecords([$admin, $old])
        ->assertSee('06.09.2026 12:00');

    expect($component->instance()->getTableRecords())->toHaveCount(10);
});

test('график регистраций включает границы тридцати дней и заполняет пустые дни нулями', function (): void {
    $admin = administrator();
    $admin->created_at = now()->subDays(40);
    $admin->save();
    $this->actingAs($admin);
    User::factory()->create(['created_at' => '2026-08-09 00:00:00']);
    User::factory()->count(2)->create(['created_at' => '2026-09-07 23:59:59']);
    User::factory()->create(['created_at' => '2026-08-08 23:59:59']);
    User::factory()->create(['created_at' => '2026-09-08 00:00:00']);
    $widget = Livewire::test(RegistrationsChart::class)->instance();

    $data = new ReflectionMethod(RegistrationsChart::class, 'getData')->invoke($widget);

    expect($data)->toMatchArray([
        'datasets' => [['label' => 'Регистрации', 'data' => [1, ...array_fill(start_index: 0, count: 28, value: 0), 2], 'borderColor' => '#6366f1']],
    ]);
});

test('график денег суммирует операции со знаком и исключает удержания и даты вне периода', function (): void {
    $this->actingAs(administrator());
    $user = User::factory()->create();
    BalanceOperation::factory()->for($user)->create(['amount' => 125, 'created_at' => '2026-08-09 00:00:00']);
    BalanceOperation::factory()->for($user)->charge(250)->create();
    BalanceOperation::factory()->for($user)->create(['type' => BalanceOperationType::Adjustment, 'amount' => 500]);
    BalanceOperation::factory()->for($user)->create(['type' => BalanceOperationType::Adjustment, 'direction' => BalanceOperationDirection::Minus, 'amount' => 725]);
    BalanceOperation::factory()->for($user)->activeHold(90000)->create();
    BalanceOperation::factory()->for($user)->create(['amount' => 99999, 'created_at' => '2026-08-08 23:59:59']);
    BalanceOperation::factory()->for($user)->create(['amount' => 99999, 'created_at' => '2026-09-08 00:00:00']);
    $widget = Livewire::test(BalanceChart::class)->instance();

    $data = new ReflectionMethod(BalanceChart::class, 'getData')->invoke($widget);

    expect($data)->toMatchArray(['datasets' => [
        ['label' => 'Пополнение', 'data' => ['1.25', ...array_fill(start_index: 0, count: 29, value: '0.00')], 'borderColor' => '#16a34a'],
        ['label' => 'Списание', 'data' => [...array_fill(start_index: 0, count: 29, value: '0.00'), '2.50'], 'borderColor' => '#dc2626'],
        ['label' => 'Корректировка', 'data' => [...array_fill(start_index: 0, count: 29, value: '0.00'), '-2.25'], 'borderColor' => '#d97706'],
    ]]);
});

test('активность считает запросы всех статусов и удалённые записи только за тридцать дней', function (): void {
    $this->actingAs(administrator());
    $chat = Chat::factory()->create(['created_at' => '2026-08-09 00:00:00']);
    $chat->delete();
    Chat::factory()->create(['created_at' => '2026-08-08 23:59:59']);
    ChatMessage::factory()->for($chat)->count(2)->status(ChatMessageStatus::Completed)->create();
    ChatMessage::factory()->for($chat)->status(ChatMessageStatus::Failed)->create();
    ChatMessage::factory()->for($chat)->create();
    ChatMessage::factory()->for($chat)->status(ChatMessageStatus::Completed)->create(['created_at' => '2026-09-08 00:00:00']);
    $image = ImageGeneration::factory()->succeeded()->create();
    $image->delete();
    ImageGeneration::factory()->failed()->create();
    ImageGeneration::factory()->create(['created_at' => '2026-08-08 23:59:59']);
    ImageGeneration::factory()->create(['created_at' => '2026-09-08 00:00:00']);

    Livewire::test(GenerationStats::class)->assertSeeInOrder(['Генерации изображений', '2', 'Ответы моделей в чатах', '3', 'Новые чаты', '1']);
});

test('доступ только к чатам не раскрывает статистику изображений', function (): void {
    $user = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess, Permission::ChatsViewAny);
    $this->actingAs($user);

    Livewire::test(GenerationStats::class)
        ->assertSee('Ответы моделей в чатах')
        ->assertDontSee('Генерации изображений');
});
