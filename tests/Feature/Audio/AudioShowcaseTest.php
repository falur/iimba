<?php

declare(strict_types=1);

use App\Livewire\App\Dashboard;
use App\Livewire\Home;
use App\Livewire\Prices;
use App\Models\AudioModel;
use App\Models\User;
use Livewire\Livewire;

test('главная называет аудио среди возможностей сервиса', function (): void {
    Livewire::test(Home::class)
        ->assertSeeText('Аудио')
        ->assertSeeText('Озвучка')
        ->assertSeeText('Музыка')
        ->assertSeeText('Эффекты');
});

test('сводка кабинета ведёт в раздел аудио', function (): void {
    Livewire::actingAs(User::factory()->create())
        ->test(Dashboard::class)
        ->assertSeeText('Аудио')
        ->assertSee(route('audio.index'), escape: false);
});

test('прайс показывает цены аудио по видам до входа', function (): void {
    AudioModel::factory()->create([
        'provider_unit_price' => 1_000_000,
        'name' => 'Голос проверки',
    ]);
    AudioModel::factory()->music()->create([
        'provider_unit_price' => 20_000,
        'name' => 'Музыка проверки',
    ]);
    AudioModel::factory()->soundEffect()->create([
        'provider_unit_price' => 20_000,
        'name' => 'Эффект проверки',
    ]);

    $this->get(route('prices'))->assertOk();

    Livewire::test(Prices::class)
        ->assertSeeText('Аудио')
        ->assertSeeText('Голос проверки')
        ->assertSeeText('Музыка проверки')
        ->assertSeeText('Эффект проверки')
        ->assertSeeText('за 1000 знаков')
        ->assertSeeText('за 30 с');
});

test('прайс не показывает выключенные и недоступные модели аудио', function (): void {
    AudioModel::factory()->inactive()->create(['name' => 'Выключенная']);
    AudioModel::factory()->unsupported()->create(['name' => 'Неподдерживаемая']);

    Livewire::test(Prices::class)
        ->assertDontSeeText('Выключенная')
        ->assertDontSeeText('Неподдерживаемая')
        ->assertSeeText('Модели временно недоступны.');
});

test('прайс показывает расшифровку с ценой за минуту записи', function (): void {
    AudioModel::factory()->transcription()->create([
        'provider_unit_price' => 6_000_000,
        'markup_percent' => 100,
        'name' => 'Расшифровка проверки',
    ]);

    Livewire::test(Prices::class)
        ->assertSeeText('Расшифровка')
        ->assertSeeText('Расшифровка проверки')
        ->assertSeeText('за минуту записи');
});
