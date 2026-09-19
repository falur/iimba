<?php

declare(strict_types=1);

use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Payments\PaymentResource;
use App\Models\Payment;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    applyDeploymentData();
});

/**
 * Подписи пунктов меню панели по группам для текущего аккаунта.
 *
 * @return array<string, array<int, string>>
 */
function panelNavigationLabels(): array
{
    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);

    $labels = [];

    foreach ($panel->getNavigation() as $group) {
        foreach ($group->getItems() as $item) {
            $labels[(string) $group->getLabel()][] = $item->getLabel();
        }
    }

    return $labels;
}

test('раздел платежей открывается аккаунту с правом на список', function (): void {
    $payment = Payment::factory()->paid()->create(['amount' => 500_00]);

    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::PaymentsViewAny,
    );

    $this->actingAs($user);

    expect(PaymentResource::canAccess())->toBeTrue();

    $this->get(PaymentResource::getUrl('index'))->assertOk();

    Livewire::actingAs($user)
        ->test(ListPayments::class)
        ->assertCanSeeTableRecords([$payment])
        ->assertSeeText($payment->user->email)
        ->assertSeeText('500,00 ₽')
        ->assertSeeText('Оплачен')
        ->assertSeeText((string) $payment->provider_payment_id);
});

test('раздел платежей закрыт от аккаунта без права просмотра', function (): void {
    $user = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($user);

    expect(PaymentResource::canAccess())->toBeFalse();

    $this->get(PaymentResource::getUrl('index'))->assertForbidden();
});

test('раздел платежей показывает и платежи, не дошедшие до зачисления', function (): void {
    $canceled = Payment::factory()->canceled()->create();
    $pending = Payment::factory()->create();

    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::PaymentsViewAny,
    );

    Livewire::actingAs($user)
        ->test(ListPayments::class)
        ->assertCanSeeTableRecords([$canceled, $pending])
        ->filterTable('status', PaymentStatus::Canceled->value)
        ->assertCanSeeTableRecords([$canceled])
        ->assertCanNotSeeTableRecords([$pending]);
});

test('платежи ищутся по идентификатору платежа провайдера', function (): void {
    $wanted = Payment::factory()->create(['provider_payment_id' => 'provider-payment-нужный']);
    $other = Payment::factory()->create(['provider_payment_id' => 'provider-payment-другой']);

    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::PaymentsViewAny,
    );

    Livewire::actingAs($user)
        ->test(ListPayments::class)
        ->searchTable('provider-payment-нужный')
        ->assertCanSeeTableRecords([$wanted])
        ->assertCanNotSeeTableRecords([$other]);
});

test('пункт «Платежи» стоит в меню панели сразу после денежных операций', function (): void {
    $this->actingAs(administrator());

    $labels = panelNavigationLabels();

    expect($labels)->toHaveKey('')
        ->and($labels[''])->toBe(['Инфопанель', 'Денежные операции', 'Платежи', 'Записки', 'Пользователи', 'Роли']);
});

test('пункт «Платежи» скрыт от аккаунта без права на раздел', function (): void {
    $stranger = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($stranger);

    $labels = panelNavigationLabels();

    foreach ($labels as $items) {
        expect($items)->not->toContain('Платежи');
    }
});
