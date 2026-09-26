<?php

declare(strict_types=1);

use App\Data\Audio\AudioPriceRuleData;
use App\Enums\AudioDurationSource;
use App\Enums\AudioDurationUnit;
use App\Enums\AudioKind;
use App\Enums\AudioOperation;
use App\Enums\AudioPriceFormula;
use App\Enums\AudioSourceFileKind;
use App\Enums\AudioVoicePreviewState;
use App\Enums\AudioVoiceSource;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
use App\Enums\MediaParameterForm;
use App\Enums\MediaSourceFileField;
use App\Enums\ModelProviderStatus;
use App\Enums\QueueName;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use App\Models\User;
use App\Support\ApplicationSettings;
use App\Support\AudioPriceRules;
use Illuminate\Database\QueryException;

test('фабрика заводит модель озвучки, готовую к новым запросам', function (): void {
    $model = AudioModel::factory()->create();

    expect($model->kind)->toBe(AudioKind::Speech)
        ->and($model->price_rule)->toBeInstanceOf(AudioPriceRuleData::class)
        ->and($model->price_rule?->formula)->toBe(AudioPriceFormula::PerKilocharacter)
        ->and($model->provider_status)->toBe(ModelProviderStatus::Available)
        ->and($model->isAvailableForNewRequests())->toBeTrue()
        ->and($model->acceptsVoice())->toBeTrue()
        ->and($model->acceptsLyrics())->toBeFalse()
        ->and($model->offersDuration())->toBeFalse()
        ->and($model->requiresDuration())->toBeFalse();
});

test('состояния фабрики дают модели остальных видов и формул', function (): void {
    $music = AudioModel::factory()->music()->create();
    $effect = AudioModel::factory()->soundEffect()->create();
    $perMinute = AudioModel::factory()->perMinute()->create();
    $perGeneration = AudioModel::factory()->perGeneration()->create();

    expect($music->kind)->toBe(AudioKind::Music)
        ->and($music->acceptsLyrics())->toBeTrue()
        ->and($music->acceptsVoice())->toBeFalse()
        ->and($music->offersDuration())->toBeTrue()
        ->and($effect->kind)->toBe(AudioKind::SoundEffect)
        ->and($effect->price_rule?->formula)->toBe(AudioPriceFormula::PerSecond)
        ->and($perMinute->price_rule?->formula)->toBe(AudioPriceFormula::PerMinute)
        ->and($perMinute->duration_unit)->toBe(AudioDurationUnit::Milliseconds)
        ->and($perGeneration->price_rule?->formula)->toBe(AudioPriceFormula::PerGeneration)
        ->and($perGeneration->requiresDuration())->toBeFalse();
});

test('модель без формулы, без цены провайдера или без длительности новых запросов не принимает', function (string $state): void {
    $model = AudioModel::factory()->{$state}()->create();

    expect($model->isAvailableForNewRequests())->toBeFalse();
})->with([
    'без формулы' => ['withoutPriceRule'],
    'без цены провайдера' => ['withoutProviderPrice'],
    'без поля длительности' => ['withoutDuration'],
    'выключена администратором' => ['inactive'],
    'убрана из перечня' => ['unlisted'],
    'не поддерживается' => ['unsupported'],
]);

test('модель проверяет предел длины текста и границы длительности', function (): void {
    $speech = AudioModel::factory()->create();
    $effect = AudioModel::factory()->soundEffect()->create();

    expect($speech->acceptsPromptLength(5000))->toBeTrue()
        ->and($speech->acceptsPromptLength(5001))->toBeFalse()
        ->and($effect->acceptsPromptLength(1_000_000))->toBeTrue()
        ->and($effect->acceptsDuration(1))->toBeTrue()
        ->and($effect->acceptsDuration(22))->toBeTrue()
        ->and($effect->acceptsDuration(23))->toBeFalse()
        ->and($speech->acceptsDuration(5))->toBeFalse();
});

test('единица длительности переводит секунды в форму поля провайдера', function (): void {
    expect(AudioDurationUnit::Seconds->fromSeconds(30))->toBe(30)
        ->and(AudioDurationUnit::Milliseconds->fromSeconds(30))->toBe(30_000)
        ->and(AudioDurationUnit::Seconds->lowerBoundSeconds(0.5))->toBe(1)
        ->and(AudioDurationUnit::Seconds->upperBoundSeconds(21.5))->toBe(21)
        ->and(AudioDurationUnit::Milliseconds->lowerBoundSeconds(3000))->toBe(3)
        ->and(AudioDurationUnit::Milliseconds->upperBoundSeconds(600_000))->toBe(600);
});

