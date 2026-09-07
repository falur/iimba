---
plan: docs/artifacts/plans/2026-09-07_10-38_fal-image-pricing-alignment.md
started: 2026-09-07 11:05
finished: 2026-09-07 14:30
status: done
mode: main
current_phase: 5
---

# Журнал выполнения: Свести расчёт цены изображений со счётом fal

## Фазы
| Фаза | Результат | Проверка | Статус |
|---|---|---|---|
| 1. Пересогласовать правила каталога и генерации | Карточки и `arch.md` описывают целевое поведение | Нет утверждения про усреднённую цифру провайдера; каждое принятое решение находит правило | завершена |
| 2. Формула количества единиц и целочисленный расчёт | Расчёт совпадает с `cost_total` на 11 замерах research | `composer test`; расчёт замера = `output_units × unit_price` | завершена |
| 3. Цена за единицу — от провайдера | Цена в каталоге равна цене провайдера, долларов в конфиге нет | `composer test`; `image-models:sync` заполняет единицу и цену | завершена |
| 4. Явная пара сторон, вписанная в ограничения модели | Объявленная цена и размер совпадают с ответом провайдера | `composer test`; 512×512 → 1024×1024 у `seedream/v5/pro`, 1000×1000 → 1008×1008 у `ideogram/v4` | не начата |
| 5. Списание по фактическому размеру файла | Фактическое списание считается по реальному результату | `composer test`; списание при расхождении размера совпадает со счётом | завершена |

## Запуски
| Время | Исполнитель | Фаза | Результат | Файлы | Проверки |
|---|---|---|---|---|---|
| 11:05–11:20 | основной агент | 1 | completed | `docs/business/models.md`, `docs/business/images.md`, `docs/arch.md` | обе проверки фазы пройдены |
| 11:20–12:10 | основной агент | 2 | completed | `app/Enums/ImagePriceFormula.php` (новый), `app/Enums/ImageBillingUnit.php` (удалён), `app/Data/Image/ImageBillingUnitsData.php` (новый), `app/Data/Image/ImagePriceStepData.php` (новый, вместо `ImagePriceTierData.php`), `app/Data/Image/ImagePriceMatrixEntryData.php`, `app/Data/Image/ImagePriceRuleData.php`, `app/Support/ImagePricing.php`, `app/Support/ImagePriceRules.php`, `app/Support/ImagePriceRuleSummary.php`, `app/Models/ImageModel.php`, `app/Actions/Image/SyncImageModels.php`, `app/Actions/Image/EstimateImageGenerationPrice.php`, `app/Actions/Image/StartImageGeneration.php`, `app/Actions/Image/CompleteImageGeneration.php`, `app/Livewire/Image/Images.php`, `resources/views/livewire/image/images.blade.php`, `app/Filament/Resources/ImageModels/*`, `config/fal.php`, `database/updates/2026_09_07_105853_reset_image_model_price_rules.php`, `database/factories/ImageModelFactory.php`, тесты `tests/Feature/Image/*` | `composer test` — Pint, PHPStan `max`, 463 теста пройдены; расчёт замеров сверен тестом `ImageProviderBillTest` |
| 12:10–12:55 | основной агент | 3 | completed | `database/migrations/2026_09_07_110749_add_provider_price_to_image_models.php`, `app/Data/Provider/MediaModelPriceData.php` (новый), `app/Data/Provider/ImageModelDescriptionData.php`, `app/Integrations/Fal/FalMediaProvider.php`, `app/Integrations/Fal/FalImageModelCatalog.php`, `app/Actions/Image/SyncImageModels.php`, `app/Models/ImageModel.php`, `app/Filament/Resources/ImageModels/*`, `database/factories/ImageModelFactory.php`, тесты `tests/Feature/Image/*`, `tests/Feature/Integrations/MediaProviderCatalogTest.php` | `composer test` — Pint, PHPStan `max`, 476 тестов пройдены; команда `image-models:sync` заполняет единицу и цену у всех 21 модели перечня (тест на настоящем перечне) |
| 12:55–13:40 | основной агент | 4 | completed | `database/migrations/2026_09_07_113005_add_size_limits_to_image_models.php`, `app/Data/Image/ImageSizeLimitsData.php` (новый), `app/Support/ImageSizeCalculator.php`, `app/Integrations/Fal/FalImageInputSchema.php`, `app/Integrations/Fal/FalImageModelCatalog.php`, `app/Data/Provider/ImageModelDescriptionData.php`, `app/Models/ImageModel.php`, `app/Actions/Image/SyncImageModels.php`, `app/Actions/Image/EstimateImageGenerationPrice.php`, `app/Actions/Image/StartImageGeneration.php`, `app/Actions/Image/CompleteImageGeneration.php`, `app/Livewire/Image/Images.php`, `resources/views/livewire/image/images.blade.php`, `database/factories/ImageModelFactory.php`, тесты `tests/Feature/Image/ImageSizeFittingTest.php` (новый), `ImageModelSyncTest.php`, `ImageGenerationStartTest.php`, `ImageGenerationRunTest.php`, `tests/Feature/Integrations/MediaProviderCatalogTest.php` | `composer test` — Pint, PHPStan `max`, 490 тестов пройдены; 512×512 при минимальной площади 1 048 576 даёт 1024×1024, 1000×1000 при кратности 16 — 1008×1008, объявленная цена `ideogram/v4` считается за 1008×1008 |
| 13:40–14:20 | основной агент | 5 | completed | `app/Actions/Image/CompleteImageGeneration.php`, `app/Data/Provider/MediaImageData.php`, `app/Integrations/Fal/FalMediaProvider.php`, `docs/business/models.md`, `docs/business/images.md`, тесты `tests/Pest.php`, `tests/Feature/Image/ImageGenerationRunTest.php`, `ImageSectionTest.php`, `tests/Feature/Integrations/MediaProviderQueueTest.php` | `composer test` — Pint, PHPStan `max`, 491 тест пройден; списание за генерацию, где провайдер вернул 2048×1152 вместо заказанных 1024×576, посчитано по 2048×1152 |

