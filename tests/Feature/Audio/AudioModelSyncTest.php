<?php

declare(strict_types=1);

use App\Actions\Audio\SyncAudioModels;
use App\Enums\AudioDurationSource;
use App\Enums\AudioDurationUnit;
use App\Enums\AudioKind;
use App\Enums\AudioOperation;
use App\Enums\AudioPriceFormula;
use App\Enums\AudioRangeForm;
use App\Enums\AudioSourceFileKind;
use App\Enums\AudioVoicePreviewState;
use App\Enums\AudioVoiceSource;
use App\Enums\MediaSourceFileField;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    Config::set('fal.key', 'test-key');
    Config::set('fal.platform_url', 'https://fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');
    Config::set('billing.usd_rate_kopecks', 10000);
    Config::set('fal.audio_models', [
        'fal-ai/tts-test' => [
            'kind' => 'speech',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.10',
        ],
    ]);

    Http::preventStrayRequests();
});

/**
 * Аудио-модель у провайдера вместе со схемой входа.
 *
 * @param  array<string, mixed>|null  $properties
 * @param  array<string, mixed>  $schemas  дополнительные описания схем документа
 * @return array<string, mixed>
 */
function audioCatalogModel(
    string $endpointId,
    ?array $properties = null,
    string $status = 'active',
    array $schemas = [],
): array {
    return [
        'endpoint_id' => $endpointId,
        'metadata' => [
            'display_name' => 'Название '.$endpointId,
            'description' => 'Описание провайдера',
            'category' => 'text-to-audio',
            'status' => $status,
        ],
        'openapi' => [
            'components' => [
                'schemas' => [
                    'Input' => [
                        'properties' => $properties ?? [
                            'text' => ['type' => 'string', 'maxLength' => 5000],
                            'voice' => ['type' => 'string', 'enum' => ['ru-RU-Alena', 'en-US-Brian', 'Sage']],
                        ],
                    ],
                    ...$schemas,
                ],
            ],
        ],
    ];
}

/**
 * Ответ платформы с аудио-моделями и ценой у каждой своей.
 *
 * @param  array<int, array<string, mixed>>  $models
 * @param  array<string, array<int, string>>  $pricesByModelCode  единица и цена по коду эндпоинта
 */
function fakeAudioProviderCatalogWithPrices(array $models, array $pricesByModelCode): void
{
    $prices = [];

    foreach ($models as $model) {
        $modelCode = $model['endpoint_id'];
        [$unit, $unitPrice] = $pricesByModelCode[$modelCode] ?? ['1000 characters', '0.10'];

        $prices[] = ['endpoint_id' => $modelCode, 'unit' => $unit, 'unit_price' => $unitPrice];
    }

    Http::fake([
        'fal.test/v1/models/pricing*' => Http::response(['prices' => $prices, 'has_more' => false, 'next_cursor' => null]),
        'fal.test/v1/models?*' => Http::response(['models' => $models, 'has_more' => false, 'next_cursor' => null]),
    ]);
}

/**
 * Ответ платформы с аудио-моделями и их ценами.
 *
 * @param  array<int, array<string, mixed>>  $models
 */
function fakeAudioProviderCatalog(array $models, string $unit = '1000 characters', string $unitPrice = '0.10'): void
{
    $prices = array_map(
        static fn (array $model): array => [
            'endpoint_id' => $model['endpoint_id'],
            'unit' => $unit,
            'unit_price' => $unitPrice,
        ],
        $models,
    );

    Http::fake([
        'fal.test/v1/models/pricing*' => Http::response(['prices' => $prices, 'has_more' => false, 'next_cursor' => null]),
        'fal.test/v1/models?*' => Http::response(['models' => $models, 'has_more' => false, 'next_cursor' => null]),
    ]);
}

