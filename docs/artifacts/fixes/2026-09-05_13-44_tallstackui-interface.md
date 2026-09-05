---
date: 2026-09-05 13:44
source: text
status: done
---

# Фикс: TallStackUI и обновление пользовательского интерфейса

## Контекст

Запрос: максимально заменить самописные элементы компонентами TallStackUI, закрепить их
приоритет в правилах и обновить оформление. Учтены docs/rules.md, docs/arch.md, стартовый бриф,
business/about.md и business/auth.md. В docs/references.md подходящих карточек пока нет.
Использованы eda-fix, livewire-development, tailwindcss-development и testing-best-practices;
правила Blade сверены с laravel-best-practices.

Установлен TallStackUI 4.1.0. API проверен по исходникам установленного пакета и
[официальной инструкции подключения](https://tallstackui.com/docs/installation).
Boost search-docs и инструмент браузера в этой сессии недоступны.

## Что изменено

| # | Файл | Что изменено | Зачем |
|---|------|--------------|-------|
| 1 | `docs/rules.md` | Приоритет готового компонента TallStackUI, порядок загрузки ресурсов, общие принципы оформления | Предотвратить повторное создание базовых элементов |
| 2 | `resources/views/components/layouts/guest.blade.php` | Светлый фон, широкая главная, карточка TallStackUI для форм и документов | Единое оформление и адаптивные размеры |
| 3 | `resources/views/components/layouts/app.blade.php` | Обновлённая шапка, ширина и отступы, кнопка выхода TallStackUI | Согласовать кабинет с публичными страницами |
| 4 | `resources/views/livewire/home.blade.php` | Крупная типографика, двухколоночный первый экран, карточка, иконки, бейджи и кнопка TallStackUI | Выразительная главная с понятным переходом ко входу |
| 5 | `resources/views/livewire/app/dashboard.blade.php` | Карточки разделов, иконки, бейджи и уведомление TallStackUI | Визуально разделить будущие возможности, сохранить статус «Скоро» |
| 6 | `resources/views/livewire/auth/login.blade.php` | Input, Button и Alert TallStackUI, загрузка и встроенные ошибки полей | Использовать библиотечные элементы без изменения процесса входа |
| 7 | `resources/views/livewire/auth/profile.blade.php` | Input, Checkbox, Button и Error TallStackUI | Сохранить согласия, ссылки на документы и сообщения ошибок |
| 8 | `tests/Feature/ProfileStepTest.php` | Проверки текста ошибок имени и обоих согласий | Защитить видимость ошибок после замены компонентов |

`<tallstackui:setup />` уже включает готовый CSS: второй импорт и новые зависимости не нужны.
Директива перенесена перед Vite. Собственный CSS не добавлялся. Динамический текст уведомления
выводится экранированным через слот. Стандартные компоненты Filament административной части сохранены.

Точечный тест обнаружил пропадание встроенного текста ошибки checkbox при повторном рендере:
обёртка TallStackUI запоминает уже выведенные ошибки. Для согласий использованы отдельные
`x-error`, связаны через `aria-describedby`; встроенный вывод отключён через `invalidate`,
чтобы не дублировать сообщения. Серверная валидация не изменялась.

## Тесты и проверки

| Команда | Результат | Заметки |
|---------|-----------|---------|
| `make artisan ARGS="view:cache"` | ✓ | Шаблоны компилируются |
| `make artisan ARGS="test --compact tests/Feature/ProfileStepTest.php"` | ✓ | 10 тестов, 40 утверждений после исправления вывода ошибок |
| `make composer ARGS="exec -- pint --dirty --format agent"` | ✗ | Git недоступен Pint внутри контейнера; применён явный путь |
| `make composer ARGS="exec -- pint tests/Feature/ProfileStepTest.php --format agent"` | ✓ | Изменённый PHP-файл отформатирован |
| `make test` | ✓ | Полный Pint, PHPStan max и Pest |
| `make npm ARGS="run build"` | ✓ | Production-сборка; предупреждение об отсутствующем необязательном fontaine |
| `git diff --check` | ✓ | Ошибок пробелов нет |

## Открытые вопросы

Визуальная проверка и взаимодействие в настоящем браузере не выполнены: инструменты
browser/node_repl недоступны. HTTP/Livewire-тесты проверяют рендер и процесс входа, но не
подтверждают внешний вид на конкретных размерах экрана и работу клиентского JavaScript.

Изменения не закоммичены. Следующий этап — eda-review или eda-commit.
