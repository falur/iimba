---
review: docs/artifacts/reviews/2026-09-21_21-16_audio-source-modes.md
date: 2026-09-21 21:23
status: done
---

# Фиксы по ревью: аудио — режимы с исходным файлом (четвёртое)

## Применённые правки

| # | Замечание | Файлы | Тесты | Статус |
|---|-----------|-------|-------|--------|
| 1 | Суточная сверка двухступенчатой озвучки видит счёт только второй ступени: идентификатор подготовки выбрасывался, фактическая себестоимость занижалась, а на длинном образце сверка возвращала пользователю стоимость подготовки | `app/Data/Provider/MediaPreparationResultData.php` (новый), `app/Data/Provider/MediaSubmissionData.php`, `app/Integrations/Fal/FalMediaProvider.php`, `app/Actions/Audio/RunAudioGeneration.php`, `database/migrations/2026_09_21_211902_add_preparation_request_id_to_audio_generations.php` (новая), `app/Models/AudioGeneration.php`, `app/Models/ImageGeneration.php`, `app/Models/VideoGeneration.php`, `app/Actions/Billing/ReconcileMediaCharges.php`, `docs/arch.md` | `tests/Feature/Billing/MediaChargeReconciliationTest.php` (3 ✓), `tests/Feature/Audio/AudioVoiceSampleTest.php` (9 ✓) | ✓ применено |

### Что именно сделано

- `prepare()` в слое интеграций возвращает не голое значение, а `MediaPreparationResultData` —
  результат ступени вместе с идентификатором её запроса у провайдера. Само промежуточное
  значение по-прежнему нигде не сохраняется.
- `MediaSubmissionData` получила `preparationRequestId`; у одноступенчатого запроса оно пустое.
- `RunAudioGeneration` записывает идентификатор подготовки в новую колонку
  `audio_generations.preparation_request_id`.
- Генерации отвечают на вопрос о своих запросах методом `reconciliationRequestIds()`:
  у аудио их бывает два, у изображений и видео — один.
- `ReconcileMediaCharges` складывает счёт по всем идентификаторам генерации. Пришедший счёт
  только по части обращений генерацию не сверяет: она остаётся кандидатом следующего прогона,
  иначе уточнение по половине счёта вернуло бы пользователю уже заплаченные провайдеру деньги.
- `docs/arch.md` дополнен двумя фразами: что от подготовительной ступени наружу уходит её
  идентификатор и что фактическая себестоимость складывается из счетов всех обращений генерации.

### Добавленные тесты

- `фактическая себестоимость двухступенчатой генерации складывается из счетов обеих ступеней` —
  события счёта по обоим идентификаторам дают `provider_actual_cost` суммой ступеней, расхождение
  нулевое, операции уточнения не возникает. На прежнем коде этот случай давал возврат
  пользователю стоимости подготовки.
- `счёт одной ступени двухступенчатую генерацию не сверяет` — два набора данных: счёт только
  за подготовку и счёт только за озвучку. В обоих генерация остаётся несверенной.
- В `AudioVoiceSampleTest` добавлены проверки, что двухступенчатый запуск сохраняет оба
  идентификатора (`req-tts` и `req-clone`), а одноступенчатый оставляет колонку подготовки пустой.

## Отклонённые находки

| # | Замечание | Почему отклонена |
|---|-----------|------------------|
| — | — | Фактически неверных находок не нашлось: в ревью одна находка, и она подтвердилась целиком. |

Проверка находки 1 перед применением (по просьбе «отклонить фактически неверную находку»):

- `FalMediaProvider::prepare()` действительно возвращал только `$file->url`, а `$requestId`
  подготовки жил лишь внутри метода — подтверждено чтением строк 357–384 до правки.
- `RunAudioGeneration::handle()` писал единственный идентификатор; поиск `preparation_request_id`
  по `app`, `database` и `config` до правки не давал ни одного совпадения — колонки не было.
- `ReconcileMediaCharges::applyTo()` брал ровно один счёт:
  `$costThousandths = $requestId === null ? null : ($costs[$requestId] ?? null);`.
- Арифметика находки сходится: `fal-ai/qwen-3-tts/clone-voice/1.7b` объявлен в `config/fal.php`
  с `expected_price` `0.0008` за минуту; при `billing.usd_rate_kopecks` = 10 000 это
  8 копеек себестоимости за минуту образца, с наценкой 100 % — 16 копеек расхождения за минуту,
  то есть порог `billing.reconcile_threshold_kopecks` = 100 копеек перекрывается образцом
  около 6,25 минуты. Потолка длительности у образца нет, ограничение загрузки — 100 МБ.

## Финальная проверка

- **Тесты:** `docker compose exec -T app composer qa` → `php artisan test --parallel` — ✓ 1414 passed (5229 assertions)
- **Линтер:** `docker compose exec -T app composer qa` → `pint --parallel --test` — ✓ 626 files PASS; `phpstan analyse` — ✓ No errors
- **Прочее:** `composer validate --strict` — ✓; `composer audit --locked` — ✓ уязвимостей нет
- **Заметки:** выкат требует `php artisan migrate` — добавлена миграция схемы
  `audio_generations.preparation_request_id`. Новых переменных окружения нет.