test('синхронизация заводит модель озвучки с полями схемы и формулой перечня', function (): void {
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test')]);

    $result = app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail();

    expect($result->isProviderAvailable)->toBeTrue()
        ->and($result->created)->toBe(1)
        ->and($model->provider)->toBe(ModelProvider::Fal)
        ->and($model->kind)->toBe(AudioKind::Speech)
        ->and($model->provider_status)->toBe(ModelProviderStatus::Available)
        ->and($model->price_rule?->formula)->toBe(AudioPriceFormula::PerKilocharacter)
        ->and($model->provider_billing_unit)->toBe('1000 characters')
        ->and($model->provider_unit_price)->toBe(1_000_000)
        ->and($model->prompt_field)->toBe('text')
        ->and($model->voice_field)->toBe('voice')
        ->and($model->lyrics_field)->toBeNull()
        ->and($model->duration_field)->toBeNull()
        ->and($model->max_prompt_characters)->toBe(5000)
        ->and($model->isAvailableForNewRequests())->toBeFalse();
});

test('заведённая синхронизацией модель ждёт включения администратором', function (): void {
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test')]);

    app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail();
    $model->is_active = true;
    $model->save();

    expect($model->fresh()?->isAvailableForNewRequests())->toBeTrue();
});

test('перечень голосов схемы переносится в справочник с языком из идентификатора', function (): void {
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test')]);

    $result = app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail();
    $voices = $model->voices()->orderBy('sort_order')->get();

    expect($result->voicesCreated)->toBe(3)
        ->and($voices)->toHaveCount(3)
        ->and($voices[0]->voice_id)->toBe('ru-RU-Alena')
        ->and($voices[0]->language)->toBe('ru')
        ->and($voices[0]->source)->toBe(AudioVoiceSource::ProviderSchema)
        ->and($voices[0]->preview_state)->toBe(AudioVoicePreviewState::Pending)
        ->and($voices[1]->language)->toBe('en')
        ->and($voices[2]->voice_id)->toBe('Sage')
        ->and($voices[2]->isMultilingual())->toBeTrue();
});

test('язык читается и из приписки в скобках на конце идентификатора', function (): void {
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test', properties: [
        'text' => ['type' => 'string'],
        'voice' => ['type' => 'string', 'enum' => ['Olivia (en)', 'Étienne (fr)', 'Wise_Woman', 'Sage']],
    ])]);

    app(SyncAudioModels::class)->handle();

    $voices = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail()
        ->voices()->orderBy('sort_order')->get();

    expect($voices)->toHaveCount(4)
        ->and($voices[0]->language)->toBe('en')
        ->and($voices[1]->language)->toBe('fr')
        ->and($voices[2]->isMultilingual())->toBeTrue()
        ->and($voices[3]->isMultilingual())->toBeTrue();
});

test('имя голоса показывается без отметки языка', function (): void {
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test', properties: [
        'text' => ['type' => 'string'],
        'voice' => ['type' => 'string', 'enum' => ['Olivia (en)', 'Étienne (fr)', 'ru-RU-Алёна', 'Wise_Woman']],
    ])]);

    app(SyncAudioModels::class)->handle();

    $voices = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail()
        ->voices()->orderBy('sort_order')->get();

    expect($voices->pluck('provider_name')->all())->toBe(['Olivia', 'Étienne', 'Алёна', 'Wise_Woman'])
        ->and($voices->pluck('voice_id')->all())->toBe(['Olivia (en)', 'Étienne (fr)', 'ru-RU-Алёна', 'Wise_Woman']);
});

test('голос свободного поля берётся из его значения по умолчанию', function (): void {
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test', properties: [
        'text' => ['type' => 'string'],
        'voice' => ['type' => 'string', 'default' => 'Rachel'],
    ])]);

    app(SyncAudioModels::class)->handle();

    $voices = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail()->voices;

    expect($voices)->toHaveCount(1)
        ->and($voices[0]->voice_id)->toBe('Rachel')
        ->and($voices[0]->isMultilingual())->toBeTrue();
});

test('перечень голосов приложения заменяет объявленный схемой', function (): void {
    Config::set('fal.audio_models.fal-ai/tts-test.voices', ['Wise_Woman', 'Calm_Man']);
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test')]);

    app(SyncAudioModels::class)->handle();

    $voices = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail()->voices;

    expect($voices)->toHaveCount(2)
        ->and($voices->pluck('voice_id')->all())->toBe(['Wise_Woman', 'Calm_Man'])
        ->and($voices[0]->source)->toBe(AudioVoiceSource::ApplicationSettings);
});

