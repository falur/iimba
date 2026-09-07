<?php

declare(strict_types=1);

use App\Filament\Resources\BalanceOperations\Pages\ListBalanceOperations;
use App\Filament\Resources\ChatModels\Pages\ListChatModels;
use App\Filament\Resources\Chats\Pages\ListChats;
use App\Filament\Resources\ImageGenerations\Pages\ListImageGenerations;
use App\Filament\Resources\ImageModels\Pages\ListImageModels;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\RelationManagers\ImageGenerationsRelationManager;
use App\Models\User;
use Filament\Schemas\Schema;
use Livewire\Livewire;

beforeEach(function (): void {
    applyDeploymentData();
    $this->actingAs(administrator());
});

test('действия строк всех разделов представлены иконками с подсказками', function (string $pageClass): void {
    $page = Livewire::test($pageClass);

    foreach ($page->instance()->getTable()->getFlatRecordActions() as $action) {
        expect($action->isIconButton())->toBeTrue();
        expect($action->getIcon())->not->toBeEmpty();
        expect($action->getTooltip())->not->toBeEmpty();
        expect($action->getLabel())->not->toBeEmpty();
    }

    foreach ($page->instance()->getCachedHeaderActions() as $action) {
        expect($action->isIconButton())->toBeFalse();
        expect($action->isLabelHidden())->toBeFalse();
    }
})->with([
    ListBalanceOperations::class,
    ListChatModels::class,
    ListChats::class,
    ListImageGenerations::class,
    ListImageModels::class,
    ListRoles::class,
    ListUsers::class,
]);

test('просмотр связанной генерации показан иконкой', function (): void {
    $owner = User::factory()->create();
    $page = Livewire::test(ImageGenerationsRelationManager::class, [
        'ownerRecord' => $owner,
        'pageClass' => EditUser::class,
    ]);
    $action = $page->instance()->getTable()->getAction('open');

    expect($action->isIconButton())->toBeTrue();
    expect($action->getTooltip())->toBe('Открыть');
});

test('кнопки форм и подтверждения сохраняют текстовые подписи', function (): void {
    $page = Livewire::test(CreateRole::class);
    $createActions = $page->instance()->getFormActionsContentComponent()
        ->container(Schema::make($page->instance()))->getChildSchema()->getComponents();
    expect($createActions)->not->toBeEmpty();
    foreach ($createActions as $action) {
        expect($action->isIconButton())->toBeFalse();
        expect($action->isLabelHidden())->toBeFalse();
    }

    $owner = User::factory()->create();
    $edit = Livewire::test(EditUser::class, ['record' => $owner->id]);
    $editActions = $edit->instance()->getFormActionsContentComponent()
        ->container(Schema::make($edit->instance()))->getChildSchema()->getComponents();
    expect($editActions)->not->toBeEmpty();
    foreach ($editActions as $action) {
        expect($action->isIconButton())->toBeFalse();
        expect($action->isLabelHidden())->toBeFalse();
    }

    $delete = $edit->instance()->getAction('delete');
    expect($delete->isIconButton())->toBeFalse();
    expect($delete->getModalSubmitAction()->isIconButton())->toBeFalse();
    expect($delete->getModalCancelAction()->isIconButton())->toBeFalse();
});
