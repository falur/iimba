---
plan: docs/artifacts/plans/2026-09-15_16-52_queue-domain-split.md
started: 2026-09-15 17:38
status: done
mode: main
current_phase: 4
finished: 2026-09-15 17:55
---

# Журнал выполнения: Разделение очереди на доменные потоки и перевод расписания на очереди

## Фазы

| Фаза | Результат | Проверка | Статус |
|---|---|---|---|
| 1. Правило об именах очередей и разведение медийных задач | Медийные задачи уходят в `images` и `video`, письмо остаётся в `default`, у каждой очереди свой супервизор | `--filter=QueueRouting`, `--filter=MediaJobTimeouts`, `config:verify` | passed |
| 2. Правило о расписании и синхронизации каталогов в доменных очередях | Каталоги синхронизируются воркерами доменных очередей | `--filter=QueueRouting`, `--filter="ModelSync\|ChatModelSync"` | passed |
| 3. Служебные задачи расписания в очереди `default` | Расписание состоит из постановок в очередь и снимка метрик | `--filter=QueueRouting`, `--filter="ConfigurationVerification\|AbandonedMediaGenerations"`, `config:verify` | passed |
| 4. Описание устройства и эксплуатации | `docs/arch.md` и `docs/deploy.md` соответствуют коду | `make qa` | passed |

## Запуски

| Время | Исполнитель | Фаза | Результат | Файлы | Проверки |
|---|---|---|---|---|---|
| 17:38–17:52 | основной агент | 1 | completed | `app/Enums/QueueName.php` (создан), `docs/rules.md`, `app/Actions/{Image/RunImageGeneration,Image/PollImageGeneration,Video/RunVideoGeneration,Video/PollVideoGeneration}.php`, `config/horizon.php`, `tests/Feature/QueueRoutingTest.php` (создан), `tests/Feature/ConfigurationVerificationTest.php` | `test --filter=QueueRouting` — 6 passed; `test --filter=MediaJobTimeouts` — 5 passed; `config:verify` — «Настройки согласованы»; `pint` — чисто; `types:check` — no errors |
| 17:52–18:05 | основной агент | 2 | completed | `docs/rules.md`, `app/Actions/{Chat/SyncChatModels,Image/SyncImageModels,Video/SyncVideoModels}.php`, `routes/console.php`, `tests/Feature/QueueRoutingTest.php`, `tests/Feature/Image/ImageModelSyncTest.php`, `tests/Feature/Video/VideoModelSyncTest.php` | `test --filter=QueueRouting` — 18 passed; `test --filter="ModelSync|ChatModelSync"` — 63 passed; `schedule:list` — события видны по именам `chat-models:sync`, `image-models:sync`, `video-models:sync`; `pint` — passed; `types:check` — no errors |
| 18:05–18:22 | основной агент | 3 | completed | `app/Actions/{Media/ResumeAbandonedMediaGenerations,Billing/CloseExpiredHolds,Billing/ReconcileMediaCharges,System/VerifyConfiguration}.php`, `routes/console.php`, `tests/Feature/QueueRoutingTest.php`, `tests/Feature/AbandonedMediaGenerationsTest.php` | `test --filter=QueueRouting` — 28 passed; `test --filter="ConfigurationVerification|AbandonedMediaGenerations"` — 18 passed; `config:verify` — «Настройки согласованы»; `schedule:list` — все шесть событий по именам, `horizon:snapshot` остался командой; `pint` — passed; `types:check` — no errors |
| 18:22–18:35 | основной агент | 4 | completed | `docs/arch.md`, `docs/deploy.md` | `make qa` — Pint, PHPStan (level max), 708 тестов, `composer validate --strict`, `composer audit --locked` — всё зелено |

## Решения и блокеры