test('перечень голосов приложения разбирается так же, как перечень схемы', function (): void {
    Config::set('fal.audio_models.fal-ai/tts-test.voices', ['ru-RU-Alena', 'Olivia (en)', 'Wise_Woman']);
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test')]);

    app(SyncAudioModels::class)->handle();

    $voices = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail()
        ->voices()->orderBy('sort_order')->get();

    expect($voices->pluck('voice_id')->all())->toBe(['ru-RU-Alena', 'Olivia (en)', 'Wise_Woman'])
        ->and($voices->pluck('provider_name')->all())->toBe(['Alena', 'Olivia', 'Wise_Woman'])
        ->and($voices->pluck('language')->all())->toBe(['ru', 'en', null])
        ->and($voices[0]->source)->toBe(AudioVoiceSource::ApplicationSettings);
});

test('вложенный путь поля голоса читается из отдельной схемы документа', function (): void {
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test', properties: [
        'text' => ['type' => 'string'],
        'voice_setting' => ['$ref' => '#/components/schemas/VoiceSetting'],
    ], schemas: [
        'VoiceSetting' => [
            'properties' => [
                'voice_id' => ['type' => 'string', 'default' => 'Wise_Woman'],
            ],
        ],
    ])]);

    app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail();

    expect($model->voice_field)->toBe('voice_setting.voice_id')
        ->and($model->voices)->toHaveCount(1)
        ->and($model->voices[0]->voice_id)->toBe('Wise_Woman');
});

test('поле и границы длительности читаются в секундах, каким бы именем поле ни называлось', function (string $field, float $minimum, float $maximum, AudioDurationUnit $unit, int $min, int $max): void {
    Config::set('fal.audio_models', [
        'fal-ai/music-test' => [
            'kind' => 'music',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.002',
        ],
    ]);

    fakeAudioProviderCatalog(
        models: [audioCatalogModel('fal-ai/music-test', properties: [
            'prompt' => ['type' => 'string'],
            $field => ['type' => 'number', 'minimum' => $minimum, 'maximum' => $maximum],
        ])],
        unit: 'seconds',
        unitPrice: '0.002',
    );

    app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/music-test')->firstOrFail();

    expect($model->duration_field)->toBe($field)
        ->and($model->duration_unit)->toBe($unit)
        ->and($model->duration_min)->toBe($min)
        ->and($model->duration_max)->toBe($max)
        ->and($model->offersDuration())->toBeTrue();
})->with([
    'секунды' => ['duration', 1.0, 300.0, AudioDurationUnit::Seconds, 1, 300],
    'дробные секунды' => ['duration_seconds', 0.5, 21.5, AudioDurationUnit::Seconds, 1, 21],
    'своё имя поля' => ['seconds_total', 1.0, 190.0, AudioDurationUnit::Seconds, 1, 190],
    'миллисекунды' => ['music_length_ms', 3000.0, 600000.0, AudioDurationUnit::Milliseconds, 3, 600],
]);

test('модель с формулой по длительности без поля длительности не импортируется', function (): void {
    Config::set('fal.audio_models', [
        'fal-ai/music-test' => [
            'kind' => 'music',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.002',
        ],
    ]);

    fakeAudioProviderCatalog(
        models: [audioCatalogModel('fal-ai/music-test', properties: ['prompt' => ['type' => 'string']])],
        unit: 'seconds',
        unitPrice: '0.002',
    );

    $result = app(SyncAudioModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and($result->unsupported)->toBe(0)
        ->and(AudioModel::query()->count())->toBe(0);
});

test('модель без поля основного текста в каталог не попадает', function (): void {
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test', properties: [
        'voice' => ['type' => 'string', 'enum' => ['Sage']],
    ])]);

    $result = app(SyncAudioModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and(AudioModel::query()->count())->toBe(0);
});

