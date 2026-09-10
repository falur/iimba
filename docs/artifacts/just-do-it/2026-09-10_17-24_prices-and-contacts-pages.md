---
date: 2026-09-10 17:24
status: done
---

# Just do it: публичные страницы тарифов и контактов

## Запрос

Добавить две публичные страницы: `/prices` с тарифами (чат-модели с ценой за 1000 токенов
по входящим и исходящим, модели изображений и видео с примерной ценой генерации, пополнение
от 100 ₽, пояснение что точная цена показывается до отправки запроса) и `/contacts` с реквизитами
ИП. Обе доступны гостю, ссылки в подвале лейаутов `guest` и `app`. Данные брать из существующих
действий `ListAvailableChatModels`, `ListAvailableImageModels`, `ListAvailableVideoModels`.
Нужны тесты.

## Учтённый контекст

- `docs/rules.md` — правила типизации, стиля и тестов проекта.
- `routes/web.php` — публичные маршруты объявлены вне групп `guest` и `auth`.
- `app/Livewire/Legal/Terms.php`, `app/Livewire/Home.php` — конвенция публичного компонента.
- `app/Livewire/Image/Images.php` — конвенция получения зависимостей через `boot()`.
- `app/Actions/Chat/ListAvailableChatModels.php`, `app/Actions/Image/ListAvailableImageModels.php`,
  `app/Actions/Video/ListAvailableVideoModels.php` — источники цен с применённой наценкой.
- `app/Data/Chat/ChatModelOptionData.php`, `app/Data/Image/ImageModelOptionData.php`,
  `app/Data/Video/VideoModelOptionData.php` — состав данных для показа.
- `app/Support/Money.php` — формат денежных величин.
- `app/Enums/ImageGenerationMode.php`, `app/Enums/VideoGenerationMode.php` — режимы и их названия.
- `resources/views/components/layouts/guest.blade.php`, `app.blade.php` — подвалы.
- `tests/Feature/PublicPagesTest.php` — тесты публичных страниц.

## Что сделано

| # | Действие или файл | Результат |
|---|-------------------|-----------|
| 1 | `app/Livewire/Prices.php` | компонент прайса: зависимости через `boot()`, шесть вычисляемых свойств по разделам каталога, константа минимального пополнения 10 000 копеек |
| 2 | `resources/views/livewire/prices.blade.php` | таблицы по разделам: переписки (цены запроса и ответа за 1000 токенов, контекст), изображения по двум режимам, видео по трём; цена ниже копейки показывается как «менее 0,01 ₽» |
| 3 | `app/Livewire/Contacts.php` | компонент страницы реквизитов |
| 4 | `resources/views/livewire/contacts.blade.php` | реквизиты ИП, дата и орган регистрации, адрес, почта обращений, ссылки на оферту и политику |
| 5 | `routes/web.php` | маршруты `prices` и `contacts` рядом с юридическими страницами, вне групп `guest` и `auth` |
| 6 | `resources/views/components/layouts/guest.blade.php`, `app.blade.php` | ссылки «Цены» и «Контакты» в подвале обоих лейаутов |
| 7 | `tests/Feature/PublicPagesTest.php` | четыре теста: прайс открыт гостю и показывает модель каталога с минимальной суммой, выключенная модель в прайс не попадает, контакты показывают реквизиты, обе страницы доступны вошедшему |
| 8 | `docs/arch.md` | в перечень Livewire-компонентов добавлены цены и контакты |
| 9 | `docs/tasks/legal-obligations.md` | пункт про публичную страницу тарифов отмечен выполненным |

## Проверки

| Команда или сценарий | Результат | Заметки |
|----------------------|-----------|---------|
| `php artisan test tests/Feature/PublicPagesTest.php` | ✓ | 12 тестов, 39 утверждений |
| `php artisan test --compact` | ✓ | весь набор: 666 тестов, 2370 утверждений |
| `vendor/bin/pint --format agent app tests` | ✓ | passed |
| `composer types:check` | ✓ | PHPStan max, 334 файла, ошибок нет |
| `GET /prices` на данных разработки | ✓ | HTTP 200, 66 строк таблиц, ни одного пустого раздела |
| `GET /contacts` | ✓ | HTTP 200 |
| Ссылки в подвале главной | ✓ | `/prices` и `/contacts` присутствуют |

## Осталось

Ничего по заданной задаче. Соседние пункты `docs/tasks/legal-obligations.md` не трогались:
телефон и режим работы в реквизитах не указаны — данных от владельца нет, а статья 9 Закона
о защите прав потребителей их требует.
