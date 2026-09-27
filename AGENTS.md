# ИИмба

Мультимедиа-студия с использованием нейросетей (иимба.рф): чаты с LLM, генерация изображений,
видео и аудио, редактор изображений. Редакторы видео и аудио планируются. Позиционирование
продукта закреплено в `docs/business/about.md`. Оплата чатов и генераций — в рублях
с внутреннего баланса. Монолит на Laravel + Livewire + Filament,
PostgreSQL, Redis с Horizon, медиа в S3-совместимом хранилище.

## Читай до начала работы

Прочитай эти документы и следуй им.

- [docs/rules.md](docs/rules.md) — действующие правила проекта: обязательные команды, типизация,
  работа с деньгами, базой, секретами и провайдерами.
- [docs/arch.md](docs/arch.md) — устройство проекта: слои, ответственность, направления зависимостей,
  ключевые потоки и владение данными.
- [docs/references.md](docs/references.md) — индекс эталонов кода.
- [docs/deploy.md](docs/deploy.md) — шаги выката и ручные действия с окружением по версиям.
- [docs/artifacts/project-starts/2026-09-03_13-13_iimba-ai-aggregator.md](docs/artifacts/project-starts/2026-09-03_13-13_iimba-ai-aggregator.md)
  — стартовый бриф: требования, границы, подтверждённый стек и открытые вопросы.

## Запуск и команды

Локальная разработка идёт только в Docker: ни PHP, ни Composer, ни Node, ни PostgreSQL
на хосте не нужны. Единственный вход — `Makefile`, `make help` показывает все цели.

Локальный стек целиком описан каталогом `docker/dev`; на рабочем сервере он не используется.
Адрес `docker/dev/compose.yaml` задан переменной `COMPOSE_FILE` в `.env`, поэтому
`docker compose …` работает из корня проекта без флага `-f`.

Стек: nginx с приложением, PostgreSQL, Redis, Horizon, Node с Vite, перехватчик почты mailpit
и объектное хранилище minio.
Наружу письма не уходят: всё отправленное приложением видно в веб-интерфейсе перехватчика
на `http://localhost:${MAILPIT_UI_PORT}` (по умолчанию `8025`, в этом окружении `7825`).

Медиа локально лежат в minio — том же S3-протоколе, которым приложение ходит в Timeweb Object
Storage на рабочем сервере: загрузка файлов проверяется до выката, а не после. Бакет создаётся
разовой службой `minio-bucket` при подъёме стека, его панель — на `http://localhost:${MINIO_UI_PORT}`
(по умолчанию `9001`). Учётные данные хранилища задаются `AWS_ACCESS_KEY_ID` и
`AWS_SECRET_ACCESS_KEY`: ими же поднимается сам minio. Адрес `AWS_URL` обязан совпадать
с `FORWARD_MINIO_PORT` — по нему браузер забирает медиа, и их разъезд оставит картинки битыми.
Образы minio берутся с quay.io: в Docker Hub каталог закрыт.

- `make init` — поднять проект с нуля: образ, сервисы, зависимости, база, ассеты.
- `make up` / `make down` — запустить и остановить стек; данные PostgreSQL и Redis живут в томах.
- `make dev` — Vite dev-сервер в контейнере Node.
- `make qa` — все обязательные проверки внутри контейнера: Pint, PHPStan, Pest, `composer validate --strict` и `composer audit --locked`. Тот же набор выполняет CI.
- `make artisan ARGS="…"`, `make composer ARGS="…"`, `make npm ARGS="…"` — произвольная команда.
- `make fresh` — пересоздать базу вместе со справочными данными.
- `make logs`, `make shell`, `make psql`, `make redis` — логи и консоли.

Команды из `docs/rules.md` запускай через эти цели, а не напрямую на хосте: `vendor/bin/pint`
и `php artisan test` вне контейнера работают на другом PHP и другой базе.