test('голос принадлежит модели и отбирается по языку', function (): void {
    $model = AudioModel::factory()->create();
    $russian = AudioVoice::factory()->speaking('ru')->for($model, 'audioModel')->create();
    $multilingual = AudioVoice::factory()->multilingual()->for($model, 'audioModel')->create();

    expect($russian->audioModel->is($model))->toBeTrue()
        ->and($model->voices()->count())->toBe(2)
        ->and($russian->source)->toBe(AudioVoiceSource::ProviderSchema)
        ->and($russian->speaksLanguage('ru'))->toBeTrue()
        ->and($russian->speaksLanguage('en'))->toBeFalse()
        ->and($multilingual->isMultilingual())->toBeTrue()
        ->and($multilingual->speaksLanguage('en'))->toBeTrue();
});

test('непринятый провайдером и выключенный голоса в выбор не попадают', function (): void {
    expect(AudioVoice::factory()->create()->isAvailableForNewRequests())->toBeTrue()
        ->and(AudioVoice::factory()->withoutPreview()->create()->isAvailableForNewRequests())->toBeTrue()
        ->and(AudioVoice::factory()->unsupported()->create()->isAvailableForNewRequests())->toBeFalse()
        ->and(AudioVoice::factory()->inactive()->create()->isAvailableForNewRequests())->toBeFalse()
        ->and(AudioVoice::factory()->unlisted()->create()->isAvailableForNewRequests())->toBeFalse();
});

test('голос без готового образца слушать нечего', function (): void {
    $pending = AudioVoice::factory()->withoutPreview()->create();

    expect($pending->preview_state)->toBe(AudioVoicePreviewState::Pending)
        ->and($pending->hasPreview())->toBeFalse()
        ->and($pending->previewAudio())->toBeNull();
});

test('пара «модель и идентификатор голоса» уникальна', function (): void {
    $model = AudioModel::factory()->create();
    AudioVoice::factory()->for($model, 'audioModel')->create(['voice_id' => 'ru-RU-Alena']);

    AudioVoice::factory()->for($model, 'audioModel')->create(['voice_id' => 'ru-RU-Alena']);
})->throws(QueryException::class);

test('один и тот же идентификатор голоса у разных моделей — разные голоса', function (): void {
    $first = AudioVoice::factory()->create(['voice_id' => 'ru-RU-Alena']);
    $second = AudioVoice::factory()->create(['voice_id' => 'ru-RU-Alena']);

    expect($first->audio_model_id)->not->toBe($second->audio_model_id)
        ->and(AudioVoice::query()->where('voice_id', 'ru-RU-Alena')->count())->toBe(2);
});

test('фабрика заводит генерацию озвучки в очереди с голосом своей модели', function (): void {
    $generation = AudioGeneration::factory()->create();

    expect($generation->kind)->toBe(AudioKind::Speech)
        ->and($generation->status)->toBe(MediaGenerationStatus::Queued)
        ->and($generation->isPending())->toBeTrue()
        ->and($generation->isCancellable())->toBeTrue()
        ->and($generation->hasResult())->toBeFalse()
        ->and($generation->prompt_characters)->toBe(mb_strlen($generation->prompt))
        ->and($generation->markup_percent)->toBe(ApplicationSettings::DEFAULT_MARKUP_PERCENT)
        ->and($generation->audioVoice)->not->toBeNull()
        ->and($generation->audioVoice?->audio_model_id)->toBe($generation->audio_model_id);
});

test('генерации музыки и эффекта заводятся без голоса и с длительностью', function (): void {
    $music = AudioGeneration::factory()->music()->create();
    $effect = AudioGeneration::factory()->soundEffect()->create();

    expect($music->kind)->toBe(AudioKind::Music)
        ->and($music->audio_voice_id)->toBeNull()
        ->and($music->lyrics)->not->toBeNull()
        ->and($music->duration_seconds)->toBe(60)
        ->and($music->audioModel->kind)->toBe(AudioKind::Music)
        ->and($effect->audio_voice_id)->toBeNull()
        ->and($effect->duration_seconds)->toBe(5)
        ->and($effect->audioModel->kind)->toBe(AudioKind::SoundEffect);
});

