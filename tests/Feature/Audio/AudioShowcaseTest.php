<?php

declare(strict_types=1);

use App\Data\Audio\AudioPriceRuleData;
use App\Enums\AudioOperation;
use App\Enums\AudioPriceFormula;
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

test('прайс показывает звук в текст с ценой за минуту записи', function (): void {
    AudioModel::factory()->transcription()->create([
        'provider_unit_price' => 6_000_000,
        'markup_percent' => 100,
        'name' => 'Расшифровка проверки',
    ]);

    Livewire::test(Prices::class)
        ->assertSeeText('Звук в текст')
        ->assertSeeText('Расшифровка проверки')
        ->assertSeeText('за минуту записи');
});

test('прайс показывает изменение аудио с операцией каждой модели', function (): void {
    AudioModel::factory()->audioEdit(AudioOperation::Rework)->create([
        'provider_unit_price' => 20_000,
        'name' => 'Переделка проверки',
    ]);
    AudioModel::factory()->audioEdit(AudioOperation::Split)->create([
        'provider_unit_price' => 20_000,
        'name' => 'Разделение проверки',
    ]);

    Livewire::test(Prices::class)
        ->assertSeeText('Изменение аудио')
        ->assertSeeText('Переделка проверки')
        ->assertSeeText(AudioOperation::Rework->label())
        ->assertSeeText('Разделение проверки')
        ->assertSeeText(AudioOperation::Split->label())
        ->assertSeeText('за минуту записи');
});

test('прайс показывает звук к видео с ценой за минуту ролика', function (): void {
    AudioModel::factory()->videoSound()->create([
        'provider_unit_price' => 20_000,
        'name' => 'Звук проверки',
    ]);

    Livewire::test(Prices::class)
        ->assertSeeText('Звук к видео')
        ->assertSeeText('Звук проверки')
        ->assertSeeText('за минуту ролика');
});

test('прайс показывает озвучку образцом голоса в разделе озвучки', function (): void {
    AudioModel::factory()->twoStage()->create([
        'provider_unit_price' => 1_000_000,
        'preparation_provider_unit_price' => 60_000,
        'name' => 'Голос с образца',
    ]);

    Livewire::test(Prices::class)
        ->assertSeeText('Озвучка')
        ->assertSeeText('Голос с образца')
        ->assertSeeText('за 1000 знаков и подготовку образца');
});

test('прайс называет цену за генерацию генерацией, а не минутой записи', function (): void {
    AudioModel::factory()->audioEdit()->create([
        'name' => 'Переделка за генерацию',
        'price_rule' => new AudioPriceRuleData(
            formula: AudioPriceFormula::PerGeneration,
            expectedUnit: 'audios',
            expectedUnitPrice: 1_500_000,
        ),
        'provider_billing_unit' => 'audios',
        'provider_unit_price' => 1_500_000,
    ]);

    Livewire::test(Prices::class)
        ->assertSeeText('Переделка за генерацию')
        ->assertSeeText('за генерацию')
        ->assertDontSeeText('за минуту записи');
});