## Решения и блокеры

- 2026-09-07 11:05 — режим выполнения `main` взят из `docs/settings.yaml` (`plan-execute.mode: main`); режим задан явно настройкой, поэтому оценка `auto` не применялась.
- 2026-09-07 11:05 — место выполнения: текущая ветка `main` (ответ пользователя).
- 2026-09-07 11:20 — разделы «Расхождения с реализацией» карточек `models.md` и `images.md`
  записаны по состоянию до реализации. После фазы 5 их нужно привести к фактическому состоянию:
  оставлять в карточке закрытое расхождение нельзя.
- 2026-09-07 12:10 — отклонение фазы 2: перечисление `ImageBillingUnit` удалено, а не переписано.
  Название единицы принадлежит провайдеру и по плану хранится строкой (`provider_billing_unit`,
  тип `string`), поэтому перечисление из двух значений `image`/`megapixel` цели не служит:
  провайдер отдаёт `images`, `megapixels`, `processed megapixels`, `units` и другие названия,
  а неизвестное значение синхронизацию ронять не должно. Вид расчёта переехал в новое перечисление
  `ImagePriceFormula`. `ImagePriceTierData` переименован в `ImagePriceStepData`: ступень хранит
  число единиц, а не цену.
- 2026-09-07 12:10 — отклонение фазы 2: из одиннадцати замеров research расчёт совпадает с
  `cost_total` провайдера ровно на девяти. Два замера `gpt-image-2` 1024×768 (`$0.0041`
  и `$0.0047`) точному совпадению не поддаются: провайдер тарифицирует эту модель токенами
  OpenAI, а опубликованная таблица «размер × качество» — ориентир, а не цена (research, раздел
  «Шесть причин расхождения», отдельное седьмое). План это учитывает: его собственный список
  тестов требует по `gpt-image-2` только «таблица плюс токены промпта» и «длинный промпт поднимает
  цену модели с таблицей», и оба требования выполнены.
- 2026-09-07 12:10 — отклонение фазы 2: промпт в форме генерации привязан
  `wire:model.live.debounce.750ms` вместо отложенной привязки. Без этого показанная примерная цена
  у моделей с тарификацией по токенам отставала бы от введённого текста, а карточка
  `docs/business/images.md` требует пересчёта цены при изменении любого влияющего параметра.

## Решения и блокеры фазы 5