test('состояния фабрики доводят генерацию до конечных статусов', function (): void {
    $succeeded = AudioGeneration::factory()->succeeded()->create();
    $failed = AudioGeneration::factory()->failed()->create();
    $cancelled = AudioGeneration::factory()->cancelled()->create();

    expect($succeeded->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($succeeded->charged_amount)->toBe(10_000)
        ->and($succeeded->isPending())->toBeFalse()
        ->and($failed->status)->toBe(MediaGenerationStatus::Failed)
        ->and($failed->failure_reason)->not->toBeNull()
        ->and($cancelled->status)->toBe(MediaGenerationStatus::Cancelled)
        ->and($cancelled->isCancellable())->toBeFalse();
});

test('генерация связана с пользователем, моделью и своими денежными операциями', function (): void {
    $user = User::factory()->create();
    $generation = AudioGeneration::factory()->for($user)->create();

    expect($generation->user->is($user))->toBeTrue()
        ->and($generation->belongsToUser($user))->toBeTrue()
        ->and($generation->belongsToUser(User::factory()->create()))->toBeFalse()
        ->and($generation->audioModel->generations()->count())->toBe(1)
        ->and($generation->balanceOperations()->count())->toBe(0)
        ->and($generation->activeHold())->toBeNull()
        ->and($generation->reconciliationIdempotencyKey())->toBe('audio-generation:'.$generation->id.':reconcile');
});

test('удаление генерации мягкое: запись остаётся ради разбора списания', function (): void {
    $generation = AudioGeneration::factory()->succeeded()->create();

    $generation->delete();

    expect(AudioGeneration::query()->whereKey($generation->id)->exists())->toBeFalse()
        ->and(AudioGeneration::withTrashed()->whereKey($generation->id)->exists())->toBeTrue();
});

test('база не принимает длительность и суммы вне допустимых значений', function (string $column, int $value): void {
    AudioGeneration::factory()->create([$column => $value]);
})->with([
    'нулевая длительность' => ['duration_seconds', 0],
    'отрицательное удержание' => ['held_amount', -1],
    'отрицательная себестоимость' => ['provider_cost', -1],
    'отрицательное списание' => ['charged_amount', -1],
    'отрицательное первое число пары' => ['range_start_seconds', -1],
    'отрицательное второе число пары' => ['range_end_seconds', -1],
])->throws(QueryException::class);

test('база не принимает две модели с одним кодом у одного провайдера', function (): void {
    AudioModel::factory()->create(['model_code' => 'fal-ai/elevenlabs/tts/eleven-v3']);

    AudioModel::factory()->create(['model_code' => 'fal-ai/elevenlabs/tts/eleven-v3']);
})->throws(QueryException::class);

test('перечисления домена знают об аудио', function (): void {
    expect(MediaGenerationKind::Audio->value)->toBe('audio')
        ->and(QueueName::Audio->value)->toBe('audio')
        ->and(AudioKind::cases())->toHaveCount(6)
        ->and(AudioPriceFormula::cases())->toHaveCount(4)
        ->and(AudioDurationSource::cases())->toHaveCount(3)
        ->and(AudioOperation::cases())->toHaveCount(4)
        ->and(AudioSourceFileKind::cases())->toHaveCount(2);
});

test('перечень голосов моделей со свободным полем голоса задан настройкой приложения', function (string $modelCode): void {
    expect(app(AudioPriceRules::class)->voicesOf($modelCode))->not->toBeEmpty();
})->with([
    'fal-ai/elevenlabs/tts/eleven-v3',
    'fal-ai/elevenlabs/tts/multilingual-v2',
    'fal-ai/elevenlabs/tts/turbo-v2.5',
    'fal-ai/minimax/speech-2.8-hd',
    'fal-ai/minimax/speech-2.8-turbo',
]);

test('фабрика заводит модель расшифровки, готовую к новым запросам', function (): void {
    $model = AudioModel::factory()->transcription()->create();

    expect($model->kind)->toBe(AudioKind::Transcription)
        ->and($model->isAvailableForNewRequests())->toBeTrue()
        ->and($model->readsDurationFromSourceFile())->toBeTrue()
        ->and($model->acceptsSourceFile())->toBeTrue()
        ->and($model->acceptsPrompt())->toBeFalse()
        ->and($model->acceptsVoice())->toBeFalse()
        ->and($model->offersDuration())->toBeFalse()
        ->and($model->requiresDuration())->toBeTrue()
        ->and($model->source_file_field)->toBe(MediaSourceFileField::AudioUrl);
});

test('модель расшифровки без поля записи новых запросов не принимает', function (): void {
    expect(AudioModel::factory()->transcriptionWithoutSourceField()->create()->isAvailableForNewRequests())
        ->toBeFalse();
});

test('перечень приложения объявляет три модели расшифровки с их единицами', function (
    string $modelCode,
    AudioPriceFormula $formula,
    string $unit,
): void {
    $rules = app(AudioPriceRules::class);

    expect($rules->listedModelCodes())->toContain($modelCode)
        ->and($rules->kindOf($modelCode))->toBe(AudioKind::Transcription)
        ->and($rules->forModel($modelCode)?->formula)->toBe($formula)
        ->and($rules->forModel($modelCode)?->expectedUnit)->toBe($unit);
})->with([
    'Scribe v2' => ['fal-ai/elevenlabs/speech-to-text/scribe-v2', AudioPriceFormula::PerMinute, 'minutes'],
    'Nemotron ASR' => ['nvidia/nemotron-asr-multilingual/asr', AudioPriceFormula::PerMinute, 'minutes'],
    'Cohere Transcribe' => ['fal-ai/cohere-transcribe', AudioPriceFormula::PerSecond, 'seconds'],
]);

test('модели расшифровки на машинном времени в перечень не входят', function (string $modelCode): void {
    expect(app(AudioPriceRules::class)->listedModelCodes())->not->toContain($modelCode);
})->with([
    'fal-ai/wizper',
    'fal-ai/speech-to-text',
]);

test('генерация хранит расшифрованный текст своей колонкой', function (): void {
    $generation = AudioGeneration::factory()->create(['transcript' => 'Расшифрованная речь.']);

    expect($generation->fresh()?->transcript)->toBe('Расшифрованная речь.');
});

test('фабрика заводит модель озвучки голосом с образца без справочника голосов', function (): void {
    $model = AudioModel::factory()->speechFromSample()->create();

    expect($model->kind)->toBe(AudioKind::Speech)
        ->and($model->isAvailableForNewRequests())->toBeTrue()
        ->and($model->speaksFromSample())->toBeTrue()
        ->and($model->requiresSourceFile())->toBeTrue()
        ->and($model->acceptsSourceFile())->toBeTrue()
        ->and($model->acceptsVoice())->toBeFalse()
        ->and($model->acceptsPrompt())->toBeTrue()
        ->and($model->requiresPreparation())->toBeFalse()
        ->and($model->source_file_kind)->toBe(AudioSourceFileKind::Audio);
});

test('фабрика заводит двухступенчатую модель с ценой и полем слепка голоса', function (): void {
    $model = AudioModel::factory()->twoStage()->create();

    expect($model->requiresPreparation())->toBeTrue()
        ->and($model->hasPreparationPrice())->toBeTrue()
        ->and($model->isAvailableForNewRequests())->toBeTrue()
        ->and($model->preparation_price_rule?->formula)->toBe(AudioPriceFormula::PerMinute)
        ->and($model->preparationUnitPrice())->toBe(8_000)
        ->and($model->preparation_result_field)->toBe('speaker_voice_embedding_file_url');
});

test('двухступенчатая модель без цены подготовки новых запросов не принимает', function (string $column): void {
    $model = AudioModel::factory()->twoStage()->create([$column => null]);

    expect($model->hasPreparationPrice())->toBeFalse()
        ->and($model->isAvailableForNewRequests())->toBeFalse();
})->with([
    'без формулы подготовки' => ['preparation_price_rule'],
    'без цены провайдера' => ['preparation_provider_unit_price'],
    'без поля слепка голоса' => ['preparation_result_field'],
]);

test('фабрика заводит модели изменения аудио по операциям', function (AudioOperation $operation, bool $requiresPrompt): void {
    $model = AudioModel::factory()->audioEdit($operation)->create();

    expect($model->kind)->toBe(AudioKind::AudioEdit)
        ->and($model->operation)->toBe($operation)
        ->and($model->isAvailableForNewRequests())->toBeTrue()
        ->and($model->requiresSourceFile())->toBeTrue()
        ->and($model->readsDurationFromSourceFile())->toBeTrue()
        ->and($model->acceptsPrompt())->toBe($requiresPrompt)
        ->and($model->acceptsVoice())->toBeFalse()
        ->and($model->offersDuration())->toBeFalse()
        ->and($operation->requiresPrompt())->toBe($requiresPrompt);
})->with([
    'переделка' => [AudioOperation::Rework, true],
    'продление' => [AudioOperation::Extend, true],
    'очистка' => [AudioOperation::Clean, false],
    'разделение' => [AudioOperation::Split, false],
]);

test('несколько файлов результата даёт одно разделение на дорожки', function (): void {
    expect(AudioOperation::Split->hasMultipleResults())->toBeTrue()
        ->and(AudioOperation::Rework->hasMultipleResults())->toBeFalse()
        ->and(AudioOperation::Extend->offersExtension())->toBeTrue()
        ->and(AudioOperation::Clean->offersExtension())->toBeFalse();
});

test('фабрика заводит модель звука к видео с роликом на входе', function (): void {
    $model = AudioModel::factory()->videoSound()->create();

    expect($model->kind)->toBe(AudioKind::VideoSound)
        ->and($model->isAvailableForNewRequests())->toBeTrue()
        ->and($model->source_file_kind)->toBe(AudioSourceFileKind::Video)
        ->and($model->source_file_field)->toBe(MediaSourceFileField::VideoUrl)
        ->and($model->readsDurationFromSourceFile())->toBeTrue()
        ->and($model->duration_max)->toBe(10)
        ->and(AudioSourceFileKind::Video->isVideo())->toBeTrue()
        ->and(AudioSourceFileKind::Audio->isVideo())->toBeFalse();
});

test('вид сам знает, что принимает исходным файлом', function (AudioKind $kind, ?AudioSourceFileKind $sourceFileKind): void {
    expect($kind->defaultSourceFileKind())->toBe($sourceFileKind)
        ->and($kind->usesSourceFile())->toBe($sourceFileKind instanceof AudioSourceFileKind);
})->with([
    'озвучка' => [AudioKind::Speech, null],
    'музыка' => [AudioKind::Music, null],
    'эффекты' => [AudioKind::SoundEffect, null],
    'расшифровка' => [AudioKind::Transcription, AudioSourceFileKind::Audio],
    'изменение аудио' => [AudioKind::AudioEdit, AudioSourceFileKind::Audio],
    'звук к видео' => [AudioKind::VideoSound, AudioSourceFileKind::Video],
]);

test('перечень приложения объявляет модели озвучки голосом с образца', function (string $modelCode): void {
    $rules = app(AudioPriceRules::class);

    expect($rules->listedModelCodes())->toContain($modelCode)
        ->and($rules->kindOf($modelCode))->toBe(AudioKind::Speech)
        ->and($rules->sourceFileKindOf($modelCode))->toBe(AudioSourceFileKind::Audio)
        ->and($rules->forModel($modelCode)?->formula)->toBe(AudioPriceFormula::PerKilocharacter);
})->with([
    'fal-ai/chatterbox/text-to-speech',
    'resemble-ai/chatterboxhd/text-to-speech',
    'fal-ai/zonos',
    'fal-ai/f5-tts',
    'fal-ai/qwen-3-tts/text-to-speech/1.7b',
    'fal-ai/qwen-3-tts/text-to-speech/0.6b',
]);

test('перечень приложения объявляет подготовительную ступень двухступенчатых моделей', function (
    string $modelCode,
    string $preparationModelCode,
): void {
    $rules = app(AudioPriceRules::class);
    $preparation = $rules->preparationOf($modelCode);

    // Цену за минуту провайдер объявляет, но счёт по семи живым генерациям
    // с образцами от 3 до 161 секунды всегда одна единица: ступень снятия
    // слепка голоса тарифицируется за генерацию. Ожидаемая единица остаётся
    // прежней — платформенное API цен по-прежнему отдаёт `minutes`.
    expect($preparation?->modelCode)->toBe($preparationModelCode)
        ->and($preparation?->priceRule->formula)->toBe(AudioPriceFormula::PerGeneration)
        ->and($preparation?->priceRule->expectedUnit)->toBe('minutes')
        ->and($preparation?->priceRule->billsWholeUnits)->toBeFalse()
        ->and($rules->preparationModelCodes())->toContain($preparationModelCode)
        ->and($rules->listedModelCodes())->not->toContain($preparationModelCode);
})->with([
    '1.7b' => ['fal-ai/qwen-3-tts/text-to-speech/1.7b', 'fal-ai/qwen-3-tts/clone-voice/1.7b'],
    '0.6b' => ['fal-ai/qwen-3-tts/text-to-speech/0.6b', 'fal-ai/qwen-3-tts/clone-voice/0.6b'],
]);

test('одноступенчатая модель подготовительной ступени не имеет', function (): void {
    expect(app(AudioPriceRules::class)->preparationOf('fal-ai/chatterbox/text-to-speech'))->toBeNull();
});

test('перечень приложения объявляет модели изменения аудио с их операциями', function (
    string $modelCode,
    AudioOperation $operation,
    AudioPriceFormula $formula,
): void {
    $rules = app(AudioPriceRules::class);

    expect($rules->listedModelCodes())->toContain($modelCode)
        ->and($rules->kindOf($modelCode))->toBe(AudioKind::AudioEdit)
        ->and($rules->operationOf($modelCode))->toBe($operation)
        ->and($rules->forModel($modelCode)?->formula)->toBe($formula);
})->with([
    'Stable Audio 3' => ['fal-ai/stable-audio-3/medium/audio-to-audio', AudioOperation::Rework, AudioPriceFormula::PerGeneration],
    'Stable Audio 2.5' => ['fal-ai/stable-audio-25/audio-to-audio', AudioOperation::Rework, AudioPriceFormula::PerGeneration],
    'ACE-Step remix' => ['fal-ai/ace-step/audio-to-audio', AudioOperation::Rework, AudioPriceFormula::PerSecond],
    'ACE-Step outpaint' => ['fal-ai/ace-step/audio-outpaint', AudioOperation::Extend, AudioPriceFormula::PerSecond],
    'ACE-Step inpaint' => ['fal-ai/ace-step/audio-inpaint', AudioOperation::Extend, AudioPriceFormula::PerSecond],
    'Stable Audio outpainting' => ['fal-ai/stable-audio-3/medium/audio-outpainting', AudioOperation::Extend, AudioPriceFormula::PerGeneration],
    'Mirelo extend' => ['mirelo-ai/sfx1.6/extend-audio', AudioOperation::Extend, AudioPriceFormula::PerSecond],
    'Mirelo inpaint' => ['mirelo-ai/sfx1.6/inpaint-audio', AudioOperation::Extend, AudioPriceFormula::PerSecond],
    'ElevenLabs isolation' => ['fal-ai/elevenlabs/audio-isolation', AudioOperation::Clean, AudioPriceFormula::PerMinute],
    'DeepFilterNet3' => ['fal-ai/deepfilternet3', AudioOperation::Clean, AudioPriceFormula::PerSecond],
    'Demucs' => ['fal-ai/demucs', AudioOperation::Split, AudioPriceFormula::PerSecond],
]);

test('перечень приложения объявляет модели звука к видео', function (string $modelCode, ?int $sourceSecondsMax): void {
    $rules = app(AudioPriceRules::class);

    expect($rules->listedModelCodes())->toContain($modelCode)
        ->and($rules->kindOf($modelCode))->toBe(AudioKind::VideoSound)
        ->and($rules->sourceSecondsMaxOf($modelCode))->toBe($sourceSecondsMax);
})->with([
    'Mirelo SFX v1.5' => ['mirelo-ai/sfx-v1.5/video-to-audio', 10],
    'Mirelo SFX v1' => ['mirelo-ai/sfx-v1/video-to-audio', 10],
    'Sonilo эффекты' => ['sonilo/v1.1/video-to-sound-effects', null],
    'Sonilo музыка' => ['sonilo/v1.1/video-to-music', null],
    'Kling' => ['fal-ai/kling-video/video-to-audio', null],
]);

test('модели без поля образца голоса в перечень не входят', function (string $modelCode): void {
    expect(app(AudioPriceRules::class)->listedModelCodes())->not->toContain($modelCode);
})->with([
    'fal-ai/dia-tts/voice-clone',
    'fal-ai/chatterbox/text-to-speech/multilingual',
    'fal-ai/csm-1b',
]);

test('перечень задаёт число вариантов за запуск и дорожки разделения', function (): void {
    $rules = app(AudioPriceRules::class);

    $demucs = collect($rules->fixedFieldsOf('fal-ai/demucs'))->keyBy(fn ($field): string => $field->name);
    $mirelo = collect($rules->fixedFieldsOf('mirelo-ai/sfx-v1.5/video-to-audio'))->keyBy(fn ($field): string => $field->name);

    expect($demucs->get('stems')?->form)->toBe(MediaParameterForm::ListOfText)
        ->and($demucs->get('stems')?->value)->toBe('vocals,drums,bass,guitar,piano,other')
        ->and($demucs->get('output_format')?->value)->toBe('mp3')
        ->and($mirelo->get('num_samples')?->value)->toBe('2')
        ->and($mirelo->get('num_samples')?->form)->toBe(MediaParameterForm::Auto);
});

test('модели, не умеющие меньше двух вариантов, просят два и платят за оба', function (string $modelCode): void {
    $rules = app(AudioPriceRules::class);
    $fields = collect($rules->fixedFieldsOf($modelCode))->keyBy(fn ($fixed): string => $fixed->name);

    expect($fields->get('num_samples')?->value)->toBe('2')
        ->and($rules->forModel($modelCode)?->billedSamples)->toBe(2);
})->with([
    'Mirelo SFX v1.5' => ['mirelo-ai/sfx-v1.5/video-to-audio'],
    'Mirelo SFX v1' => ['mirelo-ai/sfx-v1/video-to-audio'],
]);

test('остальные модели оплачивают один вариант за запрос', function (string $modelCode): void {
    expect(app(AudioPriceRules::class)->forModel($modelCode)?->billedSamples)->toBe(1);
})->with([
    'Sonilo звук к видео' => ['sonilo/v1.1/video-to-sound-effects'],
    'Sonilo музыка к ролику' => ['sonilo/v1.1/video-to-music'],
    'Mirelo SFX1.6 эффект' => ['mirelo-ai/sfx1.6/text-to-audio'],
    'ACE-Step' => ['fal-ai/ace-step'],
]);

test('перечень приписывает начатую единицу модели, округляющей выданное вверх', function (): void {
    $rules = app(AudioPriceRules::class);

    // Обе модели звука к видео Mirelo берут за длину выданного звука,
    // а он выходит длиннее ролика на доли секунды: ролик 9 с дал 19 единиц
    // вместо восемнадцати. Запас на выданное сверх заказа — та же приписка.
    expect($rules->forModel('mirelo-ai/sfx1.6/text-to-audio')?->billedExtraUnits)->toBe(1)
        ->and($rules->forModel('mirelo-ai/sfx-v1.5/video-to-audio')?->billedExtraUnits)->toBe(1)
        ->and($rules->forModel('mirelo-ai/sfx-v1/video-to-audio')?->billedExtraUnits)->toBe(1)
        ->and($rules->forModel('fal-ai/elevenlabs/sound-effects/v2')?->billedExtraUnits)->toBe(0)
        ->and($rules->forModel('fal-ai/ace-step')?->billedExtraUnits)->toBe(0);
});

test('перечень объявляет источником единиц пару чисел там, где провайдер берёт за заказанную работу', function (): void {
    $rules = app(AudioPriceRules::class);

    expect($rules->durationSourceOf('mirelo-ai/sfx1.6/extend-audio'))->toBe(AudioDurationSource::Range)
        ->and($rules->durationSourceOf('mirelo-ai/sfx1.6/inpaint-audio'))->toBe(AudioDurationSource::Range)
        ->and($rules->durationSourceOf('fal-ai/ace-step/audio-outpaint'))->toBe(AudioDurationSource::Range)
        ->and($rules->durationSourceOf('fal-ai/ace-step/audio-inpaint'))->toBe(AudioDurationSource::Range)
        ->and($rules->durationSourceOf('fal-ai/ace-step/audio-to-audio'))->toBeNull()
        ->and($rules->durationSourceOf('fal-ai/demucs'))->toBeNull();
});

test('перечень задаёт обязательные поля схемы, которых приложение не спрашивает', function (
    string $modelCode,
    string $field,
    string $value,
): void {
    $fields = collect(app(AudioPriceRules::class)->fixedFieldsOf($modelCode))->keyBy(fn ($fixed): string => $fixed->name);

    expect($fields->get($field)?->value)->toBe($value);
})->with([
    'ACE Step: звучание исходной записи' => ['fal-ai/ace-step/audio-to-audio', 'original_tags', 'music'],
    'F5 TTS: модель синтеза' => ['fal-ai/f5-tts', 'model_type', 'F5-TTS'],
    'Sonilo эффект: формат файла' => ['sonilo/v1.1/text-to-sound-effects', 'audio_format', 'mp3'],
    'Sonilo звук к видео: формат файла' => ['sonilo/v1.1/video-to-sound-effects', 'audio_format', 'mp3'],
]);

test('перечень помечает модели, принимающие исходный файл только ссылкой', function (string $modelCode): void {
    expect(app(AudioPriceRules::class)->uploadsSourceFileOf($modelCode))->toBeTrue();
})->with([
    'Mirelo SFX v1.5' => ['mirelo-ai/sfx-v1.5/video-to-audio'],
    'Mirelo SFX v1' => ['mirelo-ai/sfx-v1/video-to-audio'],
    'Mirelo SFX1.6 достройка' => ['mirelo-ai/sfx1.6/inpaint-audio'],
    'Mirelo SFX1.6 продление' => ['mirelo-ai/sfx1.6/extend-audio'],
]);

test('остальные модели исходный файл в хранилище провайдера не загружают', function (string $modelCode): void {
    expect(app(AudioPriceRules::class)->uploadsSourceFileOf($modelCode))->toBeFalse();
})->with([
    'ElevenLabs очистка' => ['fal-ai/elevenlabs/audio-isolation'],
    'Demucs' => ['fal-ai/demucs'],
    'Chatterbox' => ['fal-ai/chatterbox/text-to-speech'],
    'Sonilo звук к видео' => ['sonilo/v1.1/video-to-sound-effects'],
]);

test('перечень помечает модели, у которых провайдер берёт целую единицу', function (string $modelCode): void {
    expect(app(AudioPriceRules::class)->forModel($modelCode)?->billsWholeUnits)->toBeTrue();
})->with([
    'Chatterbox' => ['fal-ai/chatterbox/text-to-speech'],
    'ChatterboxHD' => ['resemble-ai/chatterboxhd/text-to-speech'],
    'Qwen 3 TTS 1.7b' => ['fal-ai/qwen-3-tts/text-to-speech/1.7b'],
    'Qwen 3 TTS 0.6b' => ['fal-ai/qwen-3-tts/text-to-speech/0.6b'],
    'CassetteAI музыка' => ['cassetteai/music-generator'],
    'ElevenLabs Music' => ['elevenlabs/music/v2.5'],
    'ElevenLabs Audio Isolation' => ['fal-ai/elevenlabs/audio-isolation'],
    'ElevenLabs Scribe v2' => ['fal-ai/elevenlabs/speech-to-text/scribe-v2'],
]);

test('основная ступень двухступенчатой модели берёт целую единицу, а подготовка идёт за генерацию', function (string $modelCode): void {
    $rules = app(AudioPriceRules::class);
    $preparation = $rules->preparationOf($modelCode)?->priceRule;

    expect($rules->forModel($modelCode)?->billsWholeUnits)->toBeTrue()
        ->and($preparation?->formula)->toBe(AudioPriceFormula::PerGeneration)
        ->and($preparation?->billsWholeUnits)->toBeFalse()
        ->and($preparation?->billsCompletedUnits)->toBeFalse();
})->with([
    'Qwen 3 TTS 1.7b' => ['fal-ai/qwen-3-tts/text-to-speech/1.7b'],
    'Qwen 3 TTS 0.6b' => ['fal-ai/qwen-3-tts/text-to-speech/0.6b'],
]);

test('перечень помечает модель, у которой провайдер берёт только за законченные единицы', function (): void {
    $rules = app(AudioPriceRules::class);
    $zonos = $rules->forModel('fal-ai/zonos');

    // Счёт провайдера: 27, 1102, 1674 и 2269 знаков дали 1, 1, 1 и 2 единицы.
    // Целая единица вверх дала бы 1, 2, 2 и 3, дробный счёт — 1, 1.102,
    // 1.674 и 2.269. Через все четыре точки проходит только отбрасывание
    // начатой тысячи с наименьшим счётом в одну единицу.
    expect($zonos?->billsCompletedUnits)->toBeTrue()
        ->and($zonos?->billsWholeUnits)->toBeFalse()
        ->and($zonos?->billedMinUnits)->toBe(1);
});

test('соседи Zonos по семейству начатую тысячу знаков берут целой', function (string $modelCode): void {
    $rules = app(AudioPriceRules::class);

    // Тот же текст в 1102 знака обошёлся у них в две единицы, а не в одну.
    expect($rules->forModel($modelCode)?->billsWholeUnits)->toBeTrue()
        ->and($rules->forModel($modelCode)?->billsCompletedUnits)->toBeFalse();
})->with([
    'Chatterbox' => ['fal-ai/chatterbox/text-to-speech'],
    'ChatterboxHD' => ['resemble-ai/chatterboxhd/text-to-speech'],
]);

test('ни одна модель перечня не объявляет округление сразу в обе стороны', function (): void {
    $rules = app(AudioPriceRules::class);
    $contradictory = [];
    $unguarded = [];

    foreach ($rules->listedModelCodes() as $modelCode) {
        foreach ([$rules->forModel($modelCode), $rules->preparationOf($modelCode)?->priceRule] as $rule) {
            if (! $rule instanceof AudioPriceRuleData) {
                continue;
            }

            if ($rule->billsWholeUnits && $rule->billsCompletedUnits) {
                $contradictory[] = $modelCode;
            }

            // Без наименьшего счёта заказ короче единицы обошёлся бы даром,
            // а провайдер счёт за него всё равно выставляет.
            if ($rule->billsCompletedUnits && $rule->billedMinUnits < 1) {
                $unguarded[] = $modelCode;
            }
        }
    }

    expect($contradictory)->toBe([])
        ->and($unguarded)->toBe([]);
});

test('перечень объявляет наименьший счёт там, где провайдер не берёт меньше нескольких единиц', function (
    string $modelCode,
    int $minUnits,
): void {
    expect(app(AudioPriceRules::class)->forModel($modelCode)?->billedMinUnits)->toBe($minUnits);
})->with([
    'Sonilo эффекты по описанию' => ['sonilo/v1.1/text-to-sound-effects', 3],
    'Sonilo эффекты к ролику' => ['sonilo/v1.1/video-to-sound-effects', 3],
    'Sonilo музыка к ролику' => ['sonilo/v1.1/video-to-music', 10],
    'Zonos' => ['fal-ai/zonos', 1],
    'ElevenLabs эффекты' => ['fal-ai/elevenlabs/sound-effects/v2', 0],
    'Mirelo SFX1.6 эффект' => ['mirelo-ai/sfx1.6/text-to-audio', 0],
]);

test('модель с наименьшим счётом просит один вариант и формата не задаёт', function (): void {
    $rules = app(AudioPriceRules::class);
    $fields = collect($rules->fixedFieldsOf('sonilo/v1.1/video-to-music'))->keyBy(fn ($fixed): string => $fixed->name);

    expect($fields->get('num_samples')?->value)->toBe('1')
        ->and($fields->get('audio_format'))->toBeNull()
        ->and($rules->nameOf('sonilo/v1.1/video-to-music'))->toBe('V1.1 Video to Music');
});

test('модель, тарифицируемая дробно, признака целой единицы не несёт', function (string $modelCode): void {
    expect(app(AudioPriceRules::class)->forModel($modelCode)?->billsWholeUnits)->toBeFalse();
})->with([
    'ElevenLabs v3' => ['fal-ai/elevenlabs/tts/eleven-v3'],
    'ACE-Step' => ['fal-ai/ace-step'],
    'Demucs' => ['fal-ai/demucs'],
]);

test('перечень различает названием две модели, которые провайдер зовёт одинаково', function (): void {
    $rules = app(AudioPriceRules::class);

    $extend = $rules->nameOf('mirelo-ai/sfx1.6/extend-audio');
    $inpaint = $rules->nameOf('mirelo-ai/sfx1.6/inpaint-audio');

    expect($extend)->not->toBeNull()
        ->and($inpaint)->not->toBeNull()
        ->and($extend)->not->toBe($inpaint)
        ->and($rules->nameOf('fal-ai/ace-step'))->toBeNull();
});

test('перечень объявляет обязательным текст песни там, где провайдер без него отказывает', function (): void {
    $rules = app(AudioPriceRules::class);

    expect($rules->isLyricsRequiredOf('minimax/music-3'))->toBeTrue()
        ->and($rules->isLyricsRequiredOf('fal-ai/minimax-music/v2.6'))->toBeTrue()
        ->and($rules->isLyricsRequiredOf('fal-ai/ace-step'))->toBeFalse()
        ->and($rules->isLyricsRequiredOf('elevenlabs/music/v2.5'))->toBeFalse();
});

test('ожидаемая цена расшифровки Cohere совпадает с ценой провайдера', function (): void {
    expect(app(AudioPriceRules::class)->forModel('fal-ai/cohere-transcribe')?->expectedUnitPrice)->toBe(695);
});
