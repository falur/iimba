---
date: 2026-09-27 15:00
status: done
---

# Just do it: реквизиты на странице контактов

## Запрос
На `/contacts` в разделе «Реквизиты» оставить только ОГРНИП и ИНН.

## Учтённый контекст
- `AGENTS.md`, `docs/rules.md`, `docs/arch.md` — инструкции и устройство проекта.
- `docs/references.md`, `docs/deploy.md`, `docs/artifacts/project-starts/2026-09-03_13-13_iimba-ai-aggregator.md` — обязательный контекст проекта.
- `resources/views/livewire/contacts.blade.php` — изменяемая страница.
- `tests/Feature/PublicPagesTest.php` — существующая проверка страницы контактов.

## Что сделано
| # | Действие или файл | Результат |
|---|-------------------|-----------|
| 1 | `resources/views/livewire/contacts.blade.php` | В разделе «Реквизиты» оставлены только ОГРНИП и ИНН с прежними значениями. |

## Проверки
| Команда или сценарий | Результат | Заметки |
|----------------------|-----------|---------|
| Проверка строк таблицы в шаблоне | ✓ | Ровно две строки: ОГРНИП и ИНН. |
| `git diff --check` | ✓ | Ошибок форматирования нет. |
| `docker compose exec -T app php artisan test --compact tests/Feature/PublicPagesTest.php` | ✓ | 13 тестов, 40 утверждений. |
| `make artisan ARGS='test --compact tests/Feature/PublicPagesTest.php'` | ✗ | Запуск остановился до тестов: MinIO не стартует из-за `Permission denied` на `.root_user`; тесты успешно запущены в работающем контейнере `app`. |

## Осталось
Ничего по запросу. Ошибка запуска MinIO не связана с изменением страницы.