test('модель без цены провайдера в каталог не попадает', function (): void {
    $models = [audioCatalogModel('fal-ai/tts-test')];

    Http::fake([
        'fal.test/v1/models/pricing*' => Http::response(['prices' => [], 'has_more' => false, 'next_cursor' => null]),
        'fal.test/v1/models?*' => Http::response(['models' => $models, 'has_more' => false, 'next_cursor' => null]),
    ]);

    $result = app(SyncAudioModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and(AudioModel::query()->count())->toBe(0);
});

test('повторная синхронизация обновляет запись и не задваивает голоса', function (): void {
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test')]);

    app(SyncAudioModels::class)->handle();
    $second = app(SyncAudioModels::class)->handle();

    expect($second->created)->toBe(0)
        ->and($second->updated)->toBe(1)
        ->and($second->voicesCreated)->toBe(0)
        ->and(AudioModel::query()->count())->toBe(1)
        ->and(AudioVoice::query()->count())->toBe(3);
});

test('синхронизация не затирает правки администратора ни у модели, ни у голоса', function (): void {
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test')]);
    app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail();
    $model->is_active = true;
    $model->markup_percent = 150;
    $model->name = 'Наше название';
    $model->description = 'Наше описание';
    $model->sort_order = 7;
    $model->save();

    $voice = $model->voices()->where('voice_id', 'ru-RU-Alena')->firstOrFail();
    $voice->name = 'Алёна';
    $voice->is_active = false;
    $voice->sort_order = 5;
    $voice->save();

    app(SyncAudioModels::class)->handle();

    $model = $model->fresh();
    $voice = $voice->fresh();

    expect($model?->is_active)->toBeTrue()
        ->and($model?->markup_percent)->toBe(150)
        ->and($model?->name)->toBe('Наше название')
        ->and($model?->description)->toBe('Наше описание')
        ->and($model?->sort_order)->toBe(7)
        ->and($voice?->name)->toBe('Алёна')
        ->and($voice?->is_active)->toBeFalse()
        ->and($voice?->sort_order)->toBe(5)
        ->and($voice?->is_listed)->toBeTrue();
});

test('исчезнувший из перечня голос сохраняется, но больше не предлагается', function (): void {
    $stored = AudioModel::factory()->create(['model_code' => 'fal-ai/tts-test']);

    foreach (['ru-RU-Alena', 'en-US-Brian', 'Sage'] as $voiceId) {
        AudioVoice::factory()->for($stored, 'audioModel')->create(['voice_id' => $voiceId]);
    }

    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test', properties: [
        'text' => ['type' => 'string'],
        'voice' => ['type' => 'string', 'enum' => ['ru-RU-Alena']],
    ])]);

    $result = app(SyncAudioModels::class)->handle();

    $dropped = $stored->voices()->where('voice_id', 'Sage')->firstOrFail();

    expect($result->voicesUnlisted)->toBe(2)
        ->and($stored->voices()->count())->toBe(3)
        ->and($dropped->is_listed)->toBeFalse()
        ->and($dropped->isAvailableForNewRequests())->toBeFalse();
});

test('отсутствующая у провайдера модель становится недоступной, но запись остаётся', function (): void {
    AudioModel::factory()->create(['model_code' => 'fal-ai/tts-test']);

    fakeAudioProviderCatalog([]);

    $result = app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail();

    expect($result->missing)->toBe(1)
        ->and($model->provider_status)->toBe(ModelProviderStatus::Missing)
        ->and($model->isAvailableForNewRequests())->toBeFalse();
});

test('модель, убранная из перечня приложения, теряет признак перечня', function (): void {
    AudioModel::factory()->create(['model_code' => 'fal-ai/removed']);

    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test')]);

    $result = app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/removed')->firstOrFail();

    expect($result->unlisted)->toBe(1)
        ->and($model->is_listed)->toBeFalse()
        ->and($model->isAvailableForNewRequests())->toBeFalse();
});

