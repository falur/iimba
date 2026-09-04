---
date: 2026-09-04 17:25
status: done
---

# Just do it: русская локаль и московский часовой пояс

## Запрос
Поправить язык на русский везде и часовой пояс на Московский. Уточнения по ходу работы:
комментарии в `config/app.php` оставить исходными, меняются только значения; отдельные тесты
на локаль не нужны, чтобы не мешать возможной многоязычности.

## Учтённый контекст
- `AGENTS.md`, `docs/rules.md` — обязательные проверки, запуск только через Docker, правило
  «новая переменная окружения добавляется в `.env.example`», `env()` только в `config/`.
- `config/app.php`, `.env`, `.env.example` — текущие локаль и часовой пояс.
- `app/Filament/**`, `app/Livewire/**`, `resources/views/**` — свои строки интерфейса уже
  написаны по-русски, английскими оставались только строки фреймворка и пакетов.
- `vendor/filament/*/resources/lang/ru`, `vendor/tallstackui/tallstackui/lang` — наличие готовых
  переводов: у Filament русские есть, у TallStackUI нет.
- `compose.yaml`, `docker/Dockerfile`, `docker/php.ini` — часовой пояс контейнеров и PostgreSQL.

## Что сделано
| # | Действие или файл | Результат |
|---|-------------------|-----------|
| 1 | `config/app.php` | `locale` и `fallback_locale` — `ru`, `faker_locale` — `ru_RU`, `timezone` — `env('APP_TIMEZONE', 'Europe/Moscow')`. Комментарии оставлены исходными |
| 2 | `.env`, `.env.example` | `APP_TIMEZONE=Europe/Moscow`, `APP_LOCALE=ru`, `APP_FALLBACK_LOCALE=ru`, `APP_FAKER_LOCALE=ru_RU` |
| 3 | `lang/ru/validation.php` | Полный русский перевод сообщений валидации Laravel 13, включая новые правила (`any_of`, `array_keys`, `contains`, `encoding`, `in_array_keys`, `list`) |
| 4 | `lang/ru/auth.php`, `lang/ru/passwords.php`, `lang/ru/pagination.php` | Русские сообщения входа, восстановления пароля и постраничной навигации |
| 5 | `lang/ru.json` | Строки писем Laravel: «Здравствуйте!», «С уважением,», «Все права защищены.», текст запасной ссылки |
| 6 | `lang/vendor/ts-ui/ru/messages.php` | Русский перевод TallStackUI (пакет русского не содержит): тосты, диалоги, таблицы, загрузка файлов, календарь, редактор. Набор ключей сверен с английским файлом — расхождений нет |
| 7 | `compose.yaml` | `TZ: ${APP_TIMEZONE:-Europe/Moscow}` для app, nginx, horizon, pgsql, redis, mailpit, node; серверу PostgreSQL часовой пояс задан флагом `-c timezone=…`, потому что в уже созданном томе `postgresql.conf` не перегенерируется |
| 8 | `docker/Dockerfile` | Добавлен пакет `tzdata`: без него Alpine игнорирует `TZ` |
| 9 | `docker/php.ini` | `date.timezone = Europe/Moscow` для кода вне контекста приложения |

Переводы Filament подключились сами: пакеты содержат русские файлы и берут язык из локали приложения.

## Проверки
| Команда или сценарий | Результат | Заметки |
|----------------------|-----------|---------|
| `docker compose run --rm app composer test` | ✓ | Pint, PHPStan уровня max и 105 тестов Pest — без ошибок |
| `docker compose config --quiet` | ✓ | `compose.yaml` корректен |
| `docker compose build app && docker compose up -d` | ✓ | Образ пересобран с `tzdata`, сервисы перезапущены |
| `date` в контейнерах app и nginx | ✓ | `MSK`, `date_default_timezone_get()` — `Europe/Moscow` |
| `show timezone; select now();` в PostgreSQL | ✓ | `Europe/Moscow`, `2026-09-04 17:41:18+03` |
| Разовая проверка через `php artisan tinker` | ✓ | Локаль `ru`; `Удалить` (Filament), `Отмена` (TallStackUI), `С уважением,` (письма), `4 сентября 2026` (Carbon), «Поле email должно содержать корректный адрес почты.» (валидация) |

## Осталось
- Интерфейс Horizon остаётся англоязычным: пакет `laravel/horizon` переводов не содержит,
  строки зашиты в собранные ассеты. Отдельная задача, если это понадобится.
- Колонки дат объявлены как `timestamp without time zone`, значение пишет приложение. Записи,
  сделанные до этого изменения, лежали в UTC, а читаются теперь как московское время, то есть
  выглядят на 3 часа позже. В локальной базе это несущественно; для боевой базы понадобилась бы
  разовая конвертация, но её пока нет.
- Многоязычность не закрыта: структура `lang/<locale>` штатная, второй язык добавляется
  каталогом переводов и переключением локали.
