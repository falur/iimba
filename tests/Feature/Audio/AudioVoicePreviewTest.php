<?php

declare(strict_types=1);

use App\Actions\Audio\GenerateAudioVoicePreviews;
use App\Enums\AudioVoicePreviewState;
use App\Livewire\Audio\Audios;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('s3');
    Sleep::fake();

    Config::set('fal.key', 'test-key');
    Config::set('fal.queue_url', 'https://queue.fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');

    Http::preventStrayRequests();
});

/**
 * Ответы провайдера на съёмку образца.
 */
function fakeVoicePreviewResponses(bool $submitFails = false, bool $connectionFails = false): void
{
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => ['url' => 'https://storage.fal.test/preview.mp3']]),
        'queue.fal.test/*' => match (true) {
            $connectionFails => Http::failedConnection(),
            $submitFails => Http::response(['detail' => 'unknown voice'], 422),
            default => Http::response(['request_id' => 'req-voice', 'status' => 'IN_QUEUE']),
        },
        // Тело фейка читается один раз: партии из нескольких голосов нужен
        // свой ответ на каждое скачивание, иначе со второго придёт пустой файл.
        'storage.fal.test/*' => fn (): PromiseInterface => Http::response(audioBytes()),
    ]);
}

/**
 * Тело запроса образца, ушедшего провайдеру.
 *
 * @return array<string, mixed>
 */
function submittedPreviewBody(): array
{
    $body = [];

    Http::recorded(function (Request $request) use (&$body): bool {
        if ($request->method() === 'POST' && ! str_contains($request->url(), '/requests/')) {
            $body = $request->data();
        }

        return true;
    });

    return $body;
}

test('команда снимает образец и прикрепляет его к голосу', function (): void {
    fakeVoicePreviewResponses();

    $voice = AudioVoice::factory()->withoutPreview()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle();

    $voice->refresh();

    expect($result->ready)->toBe(1)
        ->and($result->unsupported)->toBe(0)
        ->and($voice->preview_state)->toBe(AudioVoicePreviewState::Ready)
        ->and($voice->hasPreview())->toBeTrue()
        ->and($voice->previewAudio()?->file_name)->toBe('preview.mp3')
        ->and($voice->previewAudio()?->disk)->toBe('s3');
});

test('образец в чужом формате сохраняется перекодированным в mp3', function (): void {
    $wav = audioResultWav();
    $contents = (string) file_get_contents($wav);
    unlink($wav);

    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => ['url' => 'https://storage.fal.test/preview.wav']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-voice', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response($contents),
    ]);

    $voice = AudioVoice::factory()->withoutPreview()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle();

    $media = $voice->refresh()->previewAudio();

    expect($result->ready)->toBe(1)
        ->and($media?->file_name)->toBe('preview.mp3')
        ->and($media?->mime_type)->toBe('audio/mpeg')
        // Inworld отвечает WAV: под именем mp3 он лежал бы в медиатеке,
        // уходил бы в плеер и качался бы в восемь раз тяжелее нужного.
        ->and(storedMediaFormat($media))->toBe('mp3');
});

test('нечитаемый образец не сохраняется, и голос остаётся без него', function (): void {
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => ['url' => 'https://storage.fal.test/preview.mp3']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-voice', 'status' => 'IN_QUEUE']),
        // Код ответа и размер тела в порядке, но медиафайла в теле нет.
        'storage.fal.test/*' => fn (): PromiseInterface => Http::response(str_repeat('вовсе не звук ', 100)),
    ]);

    $voice = AudioVoice::factory()->withoutPreview()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle();

    // Помеченный готовым голос в съёмку больше не попадёт, и образца
    // у него не будет уже никогда.
    expect($result->ready)->toBe(0)
        ->and($voice->refresh()->preview_state)->not->toBe(AudioVoicePreviewState::Ready)
        ->and($voice->hasPreview())->toBeFalse()
        ->and($voice->previewAudio())->toBeNull();
});

test('образец озвучивает одну и ту же фразу полем текста модели', function (): void {
    fakeVoicePreviewResponses();

    $voice = AudioVoice::factory()->withoutPreview()->create(['voice_id' => 'ru-RU-Alena']);

    app(GenerateAudioVoicePreviews::class)->handle();

    $body = submittedPreviewBody();

    expect($body['text'] ?? null)->toBe(GenerateAudioVoicePreviews::PREVIEW_PHRASE)
        ->and($body['voice'] ?? null)->toBe('ru-RU-Alena')
        ->and($voice->refresh()->preview_state)->toBe(AudioVoicePreviewState::Ready);
});

