# PHP

@php
/** @var \Laravel\Boost\Install\GuidelineAssist $assist */
@endphp
- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
@if(empty($assist->enums()) || !preg_match('/^\s*case\s+[A-Z][A-Z0-9_]{2,}/m', $assist->enumContents()))
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
@else
- Follow existing application Enum naming conventions.
@endif
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Не описывай структуру данных массивом: array shape в PHPDoc, ассоциативные массивы и кортежи запрещены — заводи класс `spatie/laravel-data`. Для однородного списка или словаря указывай параметризованный тип: `array<int, string>`, `array<string, int>`.
- Каждый PHP-файл начинается с `declare(strict_types=1);`, классы объявляются `final`, кроме явных точек расширения фреймворка.
