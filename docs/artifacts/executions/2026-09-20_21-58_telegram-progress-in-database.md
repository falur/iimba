---
plan: docs/artifacts/plans/2026-09-20_21-44_telegram-progress-in-database.md
started: 2026-09-20 21:58
status: done
mode: main
current_phase: 4
finished: 2026-09-20 23:00
---

# Журнал выполнения: Прогресс телеграм-бота в PostgreSQL вместо кэша

Режим `main`, источник — `plan-execute.mode` в `docs/settings.yaml`. Фазы выполняет
и проверяет основной агент; делегация запрещена. Место выполнения — текущая ветка
`иимба.рф-work-2` по ответу пользователя.

Стратегия тестов — `phase_tests_final_checks`: тесты пишутся в своей фазе, в проверке фазы
запускается только затронутый ею набор, полный прогон со стилем и анализом — в финале.

## Фазы
| Фаза | Результат | Проверка | Статус |
|---|---|---|---|
| 1. Обновления бота в базе | Повтор не даёт ни второго ответа, ни второй строки; остановка не теряет событие; кэш в опросе не участвует; документы описывают новое устройство | `php artisan test --compact tests/Feature/Telegram tests/Feature/Integrations/MessengerProviderTest.php` | завершена, проверка пройдена |
| 2. Коды подключения в базе | Ссылка подключения живёт свой срок и переживает перезапуск и очистку Redis | `php artisan test --compact tests/Feature/Telegram/TelegramLinkingTest.php` | завершена, проверка пройдена |
| 3. Уборка старых строк | Таблицы держат рабочий объём, незавершённая работа остаётся видимой | `php artisan test --compact tests/Feature/Telegram/BotUpdatePruningTest.php` | завершена, проверка пройдена |
| 4. Финальная проверка | Обязательный набор проверок зелёный | `php artisan test --compact`, `vendor/bin/pint --format agent app tests`, `composer types:check` | завершена, проверка пройдена |

## Запуски
| Время | Исполнитель | Фаза | Результат | Файлы | Проверки |
|---|---|---|---|---|---|
| 22:20 | основной агент | 1 | выполнено, первый прогон дал 3 падения в `TelegramLinkingTest` | миграция и модель `TelegramUpdate` с фабрикой, `ReceivedBotUpdateData`, `BotUpdatesData`, `MessengerProvider` и его реализация, `PollBotUpdates`, `HandleBotUpdate`, `config/telegram.php`, `.env.example`, `docs/arch.md`, `docs/business/telegram.md`, три файла тестов | `php artisan test --compact tests/Feature/Telegram tests/Feature/Integrations/MessengerProviderTest.php` — 3 failed, 78 passed |
| 22:35 | основной агент | 1 | исправлено: доставка порции одним вызовом | `tests/Feature/Telegram/TelegramLinkingTest.php` | повторный прогон — 17 passed |
| 22:19 | основной агент | 1 | проверка фазы пройдена | — | `php artisan test --compact tests/Feature/Telegram tests/Feature/Integrations/MessengerProviderTest.php` — 81 passed (185 assertions); попутно `pint --format agent app tests` — passed, `composer types:check` — No errors |

| 22:22 | основной агент | 2 | выполнено | миграция и модель `TelegramLinkToken` с фабрикой, `App\Support\TelegramLinkTokens`, `tests/Feature/Telegram/TelegramLinkingTest.php` | `php artisan test --compact tests/Feature/Telegram/TelegramLinkingTest.php` — 20 passed (41 assertions) |
| 22:26 | основной агент | 3 | выполнено | `PruneBotUpdates`, `BotPruningResultData`, `routes/console.php`, `tests/Feature/QueueRoutingTest.php`, `tests/Feature/Telegram/BotUpdatePruningTest.php` | `php artisan test --compact tests/Feature/Telegram/BotUpdatePruningTest.php` — 4 passed (10 assertions) |

| 22:47 | основной агент | 4 | первый финальный прогон: тесты и стиль зелёные, анализ дал 2 ошибки | — | `php artisan test --compact` — 1210 passed; `pint` — passed; `composer types:check` — 2 errors в `PruneBotUpdates` |
| 22:52 | основной агент | 4 | исправлено: число удалённых строк берётся у построителя запросов | `app/Actions/Telegram/PruneBotUpdates.php` | повтор всего набора |