test('непринятый провайдером голос помечается неподдерживаемым и уходит в журнал', function (): void {
    Log::spy();
    fakeVoicePreviewResponses(submitFails: true);

    $voice = AudioVoice::factory()->withoutPreview()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle();

    expect($result->unsupported)->toBe(1)
        ->and($result->ready)->toBe(0)
        ->and($voice->refresh()->preview_state)->toBe(AudioVoicePreviewState::Unsupported)
        ->and($voice->isAvailableForNewRequests())->toBeFalse();

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message): bool => str_contains($message, 'не принял голос'))
        ->once();
});

test('недоступность провайдера голос не портит', function (): void {
    fakeVoicePreviewResponses(connectionFails: true);

    $voice = AudioVoice::factory()->withoutPreview()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle();

    expect($result->skipped)->toBe(1)
        ->and($result->unsupported)->toBe(0)
        ->and($voice->refresh()->preview_state)->toBe(AudioVoicePreviewState::Pending)
        ->and($voice->isAvailableForNewRequests())->toBeTrue();
});

test('голос с готовым образцом заново не снимается', function (): void {
    Http::fake();

    AudioVoice::factory()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle();

    Http::assertNothingSent();

    expect($result->ready)->toBe(0);
});

test('флаг force переснимает и готовые образцы', function (): void {
    fakeVoicePreviewResponses();

    AudioVoice::factory()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle(force: true);

    expect($result->ready)->toBe(1);
});

test('ограничение моделью снимает образцы только её голосов', function (): void {
    fakeVoicePreviewResponses();

    $chosen = AudioModel::factory()->create(['model_code' => 'fal-ai/chosen-tts']);
    $other = AudioModel::factory()->create(['model_code' => 'fal-ai/other-tts']);

    $mine = AudioVoice::factory()->for($chosen, 'audioModel')->withoutPreview()->create();
    $foreign = AudioVoice::factory()->for($other, 'audioModel')->withoutPreview()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle(modelCode: 'fal-ai/chosen-tts');

    expect($result->ready)->toBe(1)
        ->and($mine->refresh()->preview_state)->toBe(AudioVoicePreviewState::Ready)
        ->and($foreign->refresh()->preview_state)->toBe(AudioVoicePreviewState::Pending);
});

test('голос модели без поля голоса в обход не попадает и остатка не создаёт', function (): void {
    Http::fake();

    $model = AudioModel::factory()->music()->create();
    $voice = AudioVoice::factory()->for($model, 'audioModel')->withoutPreview()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle();

    Http::assertNothingSent();

    expect($result->ready)->toBe(0)
        ->and($result->unsupported)->toBe(0)
        ->and($result->skipped)->toBe(0)
        ->and($result->remaining)->toBe(0)
        ->and($voice->refresh()->preview_state)->toBe(AudioVoicePreviewState::Pending);
});

test('переснятие готового образца у модели без поля голоса остатка не обещает', function (): void {
    Http::fake();

    $model = AudioModel::factory()->music()->create(['model_code' => 'fal-ai/music-only']);
    AudioVoice::factory()->for($model, 'audioModel')->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle(modelCode: 'fal-ai/music-only', force: true, limit: 1);

    Http::assertNothingSent();

    expect($result->ready)->toBe(0)
        ->and($result->skipped)->toBe(0)
        ->and($result->remaining)->toBe(0);
});

test('образец слышно в форме рядом с голосом', function (): void {
    fakeVoicePreviewResponses();

    $voice = AudioVoice::factory()->withoutPreview()->create();

    app(GenerateAudioVoicePreviews::class)->handle();

    $component = Livewire::actingAs(User::factory()->create())->test(Audios::class);
    $voices = $component->instance()->voices();

    expect($voices)->toHaveCount(1)
        ->and($voices[0]->id)->toBe($voice->id)
        ->and($voices[0]->previewUrl)->toContain('preview.mp3');
});

test('команда сообщает итог съёмки', function (): void {
    fakeVoicePreviewResponses();

    AudioVoice::factory()->withoutPreview()->create();

    $this->artisan('audio-voices:preview')
        ->expectsOutputToContain('Образцы сняты: готово 1')
        ->assertSuccessful();
});

test('за один запуск снимается не больше партии, а остаток команда называет', function (): void {
    fakeVoicePreviewResponses();

    $model = AudioModel::factory()->create(['model_code' => 'fal-ai/many-voices']);
    AudioVoice::factory()->count(5)->for($model, 'audioModel')->withoutPreview()->create();

    // Каждый образец — платный запрос, поэтому запуск без предела не обходит
    // весь справочник: берётся столько голосов, сколько позволено партией.
    $result = app(GenerateAudioVoicePreviews::class)->handle(limit: 2);

    expect($result->ready)->toBe(2)
        ->and($result->remaining)->toBe(3)
        ->and(AudioVoice::query()->where('preview_state', AudioVoicePreviewState::Pending)->count())->toBe(3);
});

