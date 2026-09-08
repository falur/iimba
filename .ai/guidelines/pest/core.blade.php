@php
/** @var \Laravel\Boost\Install\GuidelineAssist $assist */
@endphp
@scoped(['tests/**'])
# Pest

- This project uses Pest. Create tests with `{{ $assist->artisanCommand('make:test --pest {name}') }}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Тесты запускаются в контейнере: `docker compose exec -T app php artisan test --compact`; весь набор проверок — цель `make qa`.
- Во время работы прогоняй узкий набор: путь к файлу или `--filter=<имя>`. После изменения теста прогоняй его заново.
- Перед завершением изменения сам запусти `composer qa` целиком — она включает Pint, PHPStan, Pest, `composer validate --strict` и `composer audit --locked`. Не перекладывай полный прогон на пользователя.
@endscoped
