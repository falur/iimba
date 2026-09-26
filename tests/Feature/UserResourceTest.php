<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\RelationManagers\GalleryImagesRelationManager;
use App\Filament\Resources\Users\UserResource;
use App\Livewire\Auth\Login;
use App\Models\LoginCode;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    applyDeploymentData();
});

test('раздел виден администратору и открывается', function (): void {
    $this->actingAs(administrator())
        ->get(UserResource::getUrl('index'))
        ->assertOk();

    expect(UserResource::canAccess())->toBeTrue();
});

test('раздел скрыт от аккаунта без права просмотра', function (): void {
    $user = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($user);

    expect(UserResource::canAccess())->toBeFalse();

    $this->get(UserResource::getUrl('index'))->assertForbidden();
});

test('аккаунт с одним правом просмотра видит список, но не создаёт и не меняет', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
        Permission::UsersView,
    );
    $account = User::factory()->create();

    $this->actingAs($user)->get(UserResource::getUrl('index'))->assertOk();

    Livewire::test(ListUsers::class)
        ->assertActionHidden('create')
        ->assertTableActionHidden('edit', $account)
        ->assertTableActionHidden('delete', $account)
        ->assertTableActionHidden('block', $account);

    $this->get(UserResource::getUrl('create'))->assertForbidden();
});

test('список ищет по адресу и имени', function (): void {
    $this->actingAs(administrator());

    $found = User::factory()->create(['email' => 'найдётся@iimba.local', 'name' => 'Пётр']);
    $other = User::factory()->create(['email' => 'other@iimba.local', 'name' => 'Иван']);

    Livewire::test(ListUsers::class)
        ->searchTable('найдётся@iimba.local')
        ->assertCanSeeTableRecords([$found])
        ->assertCanNotSeeTableRecords([$other])
        ->searchTable('Иван')
        ->assertCanSeeTableRecords([$other])
        ->assertCanNotSeeTableRecords([$found]);
});

test('администратор создаёт пользователя с адресом и ролью', function (): void {
    $this->actingAs(administrator());
    $role = Role::factory()->create(['name' => 'Поддержка']);

    Livewire::test(CreateUser::class)
        ->fillForm([
            'email' => 'new@iimba.local',
            'name' => 'Новый',
            'roles' => [$role->getKey()],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = User::query()->where('email', 'new@iimba.local')->firstOrFail();

    expect($created->name)->toBe('Новый')
        ->and($created->hasRole('Поддержка'))->toBeTrue()
        ->and($created->password)->toBeNull();
});

test('заполненное поле пароля меняет пароль, пустое оставляет прежний', function (): void {
    $this->actingAs(administrator());
    $account = User::factory()->withPassword('старый')->create();
    $originalHash = $account->password;

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->fillForm(['name' => 'Без смены пароля'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($account->refresh()->password)->toBe($originalHash);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->fillForm(['password' => 'новый-пароль'])
        ->call('save')
        ->assertHasNoFormErrors();

    $account->refresh();

    expect($account->password)->not->toBe($originalHash)
        ->and(Hash::check('новый-пароль', (string) $account->password))->toBeTrue();
});

test('администратор меняет имя и адрес пользователя', function (): void {
    $this->actingAs(administrator());
    $account = User::factory()->create();

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->fillForm(['email' => 'changed@iimba.local', 'name' => 'Изменённое'])
        ->call('save')
        ->assertHasNoFormErrors();

    $account->refresh();

    expect($account->email)->toBe('changed@iimba.local')
        ->and($account->name)->toBe('Изменённое');
});

test('снятие пароля закрывает вход в панель по паролю', function (): void {
    $this->actingAs(administrator());
    $account = givePermissions(
        User::factory()->withPassword('пароль-администратора')->create(),
        Permission::AdminAccess,
    );

    expect($account->hasPermissionTo(Permission::AdminAccess->value, Permission::GUARD))->toBeTrue()
        ->and(Auth::validate(['email' => $account->email, 'password' => 'пароль-администратора']))->toBeTrue();

    Livewire::test(ListUsers::class)
        ->callTableAction('clearPassword', $account);

    $account->refresh();

    expect($account->password)->toBeNull()
        ->and(Auth::validate(['email' => $account->email, 'password' => 'пароль-администратора']))->toBeFalse();
});

test('действие снятия пароля не показывается аккаунту без пароля', function (): void {
    $this->actingAs(administrator());
    $account = User::factory()->create();

    Livewire::test(ListUsers::class)
        ->assertTableActionHidden('clearPassword', $account);
});

test('администратор блокирует и разблокирует аккаунт', function (): void {
    $this->actingAs(administrator());
    $account = User::factory()->create();

    Livewire::test(ListUsers::class)
        ->assertTableActionVisible('block', $account)
        ->assertTableActionHidden('unblock', $account)
        ->callTableAction('block', $account);

    expect($account->refresh()->isBlocked())->toBeTrue();

    Livewire::test(ListUsers::class)
        ->assertTableActionVisible('unblock', $account)
        ->assertTableActionHidden('block', $account)
        ->callTableAction('unblock', $account);

    expect($account->refresh()->isBlocked())->toBeFalse();
});

test('последний администратор не видит действия блокировки на себе', function (): void {
    $administrator = administrator();

    $this->actingAs($administrator);

    Livewire::test(ListUsers::class)
        ->assertTableActionHidden('block', $administrator);
});

test('последний администратор не снимает системную роль с себя', function (): void {
    $administrator = administrator();

    $this->actingAs($administrator);

    Livewire::test(EditUser::class, ['record' => $administrator->getKey()])
        ->fillForm(['roles' => []])
        ->call('save')
        ->assertHasFormErrors(['roles']);

    expect($administrator->refresh()->isAdministrator())->toBeTrue();
});

test('не последний администратор снимает системную роль с себя', function (): void {
    $administrator = administrator();
    $second = User::factory()->create();
    $second->assignRole(Role::ADMINISTRATOR_ID);

    $this->actingAs($administrator->refresh());

    Livewire::test(EditUser::class, ['record' => $administrator->getKey()])
        ->fillForm(['roles' => []])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($administrator->refresh()->isAdministrator())->toBeFalse();
});

test('удаление аккаунта доступно по праву', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
        Permission::UsersDelete,
    );
    $account = User::factory()->create();

    $this->actingAs($user);

    Livewire::test(ListUsers::class)
        ->assertTableActionVisible('delete', $account)
        ->callTableAction('delete', $account);

    expect(User::query()->whereKey($account->getKey())->exists())->toBeFalse();
});

test('без права удаления действие недоступно', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
        Permission::UsersUpdate,
    );
    $account = User::factory()->create();

    $this->actingAs($user);

    Livewire::test(ListUsers::class)
        ->assertTableActionHidden('delete', $account)
        ->assertTableActionVisible('block', $account);
});

