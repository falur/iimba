---
date: 2026-09-08 15:15
source: text
status: done
---

# Фикс: каталог `docker/dev`, единая команда `composer qa` и workflow `ci`

## Контекст
Три пункта от пользователя: перенести `compose.yaml` в каталог `docker` и явно обозначить его как окружение разработки; объединить `composer test` и `composer ci:check` в одну команду `qa`, которая проверяет всё, включая CI; переименовать GitHub-workflow в `ci`. Следующим сообщением пользователь уточнил форму первого пункта: перенести в `dev` всё содержимое `docker`, а сам compose-файл оставить там без суффикса `.dev`. Прочитаны `docs/rules.md`, `docs/arch.md` и `docs/references.md` (эталонов пока нет). Изменение инфраструктурное: слоёв приложения, бизнес-правил и карточек `docs/business/` не касается. Учтено правило проекта «работа только в Docker»: команды агентов и MCP-сервер вызывают `docker compose` из корня без флагов, поэтому перенос файлов должен остаться для них незаметным.

## Что изменено
| # | Файл | Что изменено | Зачем |
|---|------|--------------|-------|
| 1 | `compose.yaml` → `docker/dev/compose.yaml` | Файл перенесён в новый каталог окружения; пути пересчитаны (`context: ../..`, `dockerfile: docker/dev/Dockerfile`, `../..:/var/www/html`, `./nginx/…`, `./pgsql/…`); добавлен заголовочный комментарий про назначение каталога | Локальный стек описан одним каталогом, имя каталога отделяет его от рабочего сервера, а имя файла остаётся обычным `compose.yaml` |
| 2 | `docker/{Dockerfile,php.ini,php-fpm.conf,php-fpm-pool.conf,nginx,pgsql}` → `docker/dev/…` | Всё содержимое `docker` перенесено в `docker/dev`; в `Dockerfile` пути `COPY` стали `docker/dev/…` | Каталог `docker` остаётся местом для будущих окружений, а `docker/dev` целиком принадлежит разработке |
| 3 | `.env.example`, `.env` | Добавлена `COMPOSE_FILE=docker/dev/compose.yaml` с комментарием | `docker compose …` из корня продолжает работать без `-f`: этим вызовом пользуются `.mcp.json`, правила Pint и Pest |
| 4 | `Makefile` | `DC := docker compose -f docker/dev/compose.yaml --env-file .env`; цели `test` и `check` заменены одной `qa` | Цель не зависит от содержимого `.env`; `--env-file` нужен потому, что иначе compose ищет `.env` рядом с файлом стека, а не в корне |
| 5 | `composer.json` | Скрипты `test` и `ci:check` заменены одним `qa`: `config:clear`, `lint:check`, `types:check`, `artisan test`, `validate --strict`, `audit --locked` | Один набор обязательных проверок для разработчика и для CI |
| 6 | `.github/workflows/tests.yml` → `.github/workflows/ci.yml` | `name: ci`, job `qa`, шаг «Run QA checks» вызывает `composer qa` | Имя workflow отражает назначение, CI гоняет ту же команду, что и разработчик |
| 7 | `docs/rules.md` | «Обязательные проверки»: `composer test` → `composer qa` с перечнем входящих шагов; отдельные пункты про `validate` и `audit` свёрнуты в один про уровень уязвимости | Правило описывает действующую команду |
| 8 | `AGENTS.md` | Раздел «Запуск и команды»: абзац о каталоге `docker/dev` и переменной `COMPOSE_FILE`; `make test` и `make check` заменены на `make qa` | Точка входа для агентов и разработчика описывает новое устройство |
| 9 | `.ai/guidelines/pest/core.blade.php`, `CLAUDE.md`, `AGENTS.md` | В блоке Boost: полный прогон — `composer qa`, набор проверок — цель `make qa` | Источник гайдлайна и обе сгенерированные копии приведены к одному тексту |

## Тесты и проверки
| Команда | Результат | Заметки |
|---------|-----------|---------|
| `docker compose … config` против `config` прежнего корневого `compose.yaml` | ✓ | Разница ровно в трёх переехавших путях (`dockerfile`, конфиг nginx, скрипт инициализации PostgreSQL); контекст сборки, порты, переменные и тома не изменились |
| `docker compose config` из корня без флагов | ✓ | Совпадает с прогоном по флагам `Makefile`: `COMPOSE_FILE` из `.env` читается, интерполяция берёт корневой `.env` |
| `docker compose … build app` | ✓ | Сборка с `context: ../..` и новыми путями `COPY` проходит, `Image iimba/app Built` |
| `docker compose … up -d` | ✓ | Стек пересоздан под новые адреса примонтированных конфигов; все сервисы подняты, `pgsql`, `redis` и `mailpit` здоровы |
| `curl http://localhost:8085/` | ✓ | HTTP 200: nginx читает конфиг с нового пути, приложение отвечает |
| `make qa` | ✓ | Pint, PHPStan max, 662 теста (2353 утверждения, 101.47 с), `./composer.json is valid`, `No security vulnerability advisories found`; код возврата 0 |
| `git diff --check` | ✓ | Без ошибок |

Отдельный автотест не добавлялся: изменены только состав команд проверки и расположение описания локального стека — поведение приложения не менялось, а проверкой служат зелёный прогон `make qa`, поднятый стек и сверка разрешённого конфига compose.

## Открытые вопросы
Нет. Не закоммичено.

- Переменная `COMPOSE_FILE` добавлена и в локальный `.env`; на других машинах её нужно взять из `.env.example`, иначе `docker compose` из корня не найдёт файл стека.
- Имя проверки в GitHub меняется с `tests / ci` на `ci / qa`: если у ветки `main` настроены обязательные проверки, их список нужно обновить в настройках репозитория.
- Контейнер `app` пересоздан, поэтому MCP-сервер Laravel Boost (`docker compose exec -T app php artisan boost:mcp`) в текущей сессии отвалился; он поднимется при следующем запуске сессии.
