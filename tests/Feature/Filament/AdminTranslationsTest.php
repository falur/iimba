<?php

declare(strict_types=1);

use Illuminate\Support\Facades\App;

/**
 * Ключи языкового файла одной строкой: `actions.close.label`.
 *
 * @param  array<string, mixed>  $lines
 * @return array<int, string>
 */
function translationKeys(array $lines, string $prefix = ''): array
{
    $keys = [];

    foreach ($lines as $name => $value) {
        $key = $prefix === '' ? (string) $name : $prefix.'.'.$name;

        if (is_array($value)) {
            $keys = [...$keys, ...translationKeys(lines: $value, prefix: $key)];

            continue;
        }

        $keys[] = $key;
    }

    return $keys;
}

test('строки административной части переведены на русский, а не показаны ключом', function (string $namespace, string $package): void {
    App::setLocale('ru');

    $english = base_path('vendor/filament/'.$package.'/resources/lang/en');
    $groups = glob($english.'/{*.php,*/*.php,*/*/*.php}', GLOB_BRACE);

    expect($groups)->not->toBeFalse()->not->toBeEmpty();

    $untranslated = [];

    foreach ((array) $groups as $file) {
        // Часть строк лежит во вложенных каталогах, и группа у них
        // составная: `components/modal`.
        $group = substr(string: (string) $file, offset: strlen($english) + 1, length: -strlen('.php'));

        foreach (translationKeys(require $file) as $key) {
            $line = $namespace.'::'.$group.'.'.$key;

            if (__($line) === $line) {
                $untranslated[] = $line;
            }
        }
    }

    // Запасная локаль приложения тоже русская, поэтому ключ, которого нет
    // в русском переводе пакета, показывается пользователю сырым: недостающие
    // строки дописываются в `lang/vendor/<пространство>/ru`.
    expect($untranslated)->toBe([]);
})->with([
    ['filament', 'support'],
    ['filament-actions', 'actions'],
    ['filament-forms', 'forms'],
    ['filament-infolists', 'infolists'],
    ['filament-notifications', 'notifications'],
    ['filament-panels', 'filament'],
    ['filament-schemas', 'schemas'],
    ['filament-tables', 'tables'],
    ['filament-widgets', 'widgets'],
]);

test('страница административной части показывает русские подписи, а не ключи перевода', function (): void {
    applyDeploymentData();

    $this->actingAs(administrator())->get('/admin')
        ->assertOk()
        ->assertSeeText('Перейти к содержимому')
        ->assertDontSee('filament-panels::')
        ->assertDontSee('filament-tables::')
        ->assertDontSee('filament::components/');
});