test('устаревшая у провайдера модель новых запросов не принимает', function (): void {
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test', status: 'deprecated')]);

    app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail();

    expect($model->provider_status)->toBe(ModelProviderStatus::Deprecated)
        ->and($model->isAvailableForNewRequests())->toBeFalse();
});

test('расхождение цены провайдера с объявленной формулой пишется предупреждением, но модель остаётся', function (): void {
    Log::spy();

    fakeAudioProviderCatalog(models: [audioCatalogModel('fal-ai/tts-test')], unitPrice: '0.20');

    app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail();

    expect($model->provider_unit_price)->toBe(2_000_000);

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message): bool => str_contains($message, 'разошлись с объявленными'))
        ->once();
});

test('недоступность провайдера оставляет каталог на прежних данных', function (): void {
    AudioModel::factory()->create(['model_code' => 'fal-ai/tts-test', 'provider_name' => 'Прежнее название']);

    Http::fake(['fal.test/*' => Http::failedConnection()]);

    $result = app(SyncAudioModels::class)->handle();

    expect($result->isProviderAvailable)->toBeFalse()
        ->and($result->created)->toBe(0)
        ->and(AudioModel::query()->firstOrFail()->provider_name)->toBe('Прежнее название')
        ->and(AudioModel::query()->firstOrFail()->provider_status)->toBe(ModelProviderStatus::Available);
});

test('команда синхронизации сообщает итог', function (): void {
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test')]);

    $this->artisan('audio-models:sync')
        ->expectsOutputToContain('Каталог синхронизирован')
        ->expectsOutputToContain('Голоса: заведено 3')
        ->assertSuccessful();
});

test('синхронизация заводит модель расшифровки с полем записи и источником длительности', function (): void {
    Config::set('fal.audio_models', [
        'fal-ai/asr-test' => [
            'kind' => 'transcription',
            'formula' => 'per_minute',
            'expected_unit' => 'minutes',
            'expected_price' => '0.008',
        ],
    ]);

    fakeAudioProviderCatalog(
        models: [audioCatalogModel('fal-ai/asr-test', properties: [
            'audio_url' => ['type' => 'string'],
            'language' => ['type' => 'string', 'default' => 'auto'],
        ])],
        unit: 'minutes',
        unitPrice: '0.008',
    );

    $result = app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/asr-test')->firstOrFail();

    expect($result->created)->toBe(1)
        ->and($model->kind)->toBe(AudioKind::Transcription)
        ->and($model->price_rule?->formula)->toBe(AudioPriceFormula::PerMinute)
        ->and($model->duration_source)->toBe(AudioDurationSource::SourceFile)
        ->and($model->source_file_field)->toBe(MediaSourceFileField::AudioUrl)
        ->and($model->prompt_field)->toBeNull()
        ->and($model->voice_field)->toBeNull()
        ->and($model->duration_field)->toBeNull()
        ->and($model->offersDuration())->toBeFalse()
        ->and($model->requiresDuration())->toBeTrue()
        ->and($model->hasDurationSource())->toBeTrue()
        ->and($model->acceptsSourceFile())->toBeTrue()
        ->and($model->acceptsPrompt())->toBeFalse();
});

test('модель расшифровки без поля записи в каталог не попадает', function (): void {
    Config::set('fal.audio_models', [
        'fal-ai/asr-test' => [
            'kind' => 'transcription',
            'formula' => 'per_minute',
            'expected_unit' => 'minutes',
            'expected_price' => '0.008',
        ],
    ]);

    fakeAudioProviderCatalog(
        models: [audioCatalogModel('fal-ai/asr-test', properties: ['prompt' => ['type' => 'string']])],
        unit: 'minutes',
        unitPrice: '0.008',
    );

    $result = app(SyncAudioModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and(AudioModel::query()->count())->toBe(0);
});

test('поле записи у видов, которые её не принимают, не сохраняется', function (): void {
    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/tts-test', properties: [
        'text' => ['type' => 'string'],
        'audio_url' => ['type' => 'string'],
    ])]);

    app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail();

    expect($model->kind)->toBe(AudioKind::Speech)
        ->and($model->source_file_field)->toBeNull()
        ->and($model->duration_source)->toBe(AudioDurationSource::Parameter);
});

