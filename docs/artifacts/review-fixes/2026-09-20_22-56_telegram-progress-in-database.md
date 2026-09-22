---
review: docs/artifacts/reviews/2026-09-20_22-49_telegram-progress-in-database.md
date: 2026-09-20 22:56
status: done
---

# Фиксы по ревью: прогресс телеграм-бота в PostgreSQL

## Применённые правки

| # | Замечание | Файлы | Тесты | Статус |
|---|-----------|-------|-------|--------|
| 1 | Длинное слово после «/start» валило запись строки и останавливало опрос | `app/Integrations/Telegram/TelegramMessengerProvider.php` | `tests/Feature/Telegram/BotPollingTest.php` (1 ✓), `tests/Feature/Telegram/TelegramLinkingTest.php` (1 ✓) | ✓ применено |
| 2 | Сроки новой задачи очереди не попали в проверку согласованности настроек | `app/Actions/Telegram/PruneBotUpdates.php`, `app/Actions/System/VerifyConfiguration.php` | `tests/Feature/ConfigurationVerificationTest.php` (1 ✓) | ✓ применено |

Что сделано по каждому пункту:

1. Разбор команды запуска вынесен в `startTokenOf()`: стартовый параметр длиннее предела
   Telegram в 64 знака кодом подключения быть не может, поэтому такой запуск остаётся
   приветствием с пустым токеном и записывается строкой как обычно. Пустое слово после команды
   по-прежнему даёт `null` — поведение не изменилось.
2. Срок задачи уборки приведён к 240 секундам — короче возврата задачи очередью (300 секунд
   на рабочем сервере) — и вместе со сроком блокировки уникальности добавлен в
   `VerifyConfiguration`: в перечень `QUEUE_JOB_TIMEOUTS` и в перечень блокировок
   `uniqueLocksOutliveJobs()`. Срок блокировки считается от срока задачи и остался длиннее её.

## Отклонённые находки

Отклонённых нет: обе находки подтвердились на коде.

## Финальная проверка

- **Тесты:** `docker compose exec -T app php artisan test --compact` — ✓ 1213 passed (4280 assertions)
- **Линтер:** `docker compose exec -T app vendor/bin/pint --format agent --test app tests database` — ✓ passed
- **Анализ:** `docker compose exec -T app composer types:check` — ✓ No errors
- **Настройки:** `docker compose exec -T app php artisan config:verify` — ✓ «Настройки согласованы»
- **Заметки:** нет