- 2026-09-07 14:20 — отклонение: из `MediaImageData` убраны поля `width` и `height`, а из разбора
  ответа провайдера — их чтение. По плану завершение генерации «перестаёт доверять размеру
  из ответа провайдера», после чего эти поля не читал никто: оставленные в контракте, они
  приглашали бы вернуть ровно ту ошибку, которую закрывает этот план. Тест провайдера, проверявший
  их разбор, переписан на проверку адресов; удалённых тестов нет.
- 2026-09-07 14:20 — разделы «Расхождения с реализацией» карточек `docs/business/models.md`
  и `docs/business/images.md` приведены к фактическому состоянию: расхождения, записанные в первой
  фазе, закрыты фазами 2–5, и оставлять их в карточке нельзя.

## Решения и блокеры фазы 3

- 2026-09-07 12:55 — отклонение: план объявляет «три миграции схемы `image_models`, каждая своей
  фазой», но `provider_billing_unit` и `provider_unit_price` приходят одной фазой и одним
  изменением схемы, поэтому они добавлены одной миграцией
  `2026_09_07_110749_add_provider_price_to_image_models`. Третья колонка `size_limits` придёт
  своей миграцией в фазе 4. Дробить одно изменение схемы на два файла правило
  «оформляй любое изменение схемы отдельной миграцией» не требует.
- 2026-09-07 12:55 — проверка «`php artisan image-models:sync` заполняет единицу и цену у всех
  моделей перечня» выполнена тестом `синхронизация заполняет единицу и цену у всех моделей
  перечня`: он запускает саму консольную команду по настоящему перечню из 21 кода и настоящим
  формулам `config/fal.php`, подменяя только HTTP-ответы провайдера. Живой прогон против API
  недоступен: нужны ключ провайдера и прокси, которых в среде выполнения нет.

## Изменения в документации

**Фаза 1.** `docs/business/models.md`: раздел «Единицы и цены» переписан — цена за единицу
и название единицы приходят синхронизацией, формула количества единиц остаётся настройкой
приложения, площадь измеряется в 1 048 576 пикселях, округление вверх стало свойством модели,
округление суммы площадей входа и выхода — однократным, расхождение объявленного с пришедшим
сохраняет цену провайдера и модель не гасит, модель без цены провайдера в каталог не импортируется;
в «Данные от провайдера» добавлены ограничения размера результата; «Расхождения с реализацией»
описывают текущее расхождение. `docs/business/images.md`: вписывание размера в ограничения модели
с показом фактических сторон, влияние длины промпта на примерную цену у токенных моделей, списание
по размеру полученного файла с деградацией на нечитаемом файле, обновлённые расхождения.
`docs/arch.md`: раздел «Денежный контур» переписан на разделение цены провайдера и формулы
приложения, из него убрано утверждение про усреднённую цифру; в поток генерации добавлены два
рубежа размера.

Утверждение про усреднённую цену провайдера отсутствует во всех трёх файлах (`grep`).
Соответствие «Принятых решений» плана: 1 — models.md «Единицы и цены» и arch.md «Денежный контур»;
2 — models.md; 3 — models.md (надбавка за токены) и images.md (длина промпта); 4 — arch.md
(явная пара сторон) и images.md (показ вписанного размера); 5 — arch.md (цена и единица провайдера
в записи каталога рядом с формулой); 6 — arch.md (число токенов оценивается по длине текста);
7, 8, 9, 10 — models.md; 11 — следствие в models.md (запись без формулы или без цены новых запросов
не принимает); 12 — images.md и arch.md.

## Финальная проверка

Прогон 2026-09-07 14:30, все команды в контейнере приложения.

| Команда | Результат |
|---|---|
| `composer test` (Pint `--test`, PHPStan уровня `max`, Pest) | passed: 491 тест, 1691 утверждение |
| `composer validate --strict` | passed: `./composer.json is valid` |
| `composer audit --locked` | passed: `No security vulnerability advisories found` |
| `php artisan migrate --force` | applied: `add_provider_price_to_image_models`, `add_size_limits_to_image_models` |
| `php artisan update:migrate` | applied: `reset_image_model_price_rules` |

Ни одна проверка не подавлялась: игноров PHPStan, исключений Pint и ослабленных команд
в изменении нет, удалённых тестов нет.

Развёртывание этого релиза после `php artisan migrate` и `php artisan update:migrate` обязано
выполнить `php artisan image-models:sync`: update-миграция обнуляет прежние правила расчёта,
и до первой синхронизации каталог моделей изображений пуст для новых запросов.
