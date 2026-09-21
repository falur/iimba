<?php

declare(strict_types=1);

use App\Data\Audio\AudioPriceRuleData;
use App\Enums\AudioDurationSource;
use App\Enums\AudioDurationUnit;
use App\Enums\AudioKind;
use App\Enums\AudioPriceFormula;
use App\Enums\AudioVoicePreviewState;
use App\Enums\AudioVoiceSource;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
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
])->throws(QueryException::class);

test('база не принимает две модели с одним кодом у одного провайдера', function (): void {
    AudioModel::factory()->create(['model_code' => 'fal-ai/elevenlabs/tts/eleven-v3']);

    AudioModel::factory()->create(['model_code' => 'fal-ai/elevenlabs/tts/eleven-v3']);
})->throws(QueryException::class);

test('перечисления домена знают об аудио', function (): void {
    expect(MediaGenerationKind::Audio->value)->toBe('audio')
        ->and(QueueName::Audio->value)->toBe('audio')
        ->and(AudioKind::cases())->toHaveCount(4)
        ->and(AudioPriceFormula::cases())->toHaveCount(4)
        ->and(AudioDurationSource::cases())->toHaveCount(2);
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
