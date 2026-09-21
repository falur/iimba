<?php

declare(strict_types=1);

use App\Actions\Audio\SyncAudioModels;
use App\Enums\AudioDurationSource;
use App\Enums\AudioDurationUnit;
use App\Enums\AudioKind;
use App\Enums\AudioPriceFormula;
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
