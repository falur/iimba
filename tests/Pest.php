<?php

declare(strict_types=1);

use App\Data\Auth\SocialIdentityData;
use App\Data\Auth\SocialIdentityResultData;
use App\Enums\Permission;
use App\Integrations\Contracts\SocialIdentityProvider;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Permission as PermissionRecord;
use Tests\Fixtures\FakeSocialIdentityProvider;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Применить справочные данные развёртывания: перечень прав и системную роль.
 * Тест получает ровно то состояние, которое даёт `php artisan update:migrate`.
 */
function applyDeploymentData(): void
{
    Artisan::call('update:migrate', ['--no-interaction' => true]);
}

/**
 * Подменить провайдера входа через соцсеть: возврат задаёт сам тест,
 * и сеть остаётся нетронутой.
 */
function fakeSocialIdentity(SocialIdentityResultData $result): void
{
    app()->instance(SocialIdentityProvider::class, new FakeSocialIdentityProvider($result));
}

/**
 * Личность, которую принёс возврат провайдера.
 */
function socialIdentity(string $providerUserId, ?string $email, ?string $name = null): SocialIdentityResultData
{
    return SocialIdentityResultData::received(
        new SocialIdentityData(providerUserId: $providerUserId, email: $email, name: $name),
    );
}

/**
 * Байты изображения PNG заданного размера. Фактический размер результата
 * приложение читает из самого файла, а строку произвольных байтов в ответе
 * хранилища отвергает как обломок, поэтому подделка удачного ответа обязана
 * отдавать настоящее изображение.
 */
function imageBytes(int $width, int $height): string
{
    $image = imagecreatetruecolor(width: $width, height: $height);

    ob_start();
    imagepng($image);
    $contents = (string) ob_get_clean();

    imagedestroy($image);

    return $contents;
}

/**
 * Байты настоящей записи mp3. Так отвечает провайдер, когда всё прошло
 * как задумано: приложение читает сам файл, и строка произвольных байтов
 * в ответе хранилища означает не результат, а обломок — приложение такой
 * ответ отвергает, поэтому подделка удачного ответа обязана отдавать
 * настоящую запись.
 */
function audioBytes(int $seconds = 1): string
{
    static $cache = [];

    if (! array_key_exists(key: $seconds, array: $cache)) {
        $path = sys_get_temp_dir().'/audio-result-'.uniqid().'.mp3';

        exec(command: sprintf(
            'ffmpeg -hide_banner -loglevel error -f lavfi -i anullsrc=r=44100:cl=mono -t %d -y %s 2>&1',
            $seconds,
            escapeshellarg($path),
        ), result_code: $exitCode);

        expect($exitCode)->toBe(0);

        $cache[$seconds] = (string) file_get_contents($path);
        unlink($path);
    }

    return $cache[$seconds];
}

/**
 * Путь к настоящей записи WAV. Так отвечают ACE Step, Chatterbox и Inworld:
 * формат ответа провайдер выбирает сам, о чём бы ни говорила карточка раздела,
 * и подделать его именем файла нельзя — приложение читает сам файл.
 */
function audioResultWav(int $seconds = 1): string
{
    $path = sys_get_temp_dir().'/audio-result-'.uniqid().'.wav';

    exec(command: sprintf(
        'ffmpeg -hide_banner -loglevel error -f lavfi -i anullsrc=r=44100:cl=mono -t %d -y %s 2>&1',
        $seconds,
        escapeshellarg($path),
    ), result_code: $exitCode);

    expect($exitCode)->toBe(0);

    return $path;
}

/**
 * Байты настоящего ролика в названном контейнере. Так отвечает провайдер,
 * когда всё прошло как задумано: приложение читает сам файл, и строка
 * произвольных байтов в ответе хранилища означает не результат, а обломок —
 * приложение такой ответ отвергает, поэтому подделка удачного ответа обязана
 * отдавать настоящий ролик. Контейнером задаётся и случай формата,
 * приложению незнакомого: расширение берётся из содержимого, а адрес
 * провайдера о формате ответа не говорит ничего.
 */
