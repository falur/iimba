<?php

declare(strict_types=1);

use App\Enums\BalanceOperationType;
use App\Livewire\App\AccountHeader;
use App\Livewire\App\EditProfile;
use App\Livewire\App\Transactions;
use App\Models\AudioGeneration;
use App\Models\BalanceOperation;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\User;
use App\Models\VideoGeneration;
use Livewire\Livewire;

test('страницы кабинета используют адреса внутри app', function (string $name, string $path): void {
    expect(route(name: $name, absolute: false))->toBe($path);
})->with([
    ['app', '/app'],
    ['profile.edit', '/app/account/profile'],
    ['transactions', '/app/transactions'],
    ['chats.index', '/app/chats'],
    ['images.index', '/app/images'],
    ['videos.index', '/app/video'],
    ['audio.index', '/app/audio'],
    ['image-editor', '/app/image-editor'],
    ['logout', '/app/logout'],
]);

test('страницы записей используют адреса внутри app', function (string $name, string $path, string $parameter): void {
    expect(route(name: $name, parameters: [$parameter => 42], absolute: false))->toBe($path);
})->with([
    ['chats.show', '/app/chats/42', 'chat'],
    ['images.show', '/app/images/42', 'generation'],
    ['videos.show', '/app/video/42', 'generation'],
    ['audio.show', '/app/audio/42', 'generation'],
]);

test('страницы аккаунта требуют входа и заполненного профиля', function (string $route): void {
    $this->get(route($route))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->withoutProfile()->create())
        ->get(route($route))->assertRedirect(route('profile'));
    $this->actingAs(User::factory()->create())
        ->get(route($route))->assertOk();
})->with(['profile.edit', 'transactions']);

test('карточки доступных разделов ведут в раздел через заголовок и кнопку', function (): void {
    $this->actingAs(User::factory()->create());
    $response = $this->get(route('app'))->assertOk();
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
    $xpath = new DOMXPath($document);

    foreach (['chats.index', 'images.index', 'videos.index', 'audio.index'] as $route) {
        $cards = $xpath->query('//section[@aria-label="Разделы генерации"]//article[.//a[@href="'.route($route).'"]]');
        expect($cards)->not->toBeFalse();
        expect($cards->length)->toBe(1);
        $card = $cards->item(0);
        expect($xpath->query('.//h2/a[@href="'.route($route).'"]', $card)?->length)->toBe(1);
        expect($xpath->query('.//a[@href="'.route($route).'"]', $card)?->length)->toBe(2);
        expect($xpath->query('.//a[.//a] | .//button[.//a]', $card)?->length)->toBe(0);
        $actionLinks = $xpath->query('.//div[contains(@class, "mt-auto")]//a[@href="'.route($route).'"]', $card);

        expect($actionLinks?->length)->toBe(1);
        expect($actionLinks?->item(0)?->textContent)->toContain($route === 'images.index' ? 'Сгенерировать' : 'Открыть');
    }
});

test('профиль сохраняет имя только текущего пользователя и не меняет почту или согласие', function (): void {
    $user = User::factory()->create(['name' => 'Анна']);
    $other = User::factory()->create(['name' => 'Пётр']);
    $email = $user->email;
    $consent = $user->consent_at;
    $this->actingAs($user);

    Livewire::test(EditProfile::class)
        ->assertSet('name', 'Анна')
        ->assertSee($email)
        ->set('name', '  Мария  ')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSeeText('Изменения сохранены')
        ->assertDispatched('account-updated');

    expect($user->refresh()->name)->toBe('Мария');
    expect($user->email)->toBe($email);
    expect($user->consent_at?->equalTo($consent))->toBeTrue();
    expect($other->refresh()->name)->toBe('Пётр');
    $this->get(route('app'))->assertSeeText('Мария');
});

test('редактирование отклоняет недопустимое имя', function (string $name): void {
    $user = User::factory()->create(['name' => 'Анна']);
    $this->actingAs($user);

    Livewire::test(EditProfile::class)->set('name', $name)->call('save')->assertHasErrors('name');
    expect($user->refresh()->name)->toBe('Анна');
})->with(['', '   ', 'Я', ' Я ', str_repeat('а', 256)]);

test('имя экранируется в шапке', function (): void {
    $this->actingAs(User::factory()->create(['name' => '<script>alert(1)</script>']));
    $this->get(route('app'))->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
});

test('шапка показывает доступный баланс и обновляется по событию', function (): void {
    $user = User::factory()->create(['balance' => 15000]);
    BalanceOperation::factory()->for($user)->activeHold(2500)->create();
    $this->actingAs($user);

    $header = Livewire::test(AccountHeader::class)->assertSeeText('125,00 ₽')
        ->assertSee(route('transactions'))->assertSee(route('profile.edit'));
    $user->name = 'Новое имя';
    $user->save();
    BalanceOperation::factory()->for($user)->activeHold(500)->create();
    $header->dispatch('account-updated')->assertSeeText('120,00 ₽')->assertSeeText('Новое имя');
});