test('синхронизация заводит модель изменения аудио с операцией и записью на входе', function (): void {
    Config::set('fal.audio_models', [
        'fal-ai/edit-test' => [
            'kind' => 'audio_edit',
            'operation' => 'rework',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.0002',
        ],
    ]);

    fakeAudioProviderCatalog(
        models: [audioCatalogModel('fal-ai/edit-test', properties: [
            'tags' => ['type' => 'string'],
            'audio_url' => ['type' => 'string'],
        ])],
        unit: 'seconds',
        unitPrice: '0.0002',
    );

    $result = app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/edit-test')->firstOrFail();

    expect($result->created)->toBe(1)
        ->and($model->kind)->toBe(AudioKind::AudioEdit)
        ->and($model->operation)->toBe(AudioOperation::Rework)
        ->and($model->source_file_kind)->toBe(AudioSourceFileKind::Audio)
        ->and($model->source_file_field)->toBe(MediaSourceFileField::AudioUrl)
        ->and($model->duration_source)->toBe(AudioDurationSource::SourceFile)
        ->and($model->prompt_field)->toBe('tags')
        ->and($model->voice_field)->toBeNull()
        ->and($model->hasDurationSource())->toBeTrue();
});

test('синхронизация заводит модель звука к видео с роликом и пределом длительности перечня', function (): void {
    Config::set('fal.audio_models', [
        'fal-ai/video-sound-test' => [
            'kind' => 'video_sound',
            'source_seconds_max' => 10,
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.01',
            'fixed' => ['num_samples' => '1'],
        ],
    ]);

    fakeAudioProviderCatalog(
        models: [audioCatalogModel('fal-ai/video-sound-test', properties: [
            'text_prompt' => ['type' => 'string'],
            'video_url' => ['type' => 'string'],
            'num_samples' => ['type' => 'integer', 'default' => 2],
        ])],
        unit: 'seconds',
        unitPrice: '0.01',
    );

    app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/video-sound-test')->firstOrFail();

    expect($model->kind)->toBe(AudioKind::VideoSound)
        ->and($model->source_file_kind)->toBe(AudioSourceFileKind::Video)
        ->and($model->source_file_field)->toBe(MediaSourceFileField::VideoUrl)
        ->and($model->duration_max)->toBe(10)
        ->and($model->offersDuration())->toBeFalse()
        ->and($model->prompt_field)->toBe('text_prompt')
        ->and($model->isAvailableForNewRequests())->toBeFalse();
});

test('синхронизация заводит озвучку образцом без справочника голосов', function (): void {
    Config::set('fal.audio_models', [
        'fal-ai/sample-tts' => [
            'kind' => 'speech',
            'source_file' => 'audio',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.025',
        ],
    ]);

    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/sample-tts', properties: [
        'text' => ['type' => 'string'],
        'voice' => ['type' => 'string', 'enum' => ['Aurora', 'Blade']],
        'reference_audio_url' => ['type' => 'string'],
    ])]);

    app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/sample-tts')->firstOrFail();

    expect($model->speaksFromSample())->toBeTrue()
        ->and($model->source_file_field)->toBe(MediaSourceFileField::ReferenceAudioUrl)
        ->and($model->voice_field)->toBeNull()
        ->and($model->acceptsVoice())->toBeFalse()
        ->and($model->voices()->count())->toBe(0);
});

test('модель, объявленная говорящей с образца, без поля образца не импортируется', function (): void {
    Config::set('fal.audio_models', [
        'fal-ai/sample-tts' => [
            'kind' => 'speech',
            'source_file' => 'audio',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.025',
        ],
    ]);

    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/sample-tts', properties: [
        'text' => ['type' => 'string'],
        'voice' => ['type' => 'string', 'enum' => ['Aurora']],
    ])]);

    $result = app(SyncAudioModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and(AudioModel::query()->count())->toBe(0);
});