function videoBytes(string $format = 'mp4'): string
{
    static $cache = [];

    if (! array_key_exists(key: $format, array: $cache)) {
        $path = sys_get_temp_dir().'/video-result-'.uniqid().'.'.$format;

        exec(command: sprintf(
            'ffmpeg -hide_banner -loglevel error -f lavfi -i color=c=black:s=64x64:r=10 -t 1 -c:v libx264 -f %s -y %s 2>&1',
            escapeshellarg($format),
            escapeshellarg($path),
        ), result_code: $exitCode);

        expect($exitCode)->toBe(0);

        $cache[$format] = (string) file_get_contents($path);
        unlink($path);
    }

    return $cache[$format];
}

/**
 * Байты настоящей картинки SVG заданного размера. Формат не растровый:
 * тип у него читается из разметки, а не из двоичной сигнатуры, и уменьшенной
 * копии медиатека для него не собирает — поэтому подделывать такую картинку
 * строкой произвольных байтов нельзя.
 *
 * `$prologue` — то, что стоит в файле перед корневым элементом: объявление
 * xml, комментарий, пустая строка. Без него помощник отдаёт единственный
 * случай, на котором утилита разбора содержимого и правило приёма отвечают
 * одинаково, — и дверь, спрашивающую утилиту вместо правила, таким случаем
 * не поймать. Краевые варианты собраны набором «векторная картинка».
 */
function svgBytes(int $width = 120, int $height = 60, string $prologue = ''): string
{
    return $prologue.sprintf(
        '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d"><rect width="%d" height="%d" fill="#0af"/></svg>',
        $width,
        $height,
        $width,
        $height,
    );
}

/*
|--------------------------------------------------------------------------
| Наборы
|--------------------------------------------------------------------------
|
| Правило приёма картинок записки одно, а дверей в каталог вложений четыре:
| приём от AI-клиента, точка MCP, форма административной части и редактор
| полного текста. Отвечать на одни и те же байты они обязаны одинаково,
| поэтому байты краевых случаев заведены общим набором: дверь, проверенная
| своим набором, разойтись с остальными может незаметно.
|
*/

dataset('векторная картинка', [
    'корневой элемент с начала файла' => fn (): string => svgBytes(),
    'объявление xml впереди' => fn (): string => svgBytes(prologue: '<?xml version="1.0" encoding="UTF-8"?>'."\n"),
    'пустая строка впереди' => fn (): string => svgBytes(prologue: "\n"),
    'отступ впереди' => fn (): string => svgBytes(prologue: '    '),
    'комментарий впереди' => fn (): string => svgBytes(prologue: '<!-- набросок -->'."\n"),
]);

dataset('содержимое, картинкой не являющееся', [
    'страница html со вставленным svg' => fn (): string => '<html><body><svg/></body></html>',
    'чужой корневой элемент' => fn (): string => '<?xml version="1.0"?><note><to>Кто-то</to><svg/></note>',
    'просто текст' => fn (): string => 'обычный текст, а не картинка',
    'пустое содержимое' => fn (): string => '',
]);

/**
 * Байты настоящего изображения в формате, приложению незнакомом. Тип из него
 * читается, а расширения у приложения для него нет: ни одного формата
 * приложение не обещает, поэтому такой результат сохраняется под запасным
 * расширением, а не отвергается.
 */
function unknownImageBytes(): string
{
    return "P6\n2 2\n255\n".str_repeat(string: "\x00\xff\x00", times: 4);
}

/**
 * Контейнер файла, лежащего в медиатеке: им проверяется, что сохранён
 * именно mp3, а не чужой формат под его расширением.
 */
function storedMediaFormat(Media $media): string
{
    $path = sys_get_temp_dir().'/media-format-'.uniqid();

    file_put_contents($path, Storage::disk($media->disk)->get($media->getPathRelativeToRoot()));

    exec(command: sprintf(
        'ffprobe -v error -show_entries format=format_name -of default=noprint_wrappers=1:nokey=1 %s 2>&1',
        escapeshellarg($path),
    ), output: $output, result_code: $exitCode);

    unlink($path);

    expect($exitCode)->toBe(0);

    return trim((string) ($output[0] ?? ''));
}

/**
 * Выдать аккаунту права напрямую, без роли.
 */
function givePermissions(User $user, Permission ...$permissions): User
{
    foreach ($permissions as $permission) {
        PermissionRecord::findOrCreate($permission->value, Permission::GUARD);
    }

    $user->givePermissionTo(
        array_map(static fn (Permission $permission): string => $permission->value, $permissions),
    );

    return $user->fresh() ?? $user;
}