MCP-сервер Laravel Boost тоже работает через контейнер: в `.mcp.json` команда `docker compose exec -T app php artisan boost:mcp`. На хосте PHP 8.4, проекту нужен 8.5, поэтому прямой запуск `php artisan boost:mcp` падает на проверке платформы. После `php artisan boost:install` проверь, не вернулась ли в `.mcp.json` команда `php`.

`docs/rules.md` — единственный владелец правил проекта. Каталог `.ai/rules` в этом проекте
не используется. Если рекомендация ниже расходится с `docs/rules.md`, действует `docs/rules.md`.

Блок ниже сгенерирован Laravel Boost и перезаписывается командой `composer boost:update`;
правки в нём не сохраняются.

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application running on PHP 8.5. You are an expert with the Laravel ecosystem. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Правила проекта

- Правила этого приложения живут в `docs/rules.md`, устройство — в `docs/arch.md`, требования — в карточках `docs/business/`. Прочитай `docs/rules.md` до первой правки кода.
- При расхождении этих указаний с `docs/rules.md` действует `docs/rules.md`.
- Каталог `.ai/rules` в проекте не используется; правила записываются в `docs/rules.md` вручную.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Не описывай структуру данных массивом: array shape в PHPDoc, ассоциативные массивы и кортежи запрещены — заводи класс `spatie/laravel-data`. Для однородного списка или словаря указывай параметризованный тип: `array<int, string>`, `array<string, int>`.
- Каждый PHP-файл начинается с `declare(strict_types=1);`, классы объявляются `final`, кроме явных точек расширения фреймворка.

=== deployments rules ===

# Deployment

- Приложение размещается в РФ на собственной инфраструктуре: nginx, PostgreSQL, Redis с Horizon, медиа в Timeweb Object Storage. Laravel Cloud не используется.
- Развёртывание применяет и миграции схемы, и обновления справочных данных: `php artisan migrate` и `php artisan update:migrate`. Одной команды недостаточно.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- Для новой модели создавай фабрику. Сидеры заводи только для демонстрационных и тестовых данных: справочные данные приложения создаются update-миграцией в `database/updates` командой `php artisan update:make`.
- Модель описывает запись: поля, касты, связи и ответы о её собственном состоянии. Бизнес-логика, проверки прав, фасады и обращения к запросу в модель не попадают.

## APIs & Eloquent Resources

- Между слоями передавай объекты `spatie/laravel-data`, а не массивы. Eloquent API Resources в этом проекте не используются; форму ответа задаёт Data-объект.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== livewire/core rules ===

# Livewire

- Livewire allows you to build dynamic, reactive interfaces in PHP without writing JavaScript.
- You can use Alpine.js for client-side interactions instead of JavaScript frameworks.
- Keep state server-side so the UI reflects it.
- Валидируй ввод в самом компоненте атрибутами `#[Validate]`, права проверяй Policy или middleware, а бизнес-операцию выполняй классом из `app/Actions`. Классы Actions прав не проверяют и формат ввода не валидируют.
- У Livewire-компонента нет конструктора: зависимости получай параметрами `boot()`, `mount()` или метода-действия — их вызывает контейнер. Фасады и хелперы вроде `auth()` и `request()` не используй.

=== pint/core rules ===

# Laravel Pint Code Formatter

- Проект работает только в Docker: запускай Pint через `make` или `docker compose exec -T app`, а не на хосте.
- Стиль проверяет CI шагом `composer qa`. Отдельного обязательного прогона Pint после правки нет: когда приводить стиль, решает тот, кто делает изменение.
- Команда: `docker compose exec -T app vendor/bin/pint --format agent app tests`. Флаг `--dirty` внутри контейнера недоступен — git там не установлен, Pint отвечает «The [--dirty] option is only available when using Git», — поэтому передавай пути.
- Правила Pint не отключай комментариями и не добавляй исключения в `pint.json` без согласования.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Тесты запускаются в контейнере: `docker compose exec -T app php artisan test --compact`. Узкий набор — путь к файлу или `--filter=<имя>`.
- Весь обязательный набор проверок выполняет CI; локально его целиком запускает цель `make qa`. Когда прогонять тесты во время работы, решает тот, кто делает изменение.

</laravel-boost-guidelines>