test('история скрывает чужие операции удержания возвраты и себестоимость', function (): void {
    $user = User::factory()->create();
    $chat = Chat::factory()->for($user)->create(['title' => 'Мой диалог']);
    $message = ChatMessage::factory()->for($chat)->create();
    BalanceOperation::factory()->for($user)->create(['amount' => 12345]);
    BalanceOperation::factory()->for($user)->charge(123, 98765)->for($message, 'subject')->create();
    BalanceOperation::factory()->for($user)->create(['type' => BalanceOperationType::Adjustment, 'amount' => 23456]);
    BalanceOperation::factory()->for($user)->activeHold(56789)->create();
    BalanceOperation::factory()->for($user)->create(['type' => BalanceOperationType::HoldRelease, 'amount' => 56789]);
    BalanceOperation::factory()->create(['amount' => 87654]);
    $this->actingAs($user);

    Livewire::test(Transactions::class)
        ->assertSeeText('123,45 ₽')->assertSeeText('−1,23 ₽')->assertSeeText('234,56 ₽')
        ->assertSeeText('Мой диалог')->assertSee(route('chats.show', $chat))
        ->assertDontSeeText('567,89 ₽')->assertDontSeeText('876,54 ₽')->assertDontSeeText('987,65 ₽')
        ->assertDontSeeText('Удержание')->assertDontSeeText('Возврат удержания');
});

test('списание за аудио и видео названо своим разделом и ведёт к генерации', function (): void {
    $user = User::factory()->create();
    $audio = AudioGeneration::factory()->music()->for($user)->create();
    $video = VideoGeneration::factory()->for($user)->create();
    BalanceOperation::factory()->for($user)->charge(12_000)->for($audio, 'subject')->create();
    BalanceOperation::factory()->for($user)->charge(34_000)->for($video, 'subject')->create();
    $this->actingAs($user);

    Livewire::test(Transactions::class)
        ->assertSeeText('Музыка · генерация №'.$audio->id)
        ->assertSee(route('audio.show', $audio))
        ->assertSeeText('Видео · генерация №'.$video->id)
        ->assertSee(route('videos.show', $video))
        ->assertDontSeeText('Генерация недоступна');
});

test('списание за чужую генерацию названия и ссылки не получает', function (): void {
    $user = User::factory()->create();
    $audio = AudioGeneration::factory()->music()->create();
    BalanceOperation::factory()->for($user)->charge(12_000)->for($audio, 'subject')->create();
    $this->actingAs($user);

    Livewire::test(Transactions::class)
        ->assertSeeText('Генерация недоступна')
        ->assertDontSee(route('audio.show', $audio));
});

test('история листается от новых операций к старым и показывает пустое состояние', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    Livewire::test(Transactions::class)->assertSeeText('Транзакций пока нет.');
    BalanceOperation::factory()->for($user)->create(['amount' => 1122, 'created_at' => now()->subDay()]);
    BalanceOperation::factory()->for($user)->count(20)->create(['amount' => 3344]);

    Livewire::test(Transactions::class)->assertSeeText('33,44 ₽')->assertDontSeeText('11,22 ₽')
        ->call('nextPage')->assertSeeText('11,22 ₽')->assertDontSeeText('33,44 ₽');
});

test('постраничная навигация истории подписана по-русски', function (): void {
    $user = User::factory()->create();
    BalanceOperation::factory()->for($user)->count(21)->create(['amount' => 3344]);
    $this->actingAs($user);

    Livewire::test(Transactions::class)
        ->assertSeeText('Показаны')
        ->assertSeeText('из')
        ->assertSeeText('записей')
        ->assertDontSeeText('Showing')
        ->assertDontSeeText('results');
});

test('подписи постраничной навигации для экранных дикторов тоже русские', function (): void {
    $user = User::factory()->create();
    BalanceOperation::factory()->for($user)->count(21)->create(['amount' => 3344]);
    $this->actingAs($user);

    // Доступное имя ссылки подставляется экранированным, поэтому сущность
    // `&laquo;` попала бы в него буквально: стрелки записаны самими знаками.
    Livewire::test(Transactions::class)
        ->assertSeeHtml('aria-label="Постраничная навигация"')
        ->assertSeeHtml('aria-label="« Назад"')
        ->assertSeeHtml('aria-label="Вперёд »"')
        ->assertDontSeeHtml('aria-label="Pagination Navigation"')
        ->assertDontSeeHtml('&amp;laquo;')
        ->assertDontSeeHtml('&amp;raquo;');
});

test('списание остаётся в истории после удаления чата', function (): void {
    $user = User::factory()->create();
    $chat = Chat::factory()->for($user)->create();
    $message = ChatMessage::factory()->for($chat)->create();
    BalanceOperation::factory()->for($user)->charge(123)->for($message, 'subject')->create();
    $chat->delete();
    $this->actingAs($user);

    Livewire::test(Transactions::class)->assertSeeText('−1,23 ₽')->assertSeeText('Генерация недоступна');
});

test('аватар меню показывает инициалы имени без внешнего сервиса', function (string $name, string $initials): void {
    $this->actingAs(User::factory()->create(['name' => $name]));

    Livewire::test(AccountHeader::class)
        ->assertSeeText($initials)
        ->assertSeeHtml('aria-label="Меню аккаунта"')
        ->assertDontSee('ui-avatars.com')
        ->assertDontSee('gravatar.com');
})->with([
    ['Анна Петрова', 'АП'],
    ['  анна   петрова  ', 'АП'],
    ['Анна', 'А'],
    ['123', '1'],
]);

test('логотип в шапке разделов ведёт в личный кабинет', function (string $route): void {
    $this->actingAs(User::factory()->create());
    $response = $this->get(route($route))->assertOk();
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
    $xpath = new DOMXPath($document);

    expect($xpath->evaluate('string((//header//a)[1]/@href)'))->toBe(route('app'));
    expect($xpath->evaluate('string((//header//a)[1]/img/@src)'))->toBe('/favicon.svg?v=2');
})->with(['app', 'chats.index', 'images.index', 'videos.index']);