test('синхронизация снимает цену подготовительной ступени и поле слепка голоса', function (): void {
    Config::set('fal.audio_models', [
        'fal-ai/two-stage-tts' => [
            'kind' => 'speech',
            'source_file' => 'audio',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.09',
            'preparation' => [
                'model_code' => 'fal-ai/two-stage-clone',
                'formula' => 'per_minute',
                'expected_unit' => 'minutes',
                'expected_price' => '0.0008',
            ],
        ],
    ]);

    fakeAudioProviderCatalogWithPrices(
        models: [
            audioCatalogModel('fal-ai/two-stage-tts', properties: [
                'text' => ['type' => 'string'],
                'speaker_voice_embedding_file_url' => ['type' => 'string'],
            ]),
            audioCatalogModel('fal-ai/two-stage-clone', properties: [
                'audio_url' => ['type' => 'string'],
            ]),
        ],
        pricesByModelCode: [
            'fal-ai/two-stage-tts' => ['1000 characters', '0.09'],
            'fal-ai/two-stage-clone' => ['minutes', '0.0008'],
        ],
    );

    $result = app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/two-stage-tts')->firstOrFail();

    expect($result->created)->toBe(1)
        ->and(AudioModel::query()->count())->toBe(1)
        ->and(AudioModel::query()->where('model_code', 'fal-ai/two-stage-clone')->exists())->toBeFalse()
        ->and($model->requiresPreparation())->toBeTrue()
        ->and($model->preparation_model_code)->toBe('fal-ai/two-stage-clone')
        ->and($model->preparation_price_rule?->formula)->toBe(AudioPriceFormula::PerMinute)
        ->and($model->preparation_provider_billing_unit)->toBe('minutes')
        ->and($model->preparationUnitPrice())->toBe(8_000)
        ->and($model->preparation_result_field)->toBe('speaker_voice_embedding_file_url')
        ->and($model->source_file_field)->toBe(MediaSourceFileField::AudioUrl)
        ->and($model->hasPreparationPrice())->toBeTrue();
});

test('двухступенчатая модель без подготовительного эндпоинта у провайдера не импортируется', function (): void {
    Config::set('fal.audio_models', [
        'fal-ai/two-stage-tts' => [
            'kind' => 'speech',
            'source_file' => 'audio',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.09',
            'preparation' => [
                'model_code' => 'fal-ai/two-stage-clone',
                'formula' => 'per_minute',
                'expected_unit' => 'minutes',
                'expected_price' => '0.0008',
            ],
        ],
    ]);

    fakeAudioProviderCatalog([audioCatalogModel('fal-ai/two-stage-tts', properties: [
        'text' => ['type' => 'string'],
        'speaker_voice_embedding_file_url' => ['type' => 'string'],
    ])]);

    $result = app(SyncAudioModels::class)->handle();

    expect($result->created)->toBe(0)
        ->and(AudioModel::query()->count())->toBe(0)
        ->and($result->missing)->toBe(0);
});

test('двухступенчатая модель без поля слепка голоса не импортируется', function (): void {
    Config::set('fal.audio_models', [
        'fal-ai/two-stage-tts' => [
            'kind' => 'speech',
            'source_file' => 'audio',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.09',
            'preparation' => [
                'model_code' => 'fal-ai/two-stage-clone',
                'formula' => 'per_minute',
                'expected_unit' => 'minutes',
                'expected_price' => '0.0008',
            ],
        ],
    ]);

    fakeAudioProviderCatalogWithPrices(
        models: [
            audioCatalogModel('fal-ai/two-stage-tts', properties: ['text' => ['type' => 'string']]),
            audioCatalogModel('fal-ai/two-stage-clone', properties: ['audio_url' => ['type' => 'string']]),
        ],
        pricesByModelCode: [
            'fal-ai/two-stage-tts' => ['1000 characters', '0.09'],
            'fal-ai/two-stage-clone' => ['minutes', '0.0008'],
        ],
    );

    expect(app(SyncAudioModels::class)->handle()->created)->toBe(0)
        ->and(AudioModel::query()->count())->toBe(0);
});

