---
review: docs/artifacts/reviews/2026-09-20_22-44_edge-on-host-ansible.md
date: 2026-09-20 22:51
status: done
---

# Фиксы по ревью: постоянный фронт на хосте под Ansible

## Применённые правки

| # | Замечание | Файлы | Тесты | Статус |
|---|-----------|-------|-------|--------|
| 1 | Забытая правка `TRUSTED_PROXIES` ломает сайт молча, и выкат её не ловит | `deploy/production/deploy.sh` | `tests/Feature/ReverseProxyTest.php` (5 ✓) | ✓ применено |
| 2 | Две переменные образца инвентаря ничего не меняют | `deploy/production/inventory.example.yml`, `deploy/production/playbook.yml`, `docs/deploy.md` | не требуются | ✓ применено |

## Отклонённые находки

Отклонённых нет: обе находки воспроизвелись.

- Находка 1 подтверждена по коду: `bootstrap/app.php` доверяет `X-Forwarded-For`
  и `X-Forwarded-Proto` только от адресов из `trustedproxy.proxies`, а `config/trustedproxy.php`
  берёт этот список из `TRUSTED_PROXIES`. В `require_prerequisites` сверки не было,
  и ни одна проверка здоровья её не заменяла.
- Находка 2 подтверждена прогоном: игра с `vars: {first_color: blue, color_web_addresses: …}`
  и инвентарь с `first_color: green` и адресами `172.30.0.*` напечатали
  `first_color=blue addresses={'blue': '10.20.0.2', 'green': '10.20.0.3'}`, а `app_domain`
  из того же инвентаря дошёл правильно — его в `vars:` нет.

### 1. Сверка доверенного прокси до первого действия

`require_prerequisites` получил проверку `require_trusted_proxies`: шлюз сети окружения читается
из самой сети — `docker network inspect "$NETWORK_NAME" --format '{{ (index .IPAM.Config 0).Gateway }}'`, —
и сравнивается со значением `TRUSTED_PROXIES` из `shared/.env`. При расхождении выкат
останавливается с внятным сообщением до первого действия.

Шлюз читается из сети, а не записывается в сценарий четвёртой константой: разметку сети задаёт
плейбук, и третий список адресов разъехался бы с ним при первой же правке подсети. Само значение
`TRUSTED_PROXIES` в сообщение не попадает — содержимое `shared/.env` в журнал не пишется нигде.

Тест `tests/Feature/ReverseProxyTest.php` закрывает согласие двух файлов репозитория:
`TRUSTED_PROXIES` из `deploy/production/env.example` обязан совпадать с `docker_network_gateway`
из `deploy/production/playbook.yml`. Проверено обратным прогоном: с подменённым на `10.20.0.2`
значением тест падает, с настоящим — проходит. Заодно исправлена константа `PROXY_ADDRESS`
в том же файле: она называла `10.20.0.2` закреплённым адресом обратного прокси, тогда как
`10.20.0.2` теперь адрес веб-сервера цвета `blue`, а прокси — шлюз `10.20.0.1`.

### 2. Одно место для переменных, которые инвентарь не настраивает

Выбрано первое из трёх предложенных ревью мест: `vars:` плейбука. Из образца инвентаря убраны
`color_web_addresses` и `first_color` вместе с `deploy_root`, `deploy_user`, `server_timezone`
и `swap_size_mb` — те же грабли, названные в находке.

Почему именно так, а не наоборот:

- `color_web_addresses` обязаны лежать внутри `docker_network_subnet`, а подсети в инвентаре нет
  и не было: адреса цветов без разметки сети не настраиваются;
- те же адреса и `first_color` повторены константами `BLUE_WEB_ADDRESS`, `GREEN_WEB_ADDRESS`
  и `FIRST_COLOR` в `deploy/production/deploy.sh`, который инвентаря не читает;
- `deploy_root` и `deploy_user` записаны `/srv/iimba` и `deploy` в `Makefile`
  и в `.github/workflows/deploy.yml`;
- `server_timezone` по собственному комментарию — один на всю инфраструктуру.

Поведение прогона при этом не меняется ни на шаг: переменные игры и раньше перебивали инвентарные.
В инвентаре осталось только то, чего репозиторий знать не может: адрес сервера, ключи доступа,
домен и почта для центра сертификации.

Заголовок плейбука больше не обещает, что имя пользователя выката приходит инвентарём, и прямо
называет причину: переменные игры в Ansible старше инвентарных. Образец инвентаря объясняет то же
самое на своём месте. В `docs/deploy.md` поправлены оба списка — шаг 2 одноразовых действий
при переезде и шаг 2 перехода на три слоя: последний больше не велит заводить в инвентаре
`color_web_addresses` и `first_color`.

## Финальная проверка

- **Тесты:** `make qa` → `php artisan test --parallel` — ✓ 1193 passed (4246 assertions)
- **Линтер:** `make qa` → `pint --parallel --test` — ✓ PASS, 590 files
- **Анализ:** `make qa` → `phpstan analyse` (level max) — ✓ No errors
- **Зависимости:** `composer validate --strict` — ✓; `composer audit --locked` — ✓ уязвимостей нет
- **Сценарий выката:** `bash -n deploy/production/deploy.sh` — ✓; `shellcheck deploy/production/deploy.sh` — ✓
- **Плейбук:** `ansible-playbook -i inventory.example.yml playbook.yml --syntax-check` — ✓
- **Заметки:** всё зелёное. На рабочем сервере ничего не выполнялось: сверка шлюза проверена
  только по коду и формату `docker network inspect`, отданному локальным демоном.