test('пункт меню скрыт от аккаунта без права на раздел', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::RolesViewAny,
    );

    $this->actingAs($user)
        ->get('/admin')
        ->assertOk()
        ->assertSeeText('Роли')
        ->assertDontSeeText('Пользователи');
});

test('администратор видит оба пункта меню', function (): void {
    $this->actingAs(administrator())
        ->get('/admin')
        ->assertOk()
        ->assertSeeText('Пользователи')
        ->assertSeeText('Роли');
});

test('список пользователей показывает цветные замки и действия иконками', function (): void {
    $this->actingAs(administrator());
    $active = User::factory()->withPassword()->create();
    $blocked = User::factory()->create(['blocked_at' => now()]);
    $page = Livewire::test(ListUsers::class);
    $column = $page->instance()->getTable()->getColumn('blocked_at');
    $column->record($active);
    expect($column->getIcon($column->getState()))->toBe('heroicon-o-lock-open');
    expect($column->getColor($column->getState()))->toBe('success');
    $column->record($blocked);
    expect($column->getIcon($column->getState()))->toBe('heroicon-o-lock-closed');
    expect($column->getColor($column->getState()))->toBe('danger');

    foreach (['edit', 'block', 'unblock', 'clearPassword', 'delete'] as $action) {
        expect($page->instance()->getTable()->getAction($action)->isIconButton())->toBeTrue();
    }
});

test('администратор выдаёт постоянный код, видит его в карточке и перевыпускает', function (): void {
    $this->actingAs(administrator());
    $account = User::factory()->create(['email' => 'проверяющий@iimba.local']);

    $page = Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->assertActionVisible('issuePermanentLoginCode')
        ->assertActionHidden('revokePermanentLoginCode')
        ->callAction('issuePermanentLoginCode');

    $account->refresh();
    $issued = (string) $account->permanent_login_code;

    expect($issued)->toMatch('/^\d{6}$/')
        ->and($account->canLoginWithPermanentCode())->toBeTrue()
        ->and($page->instance()->form->getRawState()['permanent_login_code'] ?? null)->toBe($issued);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->assertActionVisible('revokePermanentLoginCode')
        ->callAction('issuePermanentLoginCode');

    $account->refresh();

    expect($account->permanent_login_code)->not->toBe($issued)
        ->and($account->canLoginWithPermanentCode())->toBeTrue();
});

test('выдача постоянного кода отменяет действующий одноразовый код адреса', function (): void {
    $this->actingAs(administrator());
    $account = User::factory()->create(['email' => 'проверяющий@iimba.local']);
    LoginCode::factory()->withCode('123456')->create(['email' => 'проверяющий@iimba.local']);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->callAction('issuePermanentLoginCode');

    expect(LoginCode::query()->where('email', 'проверяющий@iimba.local')->count())->toBe(0);
});

test('отзыв постоянного кода возвращает аккаунт к обычному входу', function (): void {
    $this->actingAs(administrator());
    $account = User::factory()->withPermanentLoginCode()->create();

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->callAction('revokePermanentLoginCode');

    $account->refresh();

    expect($account->permanent_login_code)->toBeNull()
        ->and($account->permanent_login_code_enabled)->toBeFalse()
        ->and($account->canLoginWithPermanentCode())->toBeFalse();
});