- Фаза 3: проверку «блокировка уникальности переживает саму задачу» в `VerifyConfiguration` нельзя уронить из теста — оба срока заданы константами класса, а не окружением, поэтому отдельного сценария расхождения в `ConfigurationVerificationTest` не появилось. Опровержимая проверка того же инварианта живёт в `QueueRoutingTest` и покрывает все шесть задач расписания.
- Фаза 3: «расширенный перечень сроков» в `ConfigurationVerificationTest` отдельным сценарием не изолируется: самая долгая задача расписания (240 с у суточной сверки) совпадает по сроку с самой долгой медийной (240 с у опроса), и промежутка, который ловил бы только новый список, нет.

- Фаза 2: проверка «срок задачи синхронизации больше суммарного таймаута её запросов к каталогу» считает по два запроса `fal.timeouts.catalog` на порцию кодов — метаданные и цены (`FalMediaProvider::fetchBatch()`), — а не один, как названо в плане. Инвариант плана от этого только строже и выполняется: 2 × 30 с < 120 с. Настройки не менялись.

- Фаза 1: `maxProcesses` убран из `horizon.defaults` и задаётся только окружениями — так велит план («`environments` задаёт только потолок процессов и параметры сглаживания»); в `defaults` остались общие параметры, включая `minProcesses: 1`.
- Фаза 1: в `ConfigurationVerificationTest` переименован `supervisor-1` → `supervisor-default` — прямое следствие переименования супервизоров в этой же фазе. Расширение перечня сроков в этом тесте остаётся за фазой 3, как и написано в плане.

- Режим выполнения — `main`: задан `plan-execute.mode: main` в `docs/settings.yaml`, явного режима в вызове не было.
- Место работы — текущая ветка `main`: выбор пользователя.
- Вход скилу дан путём к ревью `docs/artifacts/plan-reviews/2026-09-15_17-02_queue-domain-split.md` (score 100, status ready); исполняется названный им план.

## Изменения в документации

- `docs/arch.md`: поток генерации называет доменную очередь задачи; сторож выполняется воркером, а не процессом расписания; «Владение данными» описывает четыре очереди с супервизором на каждую, расписание, которое только ставит задачи, и снимок метрик как единственное исключение (фаза 4).
- `docs/deploy.md`: служба `horizon` перечисляет четыре очереди, служба `scheduler` работы не выполняет; в «Ручные шаги по версиям» добавлен раздел «2026-09-15 — доменные очереди и расписание на очередях» с расчётом памяти под воркеры и отсутствием ручных действий при выкате (фаза 4).

- `docs/rules.md`, раздел «Actions»: правило о расписании переписано — событие ставит задачу `Schedule::call()` с внедрением Action и именуется сигнатурой одноимённой команды; задача расписания уникальна (`ShouldBeUnique`, `getJobUniqueId()`, `getJobUniqueFor()`); `Schedule::command()` остаётся за командами, обслуживающими саму очередь, строковая сигнатура по-прежнему запрещена (фаза 2).

- `docs/rules.md`, раздел «Actions»: новый пункт — имя очереди задаётся значением `App\Enums\QueueName`, строкового литерала имени очереди нет ни в Action, ни в `config/horizon.php` (фаза 1).

## Финальная проверка

`make qa` (`docker compose run --rm app composer qa`), 2026-09-15 17:55:

| Команда | Результат |
|---|---|
| `php artisan config:clear` | ok |
| `vendor/bin/pint --test` | passed |
| `composer types:check` (PHPStan level max) | no errors |
| `php artisan test` | 708 passed, 2444 assertions, 181.41s |
| `composer validate --strict` | `./composer.json` is valid |
| `composer audit --locked` | No security vulnerability advisories found |

Отдельно на рабочих настройках очереди: `php artisan config:verify` — «Настройки согласованы»; `php artisan schedule:list` — шесть событий расписания видны по именам своих команд, `horizon:snapshot` остался единственной командой расписания.

Незакрытых блокеров нет. Изменения не закоммичены.
