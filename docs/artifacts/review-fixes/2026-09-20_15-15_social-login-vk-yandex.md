---
review: docs/artifacts/reviews/2026-09-20_15-04_social-login-vk-yandex.md
date: 2026-09-20 15:15
status: done
---

# Фиксы по ревью: быстрый вход через ВКонтакте и Яндекс

## Применённые правки

| # | Замечание | Файлы | Тесты | Статус |
|---|-----------|-------|-------|--------|
| 1 | Сбой на стороне соцсети выдаётся человеку за его собственный отказ | `app/Integrations/Socialite/SocialiteIdentityProvider.php` | `tests/Feature/Integrations/SocialIdentityProviderTest.php` (4 ✓) | ✓ применено |
| 2 | Кнопки входа через соцсеть почти не видны в тёмной теме | `resources/views/livewire/auth/login.blade.php` | оформление, тестом не закрывается | ✓ применено |
| 3 | Настоящее обращение к соцсети не проверено ни одним тестом | `tests/Feature/Integrations/SocialIdentityProviderTest.php` | тот же файл (7 ✓) | ✓ применено |

### 1. Отказ человека отделён от сбоя провайдера

`identity()` теперь читает значение параметра `error` из адреса возврата, а не только его наличие.
Коды `access_denied` и `user_denied` остаются отказом человека: статус `DeclinedByPerson`,
в журнал ничего не идёт. Любой другой код — `server_error`, `temporarily_unavailable`,
`invalid_scope` и прочие — уходит в `exchangeFailed()`: человек читает «Не удалось войти
через …», а в журнал попадает `error` с именем провайдера и кодом ошибки.

`error_description` в журнал не идёт: его пишет провайдер. Сам код ошибки приходит оттуда же,
поэтому его длина обрезана до 64 знаков — адрес возврата задаёт не приложение.

Параметр читается из строки запроса (`$request->query`), а не из общего ввода: возврат
провайдера приходит только `GET`-запросом.

### 2. Тёмная тема кнопок провайдеров

Кнопкам добавлены те же поправки, что у соседних серых кнопок проекта:
`dark:text-zinc-200!`, `dark:border-zinc-600!`, `dark:hover:bg-zinc-800!`.
Проверку страницы входа в тёмной теме глазами стоит провести через `eda-manual-test`.

### 3. Тест на настоящую реализацию контракта

Заведён `tests/Feature/Integrations/SocialIdentityProviderTest.php` — 7 сценариев на сам
`SocialiteIdentityProvider`: успешный разбор профиля, пустые поля профиля как «нет значения»,
отказ человека без записи в журнал, сбой провайдера с записью, снятое право `invalid_scope`
с записью, `InvalidStateException` при обмене, профиль без идентификатора.

Сеть не задействована: подменяется фабрика Socialite через штатный `Socialite::fake()`,
а запрос приложения — экземпляром `Request::create()` с нужным адресом возврата.

Файл положен в `tests/Feature/Integrations/`, а не в корень `tests/Feature/`, как предлагало
ревью: там уже лежат тесты остальных классов `app/Integrations` — `ChatProviderCatalogTest`,
`PaymentProviderTest` и другие. Имя файла — из ревью.

## Отклонённые находки

Нет: все три находки применены.

## Финальная проверка

- **Тесты:** `make qa` → Pest — ✓ 1112 passed (4046 assertions)
- **Линтер:** `make qa` → Pint — ✓ 552 files; PHPStan max — ✓ 448 files, no errors
- **Прочее:** `composer validate --strict` — ✓; `composer audit --locked` — ✓ уязвимостей нет
- **Заметки:** тёмная тема кнопок проверена только по коду — нужен глазами через `eda-manual-test`
