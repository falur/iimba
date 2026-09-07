<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Spatie\Permission\Models\Permission as PermissionRecord;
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
 * Байты изображения PNG заданного размера. Фактический размер результата
 * приложение читает из самого файла, поэтому подделка провайдера обязана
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
