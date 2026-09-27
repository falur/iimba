---
date: 2026-09-27 14:38
status: done
---

# Just do it: расширить каталог чат-моделей по задаче #26

## Запрос
Добавить в чаты лучшие модели, перечисленные в GitHub issue #26, и проверить модели других провайдеров.

## Учтённый контекст
- `AGENTS.md`, `docs/rules.md`, `docs/arch.md` — правила и устройство проекта.
- `docs/references.md`, `docs/deploy.md`, стартовый бриф — обязательный контекст проекта.
- `docs/business/models.md`, `docs/business/chats.md` — правила каталога и чатов.
- `config/openrouter.php`, `app/Actions/Chat/SyncChatModels.php` — перечень и синхронизация моделей.
- GitHub issue #26 — список семейств моделей из запроса.
- Публичный каталог `https://openrouter.ai/api/v1/models` — проверка точных кодов, текстового выхода, окна контекста и цен на 2026-09-27.
- `tests/Feature/ChatModelSyncTest.php` — существующий сценарий импорта.

## Что сделано
| # | Действие или файл | Результат |
|---|-------------------|-----------|
| 1 | Исследование каталога | Установлено, что перечень кодов задан в `config/openrouter.php`, новые записи появляются после синхронизации и изначально выключены. |
| 2 | `config/openrouter.php` | Добавлены 10 кодов: Claude Fable 5.1, Opus 5.5; GPT-6 Astra, Sol, Luna; DeepSeek V4.1 Flash, Qwen3.8 Max Prime, Grok 4.7, Kimi K3, Mistral Medium 3.5. Claude Sonnet 5, GPT-5.6 Terra и Gemini 3.8 Flash уже были в перечне. |
| 3 | `tests/Feature/ChatModelSyncTest.php` | Добавлен тест импорта моделей основных провайдеров через синхронизацию. |

## Проверки
| Команда или сценарий | Результат | Заметки |
|----------------------|-----------|---------|
| `git status --short` | ✓ | Рабочая директория до изменений чистая. |
| Каталог OpenRouter `/api/v1/models` | ✓ | Все 10 новых кодов присутствуют, отвечают текстом и имеют положительные цены и окно контекста. |
| `docker compose exec -T app php artisan test --compact tests/Feature/ChatModelSyncTest.php` | ✓ | 12 тестов, 68 проверок. |
| `docker compose exec -T app composer qa` | ✗ | Pint и PHPStan прошли; общий Pest: 1934 прошли, 12 упали вне каталога чатов (в частности очередь `retry_after`, Vite manifest). |
| `docker compose exec -T app composer validate --strict` | ✓ | `composer.json` корректен. |
| `docker compose exec -T app composer audit --locked` | ✓ | Уязвимостей не найдено. |
| `git diff --check` | ✓ | Ошибок пробелов нет. |

## Осталось
Для появления новых записей в конкретном окружении нужна ближайшая синхронизация `chat-models:sync`; новые записи создаются выключенными и включаются администратором. Полный `make up` в этой локальной среде не проходит из-за `Permission denied` у тома MinIO; приложение запущено отдельно для проверок. Общий Pest остаётся красным по несвязанным настройкам окружения и тестам других разделов.
