---
review: docs/artifacts/reviews/2026-09-17_16-34_yookassa-refunds.md
date: 2026-09-17 17:33
status: done
---

# Фиксы по ревью: возврат средств через ЮKassa

## Применённые правки

| # | Замечание | Файлы | Тесты | Статус |
|---|-----------|-------|-------|--------|
| 1 | Оборвавшийся запрос возврата размораживает деньги, которые уже ушли пользователю | `app/Data/Billing/RefundCreationResultData.php`, `app/Integrations/YooKassa/YooKassaPaymentProvider.php`, `app/Integrations/Contracts/PaymentProvider.php`, `app/Actions/Billing/SendRefundToProvider.php`, `app/Models/PaymentRefund.php`, `docs/arch.md`, `docs/business/billing.md` | `tests/Feature/Integrations/PaymentProviderTest.php` (4 ✓), `tests/Feature/Billing/RefundStartTest.php` (3 ✓) | ✓ применено |
| 2 | Возврат, который ЮKassa отвергла при досылке, остаётся замороженным навсегда | `app/Actions/Billing/SendRefundToProvider.php`, `app/Actions/Billing/ResendUnsentRefunds.php`, `docs/arch.md`, `docs/business/billing.md` | `tests/Feature/Billing/RefundResendTest.php` (3 ✓) | ✓ применено |
| 3 | Возврат в ожидании не уменьшает доступное по платежу | `app/Actions/Billing/CalculateRefundPlan.php`, `app/Data/Billing/RefundablePaymentData.php`, `docs/arch.md`, `docs/business/billing.md` | `tests/Feature/Billing/RefundPlanTest.php` (3 ✓) | ✓ применено |
| 4 | Отражение чужого возврата пишет запись и списание разными транзакциями | `app/Actions/Billing/ReflectProviderRefund.php`, `docs/arch.md` | `tests/Feature/Billing/ProviderRefundNotificationTest.php` (1 ✓) | ✓ применено |
| 5 | Контракт провайдера и отражение возврата обещают сверку возвращённого, которой нет | `app/Integrations/Contracts/PaymentProvider.php`, `app/Actions/Billing/ReflectProviderRefund.php` | покрыто существующим `ProviderRefundNotificationTest` | ✓ применено |
| 6 | История операций в кабинете не называет возвраты среди того, что показывает | `resources/views/livewire/app/transactions.blade.php` | покрыто существующим `RefundAdministrationTest` | ✓ применено |

### Находки 1 и 2 — одна общая правка

Разведены «провайдер отказал» и «исход неизвестен»:

- `RefundCreationResultData` получил третье состояние `providerRefused()` рядом
  с `providerUnavailable()`, признак — `isRefusedByProvider`.
- `YooKassaPaymentProvider::createRefund()` отдаёт отказ только на `clientError()` (4xx):
  повтор с тем же `Idempotence-Key` вернул бы уже созданный возврат, поэтому 4xx означает,
  что возврата нет. `ConnectionException`, `serverError()` и непонятный ответ остались
  недоступностью.
- `SendRefundToProvider::handle()` закрывает возврат отменой только на отказе. При неизвестном
  исходе возврат остаётся в ожидании без `provider_refund_id`, и его штатно поднимает
  `ResendUnsentRefunds` тем же ключом идемпотентности. Параметр `cancelsWhenRefused` больше
  не нужен и убран: обе точки входа распоряжаются возвратом одинаково, разницу делает ответ
  провайдера, а не вызывающий.
- Причина отмены переименована вслед за смыслом: `PaymentRefund::PROVIDER_UNAVAILABLE_CANCELLATION_REASON`
  → `PROVIDER_REFUSED_CANCELLATION_REASON` (`provider_unavailable` → `provider_refused`).
  После правки эта причина ставится только на отказ провайдера, и прежнее имя показывало бы
  администратору в колонке «Причина отказа» недоступность там, где провайдер ответил.
- Предупреждение о зависшем возврате добавлено в сам сторож: возврат, провисевший без отправки
  дольше `billing.refund_pending_warning_minutes`, попадает в журнал. Проверка
  `hasBeenPendingLongerThan()` в `ApplyRefundState::keepWaiting()` при этом оставлена — она
  обслуживает другой путь (возврат, который провайдер держит открытым, находит досверка),
  и без неё карточка перестала бы выполняться уже для него.

## Отклонённые находки

Отклонённых нет: все шесть находок применены.

## Изменения документов

Правки поведения потребовали привести описания в соответствие — иначе `docs/arch.md`
и `docs/business/billing.md` описывали бы прежний порядок:

- `docs/arch.md`, раздел «Возврат средств»: разведение отказа и неизвестного исхода в первой
  отправке и в стороже, предупреждение стороже, учёт возвратов в ожидании в доступном по платежу,
  одна транзакция у отражения чужого возврата.
- `docs/business/billing.md`, разделы «Возврат остатка на платёжное средство»: отказ сервиса
  и оборвавшийся запрос как разные случаи, возврат в ожидании как занятая часть платежа.

## Финальная проверка

- **Тесты:** `docker compose exec -T app php artisan test --compact` — ✓ 875 passed (3103 assertions), 213 с
- **Линтер:** `docker compose exec -T app vendor/bin/pint --format agent app tests` — ✓ passed
- **Анализ:** `docker compose exec -T app composer types:check` — ✓ No errors (PHPStan `max`, 387 файлов)
- **Заметки:** незелёного не осталось.