test('поле постоянного кода видно только у аккаунта с разрешённым входом', function (): void {
    $this->actingAs(administrator());
    $regular = User::factory()->create();
    $reviewer = User::factory()->withPermanentLoginCode()->create();

    Livewire::test(EditUser::class, ['record' => $regular->getKey()])
        ->assertDontSee('Постоянный код входа');

    Livewire::test(EditUser::class, ['record' => $reviewer->getKey()])
        ->assertSee('Постоянный код входа')
        ->assertSet('data.permanent_login_code', '246810');
});

test('без права изменения карточка с действиями постоянного кода недоступна', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
        Permission::UsersView,
    );
    $account = User::factory()->withPermanentLoginCode()->create();

    $this->actingAs($user)
        ->get(UserResource::getUrl('edit', ['record' => $account]))
        ->assertForbidden();
});

test('путь «создать аккаунт, выдать код, войти» проходится через интерфейс', function (): void {
    Mail::fake();

    $admin = administrator();
    $this->actingAs($admin);

    Livewire::test(CreateUser::class)
        ->fillForm(['email' => 'проверяющий@iimba.local'])
        ->call('create')
        ->assertHasNoFormErrors();

    $account = User::query()->where('email', 'проверяющий@iimba.local')->firstOrFail();

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->callAction('issuePermanentLoginCode');

    $issued = (string) $account->refresh()->permanent_login_code;

    Auth::logout();

    Livewire::test(Login::class)
        ->set('email', 'проверяющий@iimba.local')
        ->call('requestCode')
        ->set('code', $issued)
        ->call('verifyCode')
        ->assertRedirect(route('profile'));

    $this->assertAuthenticatedAs($account->fresh());
    Mail::assertNothingQueued();

    $this->actingAs($admin);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->callAction('issuePermanentLoginCode');

    Auth::logout();

    Livewire::test(Login::class)
        ->set('email', 'проверяющий@iimba.local')
        ->call('requestCode')
        ->set('code', $issued)
        ->call('verifyCode')
        ->assertNoRedirect();

    $this->assertGuest();

    $this->actingAs($admin);

    Livewire::test(EditUser::class, ['record' => $account->getKey()])
        ->callAction('revokePermanentLoginCode');

    Auth::logout();

    $this->travel(61)->seconds();

    Livewire::test(Login::class)
        ->set('email', 'проверяющий@iimba.local')
        ->call('requestCode')
        ->assertHasNoErrors();

    Mail::assertQueuedCount(1);
});

test('вкладка галереи видна обладателю права и показывает картинки этого пользователя', function (): void {
    Storage::fake('s3');
    Queue::fake();

    $admin = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
        Permission::UsersView,
        Permission::UsersViewGallery,
    );

    $account = User::factory()->create();
    $stranger = User::factory()->create();

    $account->addMedia(UploadedFile::fake()->image('своя.jpg', width: 40, height: 30))
        ->usingName('своя')
        ->usingFileName('своя.jpg')
        ->toMediaCollection(User::GALLERY_COLLECTION);

    $stranger->addMedia(UploadedFile::fake()->image('чужая.jpg', width: 40, height: 30))
        ->usingName('чужая')
        ->usingFileName('чужая.jpg')
        ->toMediaCollection(User::GALLERY_COLLECTION);

    $this->actingAs($admin);

    expect(GalleryImagesRelationManager::canViewForRecord($account, EditUser::class))->toBeTrue();

    Livewire::test(GalleryImagesRelationManager::class, [
        'ownerRecord' => $account,
        'pageClass' => EditUser::class,
    ])
        ->assertCanSeeTableRecords($account->getMedia(User::GALLERY_COLLECTION))
        ->assertCanNotSeeTableRecords($stranger->getMedia(User::GALLERY_COLLECTION))
        ->assertTableActionVisible('open', $account->getMedia(User::GALLERY_COLLECTION)->first());
});

test('вкладка галереи скрыта от аккаунта без права на неё', function (): void {
    $admin = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::UsersViewAny,
        Permission::UsersView,
    );

    $account = User::factory()->create();

    $this->actingAs($admin);

    expect(GalleryImagesRelationManager::canViewForRecord($account, EditUser::class))->toBeFalse();
});

test('вкладка галереи ничего не меняет за пользователя', function (): void {
    Storage::fake('s3');
    Queue::fake();

    $account = User::factory()->create();
    $account->addMedia(UploadedFile::fake()->image('кадр.jpg', width: 40, height: 30))
        ->usingName('кадр')
        ->usingFileName('кадр.jpg')
        ->toMediaCollection(User::GALLERY_COLLECTION);

    $this->actingAs(administrator());

    Livewire::test(GalleryImagesRelationManager::class, [
        'ownerRecord' => $account,
        'pageClass' => EditUser::class,
    ])
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist('attach')
        ->assertTableActionDoesNotExist('edit')
        ->assertTableActionDoesNotExist('delete');
});
