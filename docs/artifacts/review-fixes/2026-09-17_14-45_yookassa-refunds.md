---
review: docs/artifacts/reviews/2026-09-17_14-04_yookassa-refunds.md
date: 2026-09-17 14:45
status: done
---

# Фиксы по ревью: возврат средств через ЮKassa

Находок в ревью — 3, применены все 3, отклонённых нет.

По находкам 1 и 3 решения приняты пользователем и записаны подразделами «Принятое решение»
в самом ревью; они исполнены как есть. По находке 2 решения пользователя не было — выбран
минимальный из двух предложенных ревью вариантов: называть в отказе достижимую сумму, а не
переносить хвост раскладки на соседнюю долю.

## Применённые правки

| # | Замечание | Файлы | Тесты | Статус |
|---|-----------|-------|-------|--------|
| 1 | Оборвавшаяся отправка возврата замораживает деньги пользователя навсегда | `app/Actions/Billing/SendRefundToProvider.php`, `app/Actions/Billing/ResendUnsentRefunds.php`, `app/Actions/Billing/StartRefund.php`, `config/billing.php`, `routes/console.php`, `docs/arch.md`, `docs/business/billing.md`, `docs/business/admin.md` | `tests/Feature/Billing/RefundStartTest.php` (2 новых ✓), `tests/Feature/Billing/RefundResendTest.php` (5 новых ✓), `tests/Feature/QueueRoutingTest.php` (2 набора данных ✓) | ✓ применено |
| 2 | Сумма меньше названного максимума отклоняется с сообщением про этот же максимум | `app/Data/Billing/RefundPlanData.php`, `app/Data/Billing/RefundStartResultData.php`, `app/Actions/Billing/StartRefund.php`, `app/Actions/Billing/CalculateRefundPlan.php`, `app/Filament/Resources/Users/Pages/EditUser.php`, `docs/arch.md`, `docs/business/billing.md`, `docs/business/admin.md` | `tests/Feature/Billing/RefundPlanTest.php` (1 новый, 1 обновлён ✓), `tests/Feature/Billing/RefundStartTest.php` (1 новый, 1 обновлён ✓) | ✓ применено |
| 3 | Архитектура обещает сверку возвращённого, которой в коде нет | `app/Data/Billing/PaymentStateData.php`, `app/Integrations/YooKassa/YooKassaPaymentProvider.php`, `docs/arch.md`, `docs/business/billing.md` | `tests/Feature/Integrations/PaymentProviderTest.php` (2 обновлены ✓) | ✓ применено |

## Отклонённые находки

Отклонённых нет.

## Что сделано по каждой находке

### 1. Отправка возврата ушла в очередь, зависшие возвраты подбирает сторож

- `SendRefundToProvider` — новый Action: отправка одного заведённого возврата провайдеру,
  точка входа `asJob()`, очередь `QueueName::Default`, одна попытка, срок 60 с. Читает возврат
  по идентификатору, вышедший из ожидания пропускает, запрос шлёт с ключом идемпотентности
  возврата. Сюда же переехали из `StartRefund` разбор ответа (`stateOf()`) и закрытие отменой.
- `StartRefund` наружу больше не ходит: транзакция создаёт записи возвратов, удержания под них
  и по каждому возврату ставит задачу отправки `dispatchJob()` с `afterCommit()`. Откат запуска
  задач не оставляет, а `PaymentProvider` из зависимостей ушёл.
- `ResendUnsentRefunds` — новый Action-сторож: раз в десять минут берёт возвраты в ожидании
  без `provider_refund_id`, заведённые дольше `billing.refund_resend_after_minutes` (10 минут),
  и повторяет отправку тем же ключом идемпотентности. Отменой зависший возврат не закрывает:
  `SendRefundToProvider::handle()` получает `cancelsWhenRefused: false`. `ShouldBeUnique`,
  расписание — `Schedule::call()` с `dispatchJob()` в `routes/console.php`, команда
  `refunds:resend-unsent`.
- `ReconcilePendingRefunds` не тронута: у неё осталась одна ответственность — узнать судьбу уже
  отправленного возврата.
- Правило `docs/rules.md:181` больше не нарушается: сетевого обхода в запросе администратора нет.

### 2. Отказ называет достижимую сумму, а не потолок

- `RefundPlanData::reachableAmount(int $amount)` — наибольшая сумма не больше запрошенной,
  которую раскладка покрывает целиком: потолок для суммы сверх потолка, `$this->amount` —
  для суммы в его пределах.
- `RefundStartResultData::exceedsMaximum()` заменён на `notReachable()`, поле `maximumAmount` —
  на `reachableAmount`.
- Уведомление и подсказка под полем в `EditUser` печатают «Такую сумму вернуть нельзя: ближайшая
  доступная — …» с достижимой суммой.

### 3. Обещание сверки возвращённого убрано вместе с полем

- `PaymentStateData::$refundedAmount` и параметр `paid()` удалены, оба PHPDoc переписаны.
- `YooKassaPaymentProvider::paidState()` больше не разбирает `refunded_amount`, PHPDoc поправлен.
- Фраза о сверке возвратов убрана из `docs/arch.md`.
- В `docs/business/billing.md`, в разделе «Возврат, начатый на стороне ЮKassa», записано, что
  администратор возвраты в кабинете ЮKassa не запускает — это запрещено порядком работы, —
  а обработка чужого возврата оставлена на редкие случаи не по нашей воле: возврат провела
  поддержка провайдера или он пришёл разбирательством по платежу.
- Шаг подписки на событие в `docs/deploy.md` не тронут: подписка ставится руками и уже поставлена.

## Заодно с находкой 1

`scheduledJobs()` в `tests/Feature/QueueRoutingTest.php` объявляет себя полным перечнем задач
расписания, а `refunds:reconcile-pending` в него не попала при её добавлении. Вместе с новой
`refunds:resend-unsent` в перечень добавлены обе: иначе новая задача осталась бы без проверок
очереди, уникальности и срока блокировки, которые этот перечень и раздаёт.

## Финальная проверка

- **Тесты:** `docker compose exec -T app php artisan test --compact` — ✓ 866 passed (3059 assertions)
- **Линтер:** `docker compose exec -T app vendor/bin/pint --format agent app tests` — ✓ passed
- **Статический анализ:** `docker compose exec -T app composer types:check` — ✓ No errors
- **Заметки:** удалённых тестов нет. В `tests/Feature/Integrations/PaymentProviderTest.php`
  два теста переименованы и лишились проверок `refundedAmount` — поле удалено находкой 3.