/**
 * Идентификатор записи права из справочника развёртывания.
 */
function permissionId(Permission $permission): int
{
    return (int) PermissionRecord::findByName($permission->value, Permission::GUARD)->getKey();
}

/**
 * Аккаунт с системной ролью администратора.
 */
function administrator(): User
{
    applyDeploymentData();

    $administrator = User::factory()->withPassword()->create();
    $administrator->assignRole(Role::ADMINISTRATOR_ID);

    return $administrator->fresh() ?? $administrator;
}

/**
 * Строки файла-фикстуры, на которых правило статического анализа сообщило
 * об ошибке с этим идентификатором. Правила проверяются так же, как их
 * применяет проект: анализом файла-фикстуры. Сами фикстуры в анализируемые
 * пути не входят, поэтому их нарушения не мешают обычному прогону.
 *
 * @return array<int, int>
 */
function analysePHPStanFixture(string $fixture, string $identifier): array
{
    static $reports = [];

    if (! isset($reports[$fixture])) {
        $result = Process::path(base_path())
            ->timeout(300)
            ->run('vendor/bin/phpstan analyse --no-progress --error-format=json'
                .' --configuration=tests/Fixtures/PHPStan/phpstan-fixture.neon'
                .' tests/Fixtures/PHPStan/'.$fixture);

        $report = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);

        $reports[$fixture] = $report['files'][base_path('tests/Fixtures/PHPStan/'.$fixture)]['messages'] ?? [];
    }

    $lines = [];

    foreach ($reports[$fixture] as $message) {
        if (($message['identifier'] ?? null) === $identifier) {
            $lines[] = $message['line'];
        }
    }

    return $lines;
}

/**
 * Номер строки фикстуры, содержащей этот фрагмент кода.
 */
function phpstanFixtureLineOf(string $fixture, string $code): int
{
    $lines = file(base_path('tests/Fixtures/PHPStan/'.$fixture), FILE_IGNORE_NEW_LINES);

    foreach ($lines as $number => $line) {
        if (str_contains($line, $code)) {
            return $number + 1;
        }
    }

    throw new RuntimeException('Фрагмент не найден в фикстуре '.$fixture.': '.$code);
}

/**
 * Догрузка отложенной страницы: второй запрос, которым браузер забирает
 * настоящее содержимое вместо скелетона. Первый ответ приходит раскладкой
 * с заглушкой, поэтому `mount()` страницы выполняется только здесь —
 * и отказ по чужой записи приходит тоже отсюда.
 */
function loadDeferredPage(string $url): TestResponse
{
    $placeholder = test()->get($url);

    $placeholder->assertOk();

    $html = (string) $placeholder->getContent();
    $callAt = strpos($html, '__lazyLoad');

    if ($callAt === false) {
        throw new RuntimeException('Страница не отложена — догружать нечего: '.$url);
    }

    preg_match('/__lazyLoad\((?:&#039;|\x27)(?<params>[^&\x27]+)/', substr($html, $callAt), $call);

    $snapshotAt = strrpos(substr($html, 0, $callAt), 'wire:snapshot="');

    if ($snapshotAt === false || ! isset($call['params'])) {
        throw new RuntimeException('Заглушка не несёт снимка отложенного компонента: '.$url);
    }

    $snapshotFrom = $snapshotAt + strlen('wire:snapshot="');
    $snapshotTo = (int) strpos($html, '"', $snapshotFrom);

    return test()
        ->withHeaders(['X-Livewire' => '', 'Referer' => $url])
        ->postJson(Livewire::getUpdateUri(), [
            'components' => [[
                'snapshot' => html_entity_decode(substr($html, $snapshotFrom, $snapshotTo - $snapshotFrom), ENT_QUOTES),
                'updates' => [],
                'calls' => [['method' => '__lazyLoad', 'params' => [$call['params']]]],
            ]],
        ]);
}

/**
 * Разметка отложенной страницы, пришедшая догрузкой.
 */
function deferredPageHtml(string $url): string
{
    $content = loadDeferredPage($url);

    $content->assertOk();

    return (string) $content->json('components.0.effects.html');
}