test('нулевой предел не тратит ни одного платного запроса', function (): void {
    fakeVoicePreviewResponses();

    $model = AudioModel::factory()->create(['model_code' => 'fal-ai/many-voices']);
    AudioVoice::factory()->count(3)->for($model, 'audioModel')->withoutPreview()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle(limit: 0);

    expect($result->ready)->toBe(0)
        ->and($result->remaining)->toBe(3)
        ->and(AudioVoice::query()->where('preview_state', AudioVoicePreviewState::Pending)->count())->toBe(3);

    Http::assertNothingSent();
});

test('предел меньше одного не тратит платных запросов и через команду', function (string $limit): void {
    fakeVoicePreviewResponses();

    $model = AudioModel::factory()->create(['model_code' => 'fal-ai/many-voices']);
    AudioVoice::factory()->count(3)->for($model, 'audioModel')->withoutPreview()->create();

    $this->artisan('audio-voices:preview --limit='.$limit)
        ->expectsOutputToContain('Образцы сняты: готово 0')
        ->expectsOutputToContain('Осталось голосов без образца: 3')
        ->assertSuccessful();

    Http::assertNothingSent();

    expect(AudioVoice::query()->where('preview_state', AudioVoicePreviewState::Pending)->count())->toBe(3);
})->with([
    'ноль' => ['0'],
    'отрицательное число' => ['-5'],
]);

test('предел не целым числом команду останавливает и платных запросов не тратит', function (string $limit): void {
    fakeVoicePreviewResponses();

    $model = AudioModel::factory()->create(['model_code' => 'fal-ai/many-voices']);
    AudioVoice::factory()->count(3)->for($model, 'audioModel')->withoutPreview()->create();

    // Предел по умолчанию здесь снял бы двадцать платных образцов молча:
    // с виду команда отработала бы штатно.
    $this->artisan('audio-voices:preview --limit='.$limit)
        ->expectsOutputToContain('Предел задаётся целым числом')
        ->assertFailed();

    Http::assertNothingSent();

    expect(AudioVoice::query()->where('preview_state', AudioVoicePreviewState::Pending)->count())->toBe(3);
})->with([
    'пустое значение из незаполненной переменной скрипта' => [''],
    'слово' => ['abc'],
    'дробь' => ['2.5'],
]);

test('пустой довод модели команду останавливает и платных запросов не тратит', function (): void {
    fakeVoicePreviewResponses();

    $model = AudioModel::factory()->create(['model_code' => 'fal-ai/many-voices']);
    AudioVoice::factory()->count(3)->for($model, 'audioModel')->withoutPreview()->create();

    // Пустое значение довода означало бы весь каталог: вместе с --force это
    // пересъёмка готовых образцов вместо одной названной модели.
    $this->artisan('audio-voices:preview --force --model=')
        ->expectsOutputToContain('Модель задаётся кодом каталога')
        ->assertFailed();

    Http::assertNothingSent();

    expect(AudioVoice::query()->where('preview_state', AudioVoicePreviewState::Pending)->count())->toBe(3);
});

test('повторный запуск продолжает с того же места', function (): void {
    fakeVoicePreviewResponses();

    $model = AudioModel::factory()->create(['model_code' => 'fal-ai/many-voices']);
    AudioVoice::factory()->count(3)->for($model, 'audioModel')->withoutPreview()->create();

    app(GenerateAudioVoicePreviews::class)->handle(limit: 2);
    $second = app(GenerateAudioVoicePreviews::class)->handle(limit: 2);

    expect($second->ready)->toBe(1)
        ->and($second->remaining)->toBe(0)
        ->and(AudioVoice::query()->where('preview_state', AudioVoicePreviewState::Ready)->count())->toBe(3);
});

test('запуск без предела обходит не больше партии по умолчанию', function (): void {
    fakeVoicePreviewResponses();

    $model = AudioModel::factory()->create(['model_code' => 'fal-ai/many-voices']);
    AudioVoice::factory()
        ->count(GenerateAudioVoicePreviews::DEFAULT_BATCH_LIMIT + 2)
        ->for($model, 'audioModel')
        ->withoutPreview()
        ->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle();

    expect($result->ready)->toBe(GenerateAudioVoicePreviews::DEFAULT_BATCH_LIMIT)
        ->and($result->remaining)->toBe(2);
});

test('команда называет остаток голосов без образца', function (): void {
    fakeVoicePreviewResponses();

    $model = AudioModel::factory()->create(['model_code' => 'fal-ai/many-voices']);
    AudioVoice::factory()->count(3)->for($model, 'audioModel')->withoutPreview()->create();

    $this->artisan('audio-voices:preview --limit=1')
        ->expectsOutputToContain('Образцы сняты: готово 1')
        ->expectsOutputToContain('Осталось голосов без образца: 2')
        ->assertSuccessful();
});
