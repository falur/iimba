---
review: text
date: 2026-09-17 18:00
status: done
---

# Фиксы по ревью: отмену возврата ставит только вердикт ЮKassa

Ревью пришло текстом сообщения: пользователь отверг разделение ответа провайдера на «отказ»
(HTTP 4xx) и «неизвестный исход». По документации ЮKassa настоящий отказ в возврате приходит
ответом 200 со статусом `canceled` и объектом `cancellation_details`, а не HTTP-ошибкой.
Принятое правило: отмену возврата ставит только подтверждённый вердикт ЮKassa; любой другой исход
запроса означает «исход неизвестен» — возврат остаётся в ожидании, удержание держится, повтор
делает сторож `refunds:resend-unsent` тем же ключом идемпотентности. Исключений нет.

## Применённые правки

| # | Замечание | Файлы | Тесты | Статус |
|---|-----------|-------|-------|--------|
| 1 | Убрать разделение по кодам ошибок: нет `providerRefused()`, нет ветки `clientError()`, нет отмены по отказу | `app/Data/Billing/RefundCreationResultData.php`, `app/Integrations/YooKassa/YooKassaPaymentProvider.php`, `app/Integrations/Contracts/PaymentProvider.php`, `app/Actions/Billing/SendRefundToProvider.php`, `app/Actions/Billing/ResendUnsentRefunds.php` | `tests/Feature/Integrations/PaymentProviderTest.php` (8 ✓), `tests/Feature/Billing/RefundStartTest.php` (5 ✓), `tests/Feature/Billing/RefundResendTest.php` (1 ✓) | ✓ применено |
| 2 | Донести причину отказа ЮKassa до записи возврата | `app/Integrations/YooKassa/YooKassaPaymentProvider.php`, `app/Data/Billing/RefundCreationResultData.php`, `app/Actions/Billing/SendRefundToProvider.php` | `tests/Feature/Integrations/PaymentProviderTest.php` (1 ✓), `tests/Feature/Billing/RefundStartTest.php` (2 ✓), `tests/Feature/Billing/RefundResendTest.php` (1 ✓) | ✓ применено |
| 3 | Дать администратору выход для застрявшего возврата | `app/Actions/Billing/CancelUnsentRefund.php`, `app/Filament/Resources/Users/Pages/EditUser.php`, `app/Models/PaymentRefund.php`, `app/Filament/Resources/Users/RelationManagers/PaymentRefundsRelationManager.php` | `tests/Feature/Billing/RefundAdministrationTest.php` (3 ✓) | ✓ применено |
| 4 | Платёж без идентификатора ЮKassa отмену больше не ставит | `app/Actions/Billing/SendRefundToProvider.php` | покрыто существующими `RefundStartTest` и `RefundResendTest` | ✓ применено |
| 5 | Документы под новое правило | `docs/arch.md`, `docs/business/billing.md`, `docs/business/admin.md` | — | ✓ применено |

## Что изменено по пунктам

### 1. Разделение по кодам ошибок убрано

- `RefundCreationResultData`: состояния `providerRefused()` и флага `isRefusedByProvider` больше
  нет. Остались `created()` и `providerUnavailable()`.
- `YooKassaPaymentProvider::createRefund()`: ветка `clientError()` убрана. Обрыв соединения,
  любой `failed()` (400, 401, 403, 404, 429, 5xx) и непонятный ответ дают `providerUnavailable()`.
  Журнальное сообщение ошибки сведено к одному: «Провайдер ответил ошибкой на создание возврата».
- `SendRefundToProvider::handle()`: ветки отмены по отказу нет, приватный `cancel()` удалён.
  При неизвестном исходе метод просто выходит, ничего не меняя.
- `ResendUnsentRefunds`: описание сторожа переписано — отмену он не ставит вовсе.
- `PaymentProvider::createRefund()`: обещание контракта приведено к новому правилу.

### 2. Причина отказа доходит до записи

- `createRefund()` читает причину тем же `cancellationReasonOf()`, что уже был в классе, и несёт
  её полем `cancellationReason` результата создания.