test('синхронизация берёт источник единиц из перечня, когда провайдер считает не по записи', function (): void {
    Config::set('fal.audio_models', [
        'fal-ai/extend-test' => [
            'kind' => 'audio_edit',
            'operation' => 'extend',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.01',
            'duration_source' => 'range',
            'billed_samples' => 2,
            'billed_extra_units' => 1,
        ],
    ]);

    fakeAudioProviderCatalog(
        models: [audioCatalogModel('fal-ai/extend-test', properties: [
            'tags' => ['type' => 'string'],
            'audio_url' => ['type' => 'string'],
            'extend_before_duration' => ['type' => 'integer'],
            'extend_after_duration' => ['type' => 'integer'],
        ])],
        unit: 'seconds',
        unitPrice: '0.01',
    );

    app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/extend-test')->firstOrFail();

    expect($model->duration_source)->toBe(AudioDurationSource::Range)
        ->and($model->rangeForm())->toBe(AudioRangeForm::Extension)
        ->and($model->price_rule?->billedSamples)->toBe(2)
        ->and($model->price_rule?->billedExtraUnits)->toBe(1)
        ->and($model->hasDurationSource())->toBeTrue()
        ->and($model->acceptsSourceFile())->toBeTrue();
});

test('синхронизация берёт название из перечня там, где провайдер назвал модель как соседнюю', function (): void {
    Config::set('fal.audio_models', [
        'fal-ai/extend-test' => [
            'kind' => 'audio_edit',
            'name' => 'Своё имя модели',
            'operation' => 'extend',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.01',
        ],
        'fal-ai/tts-test' => [
            'kind' => 'speech',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.10',
        ],
    ]);

    fakeAudioProviderCatalog(
        models: [
            audioCatalogModel('fal-ai/extend-test', properties: [
                'tags' => ['type' => 'string'],
                'audio_url' => ['type' => 'string'],
            ]),
            audioCatalogModel('fal-ai/tts-test'),
        ],
        unit: 'seconds',
        unitPrice: '0.01',
    );

    app(SyncAudioModels::class)->handle();

    $named = AudioModel::query()->where('model_code', 'fal-ai/extend-test')->firstOrFail();
    $plain = AudioModel::query()->where('model_code', 'fal-ai/tts-test')->firstOrFail();

    expect($named->provider_name)->toBe('Своё имя модели')
        ->and($named->displayName())->toBe('Своё имя модели')
        ->and($plain->provider_name)->toBe('Название fal-ai/tts-test');
});

test('синхронизация переносит обязательность текста песни из перечня', function (): void {
    Config::set('fal.audio_models', [
        'fal-ai/music-test' => [
            'kind' => 'music',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.01',
            'lyrics_required' => true,
        ],
    ]);

    fakeAudioProviderCatalog(
        models: [audioCatalogModel('fal-ai/music-test', properties: [
            'prompt' => ['type' => 'string'],
            'lyrics' => ['type' => 'string'],
            'duration' => ['type' => 'number', 'minimum' => 1.0, 'maximum' => 300.0],
        ])],
        unit: 'seconds',
        unitPrice: '0.01',
    );

    app(SyncAudioModels::class)->handle();

    $model = AudioModel::query()->where('model_code', 'fal-ai/music-test')->firstOrFail();

    expect($model->acceptsLyrics())->toBeTrue()
        ->and($model->requires_lyrics)->toBeTrue()
        ->and($model->requiresLyrics())->toBeTrue();
});

test('синхронизация снимает с перечня голоса модели, которая голосом справочника не говорит', function (): void {
    $model = AudioModel::factory()->music()->create(['model_code' => 'fal-ai/tts-test']);
    $voice = AudioVoice::factory()->for($model, 'audioModel')->create(['voice_id' => 'ru-RU-Вера']);

    fakeAudioProviderCatalog(
        models: [audioCatalogModel('fal-ai/tts-test')],
        unit: '1000 characters',
        unitPrice: '0.10',
    );

    app(SyncAudioModels::class)->handle();

    expect($voice->refresh()->is_listed)->toBeFalse()
        ->and(AudioVoice::query()->whereKey($voice->id)->exists())->toBeTrue();
});
