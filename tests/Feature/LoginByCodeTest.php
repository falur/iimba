<?php

declare(strict_types=1);

use App\Livewire\Auth\Login;
use App\Mail\LoginCodeMail;
use App\Models\LoginCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function (): void {
    Mail::fake();
    RateLimiter::clear('login-code:email:'.sha1('человек@iimba.local'));
});

/**
 * Достать код из письма, поставленного в очередь.
 */
function queuedCode(): string
{
    $code = null;

    Mail::assertQueued(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code): bool {
        $code = $mail->code;

        return true;
    });

    return (string) $code;
}

test('запрос кода на новый и на существующий адрес даёт одинаковый ответ', function (): void {
    User::factory()->create(['email' => 'known@iimba.local']);

    $new = Livewire::test(Login::class)
        ->set('email', 'unknown@iimba.local')
        ->call('requestCode')
        ->assertHasNoErrors()
        ->assertSet('step', Login::STEP_CODE);

    $known = Livewire::test(Login::class)
        ->set('email', 'known@iimba.local')
        ->call('requestCode')
        ->assertHasNoErrors()
        ->assertSet('step', Login::STEP_CODE);

    expect($new->get('notice'))->toBe($known->get('notice'));

    Mail::assertQueuedCount(2);
    expect(LoginCode::query()->count())->toBe(2);
});

test('некорректный адрес не создаёт кода', function (): void {
    Livewire::test(Login::class)
        ->set('email', 'не-адрес')
        ->call('requestCode')
        ->assertHasErrors(['email'])
        ->assertSet('step', Login::STEP_EMAIL);

    Mail::assertNothingQueued();
    expect(LoginCode::query()->count())->toBe(0);
});

test('повторный запрос раньше 60 секунд письмо не ставит', function (): void {
    $component = Livewire::test(Login::class)
        ->set('email', 'человек@iimba.local')
        ->call('requestCode')
        ->assertHasNoErrors();

    Mail::assertQueuedCount(1);

    $component->call('resendCode')->assertHasErrors(['email']);

    Mail::assertQueuedCount(1);
});

test('через 60 секунд повторный запрос проходит', function (): void {
    $component = Livewire::test(Login::class)
        ->set('email', 'человек@iimba.local')
        ->call('requestCode');

    $this->travel(61)->seconds();

    $component->call('resendCode')->assertHasNoErrors();

    Mail::assertQueuedCount(2);
});

test('одиннадцатый запрос за час с одного источника отклоняется', function (): void {
    for ($index = 1; $index <= 10; $index++) {
        Livewire::test(Login::class)
            ->set('email', "человек{$index}@iimba.local")
            ->call('requestCode')
            ->assertHasNoErrors();
    }

    Mail::assertQueuedCount(10);

    Livewire::test(Login::class)
        ->set('email', 'человек11@iimba.local')
        ->call('requestCode')
        ->assertHasErrors(['email'])
        ->assertSet('step', Login::STEP_EMAIL);

    Mail::assertQueuedCount(10);
});

test('новый код отменяет предыдущий', function (): void {
    $component = Livewire::test(Login::class)
        ->set('email', 'человек@iimba.local')
        ->call('requestCode');

    $firstCode = queuedCode();

    $this->travel(61)->seconds();
    $component->call('resendCode');

    expect(LoginCode::query()->where('email', 'человек@iimba.local')->count())->toBe(1);

    $loginCode = LoginCode::query()->where('email', 'человек@iimba.local')->firstOrFail();

    expect(Hash::check($firstCode, $loginCode->code_hash))->toBeFalse();
});

test('верный код создаёт аккаунт, отмечает вход и удаляет код', function (): void {
    $component = Livewire::test(Login::class)
        ->set('email', 'человек@iimba.local')
        ->call('requestCode');

    $component->set('code', queuedCode())
        ->call('verifyCode')
        ->assertRedirect(route('profile'));

    $account = User::query()->where('email', 'человек@iimba.local')->firstOrFail();

    expect($account->email_verified_at)->not->toBeNull()
        ->and($account->last_login_at)->not->toBeNull()
        ->and($account->hasCompletedProfile())->toBeFalse()
        ->and(LoginCode::query()->count())->toBe(0);

    $this->assertAuthenticatedAs($account);
});

test('вход с заполненным профилем ведёт в кабинет', function (): void {
    User::factory()->create(['email' => 'человек@iimba.local']);

    $component = Livewire::test(Login::class)
        ->set('email', 'человек@iimba.local')
        ->call('requestCode');

    $component->set('code', queuedCode())
        ->call('verifyCode')
        ->assertRedirect(route('app'));
});

test('неверный код увеличивает счётчик попыток', function (): void {
    $component = Livewire::test(Login::class)
        ->set('email', 'человек@iimba.local')
        ->call('requestCode');

    $component->set('code', '000000')
        ->call('verifyCode')
        ->assertHasErrors(['code'])
        ->assertSet('remainingAttempts', 4)
        ->assertSet('step', Login::STEP_CODE);

    expect(LoginCode::query()->firstOrFail()->attempts)->toBe(1);
    $this->assertGuest();
});

test('пятая неверная попытка удаляет код и возвращает на первый шаг', function (): void {
    $component = Livewire::test(Login::class)
        ->set('email', 'человек@iimba.local')
        ->call('requestCode');

    $correct = queuedCode();

    for ($attempt = 1; $attempt <= 4; $attempt++) {
        $component->set('code', str_pad((string) $attempt, 6, '9'))->call('verifyCode');
    }

    $component->set('code', '111111')
        ->call('verifyCode')
        ->assertSet('step', Login::STEP_EMAIL);

    expect(LoginCode::query()->count())->toBe(0)
        ->and($component->get('notice'))->toContain('Запросите новый код');

    $this->assertGuest();

    $component->set('code', $correct)->call('verifyCode');
    $this->assertGuest();
});

test('код старше 10 минут не принимается', function (): void {
    $component = Livewire::test(Login::class)
        ->set('email', 'человек@iimba.local')
        ->call('requestCode');

    $code = queuedCode();

    $this->travel(11)->minutes();

    $component->set('code', $code)
        ->call('verifyCode')
        ->assertSet('step', Login::STEP_EMAIL);

    expect($component->get('notice'))->toContain('истёк')
        ->and(LoginCode::query()->count())->toBe(0);

    $this->assertGuest();
});

test('заблокированному аккаунту письмо не ставится, а ответ не отличается', function (): void {
    User::factory()->blocked()->create(['email' => 'человек@iimba.local']);

    $blocked = Livewire::test(Login::class)
        ->set('email', 'человек@iimba.local')
        ->call('requestCode')
        ->assertHasNoErrors()
        ->assertSet('step', Login::STEP_CODE);

    Mail::assertNothingQueued();

    $regular = Livewire::test(Login::class)
        ->set('email', 'обычный@iimba.local')
        ->call('requestCode');

    expect($blocked->get('notice'))->toBe($regular->get('notice'));
});

test('код на несуществующий адрес не входит без запроса', function (): void {
    Livewire::test(Login::class)
        ->set('email', 'человек@iimba.local')
        ->set('step', Login::STEP_CODE)
        ->set('code', '123456')
        ->call('verifyCode')
        ->assertSet('step', Login::STEP_EMAIL);

    $this->assertGuest();
});

test('вошедший на страницу входа не попадает', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('login'))
        ->assertRedirect(route('home'));
});

test('выход завершает сессию', function (): void {
    $this->actingAs(User::factory()->create())
        ->post(route('logout'))
        ->assertRedirect(route('home'));

    $this->assertGuest();
});