- `SendRefundToProvider::stateOf()` получил причину параметром и передаёт её
  в `RefundStateData::canceled()`, откуда её сохраняет `ApplyRefundState`.
- Теперь администратор видит в колонке «Причина отказа» слова ЮKassa (`insufficient_funds`
  и подобные) ровно в самых частых реальных случаях.

### 3. Выход для застрявшего возврата

- Новый Action `App\Actions\Billing\CancelUnsentRefund`: читает возврат под `lockForUpdate()`,
  берёт только возврат в ожидании без `provider_refund_id` и закрывает его существующим путём —
  `ApplyRefundState` с состоянием `canceled`, — отчего удержание возвращается. Блокировка нужна
  против гонки с задачей отправки, которая могла сохранить идентификатор возврата прямо сейчас.
- Действие `cancelUnsentRefund` в `EditUser` рядом с `refundBalance`, закрыто тем же
  `->authorize('refund')` (право `Permission::UsersRefund`). Видно, только пока застрявшие
  возвраты есть.
- Конкретный возврат администратор выбирает полем `Select` в окне действия: дата запуска и сумма
  списания — те же данные, по которым он узнаёт возврат в разделе «Возвраты» карточки. Решение
  выбрано под указание ревью (действие живёт в `EditUser`), а `PaymentRefundsRelationManager`
  остаётся только на чтение, как и был. Выбранный идентификатор проверяется по списку застрявших
  возвратов этого аккаунта, поэтому подменённое значение ничего не закрывает.
- `PaymentRefund::hasReachedProvider()` — ответ записи о собственном состоянии, по нему Action
  и отличает дошедший возврат от застрявшего.

### 4. Платёж без идентификатора ЮKassa

Ветка `provider_payment_id === null` больше не ставит отмену: `SendRefundToProvider` пишет ошибку
в журнал («Возврат не отправлен: у платежа нет идентификатора у провайдера») и оставляет возврат
в ожидании. Состояние это недостижимое, и правило отмены исключений теперь не имеет.

### 5. Константа причины отмены пересмотрена

`PaymentRefund::PROVIDER_REFUSED_CANCELLATION_REASON` (`provider_refused`) заменена на
`PaymentRefund::ADMINISTRATOR_CANCELLATION_REASON` (`canceled_by_administrator`). После правки
своей причиной приложение закрывает возврат только в действии администратора, а причина от ЮKassa
приходит её же словами — спутать их нельзя. Заодно журнальное сообщение `ApplyRefundState`
изменено с «Возврат закрыт отказом провайдера» на «Возврат закрыт отменой»: теперь сюда приходит
и решение администратора.

### 6. Документы

- `docs/arch.md`, раздел «Возврат средств»: вердикт как единственное основание отмены, причина
  из ответа в записи, неразделение кодов ошибок с объяснением несимметричной цены ошибки,
  недостижимый платёж без идентификатора, действие администратора и его границы.
- `docs/business/billing.md`, раздел «Возврат остатка на платёжное средство»: три состояния
  возврата, отмена только ответом сервиса, «неизвестно» для всего остального, объяснение, почему
  ошибка ответа отказом не считается, и действие администратора.
- `docs/business/admin.md`, раздел «Пользователи»: действие отмены застрявшего возврата в списке
  действий карточки.

## Отклонённые находки

Отклонённых нет: все пять пунктов применены.

## Границы соблюдены

Не тронуто то, что закрыто прошлым кругом и остаётся верным: подсчёт занятого по платежу по всем
возвратам кроме отменённых, одна транзакция в `ReflectProviderRefund`, подпись страницы истории
операций, убранные устаревшие PHPDoc. Ничего не коммитилось и не пушилось.

## Финальная проверка

- **Тесты:** `docker compose exec -T app php artisan test --compact` — ✓ 889 passed
  (3176 assertions), 213,71 с
- **Линтер:** `docker compose exec -T app vendor/bin/pint --format agent app tests` — ✓ passed
- **Анализ:** `docker compose exec -T app composer types:check` — ✓ No errors (PHPStan `max`,
  388 файлов)
- **Заметки:** незелёного не осталось.