## Решения и блокеры

- **Повтор отбрасывается уникальностью, а запись идёт вложенной транзакцией.** На PostgreSQL
  отвергнутая вставка обрывает начатую транзакцию целиком, а точка сохранения оставляет её живой.
  Без неё тест с `RefreshDatabase`, который сам держит транзакцию, падал бы на следующем запросе.
- **`insertOrIgnore` не применялся.** Он требует массива атрибутов, а правила проекта разрешают
  массив только в фабриках и в массовом обновлении одним запросом. Запись идёт присваиванием
  свойств, повтор ловится исключением уникальности.
- **Тело обновления пишется с заменой непредставимых байтов, а не с исключением.** Иначе одно
  негодное обновление встало бы поперёк порции и повторялось бы бесконечно: строка не появилась бы,
  подтверждение не сдвинулось бы, круг падал бы заново.
- **Подделка HTTP-запроса правила накапливает.** `Http::fake()` не заменяет прежние правила,
  поэтому второй круг опроса в тесте получал ответ первого. Порция передаётся одним вызовом
  `deliver()` — это и ближе к действительности: Telegram отдаёт пачку целиком.
- **Выдача кода идёт транзакцией.** Гашение прежнего и создание нового разделены уникальностью
  `user_id`: между ними база не должна отвергнуть запись.
- **Просроченный код при обмене удаляется.** Он аккаунта не открывает и второй раз спрашивать
  о нём незачем; для вызывающего он по-прежнему неотличим от неизвестного.
- **Уборка возвращает Data-объект с двумя счётчиками, а не одно число.** Обновления и коды
  подключения живут своими сроками, и общая сумма в отчёте команды ничего не значит.
- **Срок хранения считается по `received_at`.** Именно его обслуживает индекс, заведённый
  под уборку; отметка разбора служит условием, а не мерой возраста.
- **Число удалённых строк берётся через `toBase()`.** У Eloquent `delete()` объявлен как `mixed`,
  и анализ уровня `max` не пропускал его в типизированное поле Data-объекта. Построитель запросов
  объявляет `int`; подавления ошибки и приведения типа не применялось.
- **Три теста `TelegramLinkingTest` переписаны, а не удалены.** «Подряд идущие обращения второго
  ответа не вызывают» и «придержанный паузой запуск ссылку не гасит» проверяли снятую паузу;
  на их месте — проверка защиты уникальностью, проверка двух ответов на два разных запуска
  и проверка того, что запуск без токена ссылку не гасит.

## Изменения в документации

- `docs/arch.md`: перечень моделей пополнен `TelegramUpdate` и `TelegramLinkToken`; во «Владении
  данными» токены подключения переведены на PostgreSQL и добавлена строка об обновлениях бота;
  в перечень задач расписания добавлена суточная уборка; раздел об опросе переписан — запись
  до разбора, подтверждение из наибольшего номера, защита уникальностью, дообработка
  после перезапуска.
- `docs/business/telegram.md`: назван срок жизни ссылки — месяц — и сказано, что запуск
  по использованной, просроченной или неизвестной ссылке отвечает приветствием, а не отказом.
- Убраны оставшиеся от вебхука неточности в комментариях `config/telegram.php`, `.env.example`,
  `App\Enums\BotUpdateKind` и `App\Data\Telegram\BotUpdateData`: секретного заголовка вебхука
  в проекте больше нет.

## Финальная проверка

| Команда | Результат |
|---|---|
| `docker compose exec -T app php artisan test --compact` | 1210 passed (4271 assertions), 181.35s |
| `docker compose exec -T app vendor/bin/pint --format agent app tests` | passed |
| `docker compose exec -T -e COMPOSER_PROCESS_TIMEOUT=0 app composer types:check` | No errors |

`composer types:check` запускается с `COMPOSER_PROCESS_TIMEOUT=0`: анализ идёт дольше
умолчательных 300 секунд Composer, и отдельный запуск падал по этому сроку. Цель `make qa`
снимает его сама.

Миграции применены локально: `php artisan migrate` создала `telegram_updates`
и `telegram_link_tokens`. Справочных данных версия не добавляет — `update:migrate` не требуется.
