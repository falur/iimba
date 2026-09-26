#!/usr/bin/env bash
#
# Выкат, откат и эксплуатация окружения рабочего сервера. Сценарий приезжает вместе
# с выкладываемым кодом и выполняется под пользователем выката, поэтому исправление
# порядка шагов действует сразу, а не через выкат.
#
#   deploy.sh deploy <штамп релиза>   — довести распакованный релиз до работающего
#   deploy.sh rollback                — вернуть релиз второго цвета
#   deploy.sh reload-config           — применить правку shared/.env активному цвету
#   deploy.sh up                      — поднять активный цвет
#   deploy.sh down                    — погасить активный цвет
#   deploy.sh status                  — показать активный цвет, его релиз и состояние окружения
#   deploy.sh logs [служба]           — журнал активного цвета; edge и mail — журналы фронта и почты
#
# Окружение делится на три слоя по владельцу. Машиной, сетью окружения, фронтом с его
# конфигурацией и почтой домена владеет плейбук Ansible: всё это переживает выкат.
# Версией владеет релиз — проект `iimba-blue` или `iimba-green` целиком. Состоянием
# владеет этот сценарий: цепочка ссылок и одна строка апстрима фронта.
#
# Свободный цвет принимает новую версию, пока занятый обслуживает людей; переключение —
# это правка `/etc/angie/http.d/upstream.inc`, разбор конфигурации и перезагрузка службы
# фронта, которая дорабатывает начатые запросы прежними обработчиками и отдаёт новые
# уже новому цвету.
#
# Активный цвет и его версия читаются из цепочки ссылок `current` → `colors/<цвет>` →
# `releases/<штамп>`: у работающей версии один источник истины.
#
# Каталог релиза к моменту вызова `deploy` уже распакован в `releases/<штамп>`.

set -Eeuo pipefail

DEPLOY_ROOT="${DEPLOY_ROOT:-/srv/iimba}"
RELEASES_DIR="$DEPLOY_ROOT/releases"
COLORS_DIR="$DEPLOY_ROOT/colors"
SHARED_DIR="$DEPLOY_ROOT/shared"
SHARED_ENV="$SHARED_DIR/.env"
SHARED_CERT="$SHARED_DIR/certs/root.crt"
CURRENT_LINK="$DEPLOY_ROOT/current"
COMPOSE_SUBDIR=docker/production

# Единственное, что этот сценарий пишет в конфигурацию фронта: одна строка с адресом
# веб-сервера активного цвета. Файл заводит плейбук и отдаёт во владение пользователю
# выката; всё остальное во фронте принадлежит машине.
EDGE_UPSTREAM_FILE=/etc/angie/http.d/upstream.inc
EDGE_SERVICE=angie.service

# Ошибки веб-сервера пакет Angie пишет в этот файл: перенаправление журнала в поток
# делает только образ Docker, а в описании из поставки стоит обычный путь. Файл открыт
# на чтение всем — `0644` в каталоге `755`, — поэтому отдельных прав пользователю выката
# на него не нужно.
EDGE_ERROR_LOG=/var/log/angie/error.log
MAIL_SERVICE=iimba-mail.service
MAIL_CONTAINER=iimba-mail

# Сеть заводится плейбуком и не принадлежит ни одному проекту: в ней одновременно
# живут почта и оба цвета, а с хоста в неё ходит фронт.
NETWORK_NAME=iimba

# Цвета сменной части. Первый выкат занимает `blue`: свободного цвета до него нет.
COLORS=(blue green)
FIRST_COLOR=blue

# Закреплённые адреса веб-серверов цветов в сети окружения. Они лежат вне диапазона,
# из которого Docker раздаёт адреса, и по ним фронт находит активный цвет: службы имён
# Docker с хоста нет. Тот же перечень знает плейбук — им он задаёт значение по умолчанию.
BLUE_WEB_ADDRESS=10.20.0.2
GREEN_WEB_ADDRESS=10.20.0.3

# Сколько ждать ответа от маршрута здоровья. Первый выкат тратит часть этого
# времени на выпуск сертификата.
HEALTH_ATTEMPTS=36
HEALTH_INTERVAL=5

# Состояние для возврата к прежнему окружению. Каждое поле заполняется ровно
# на тот отрезок, на котором его нужно отыграть назад, и очищается, как только
# отыгрывать становится нечего.
failure_release_dir=''
failure_color=''
failure_color_release=''
failure_upstream=''

log() {
    printf '[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" >&2
}

die() {
    log "ОШИБКА: $*"
    exit 1
}

# Возврат к прежнему состоянию идёт от самого свежего изменения к самому раннему:
# сперва трафик, потом поднятый цвет, потом недоделанный каталог релиза.
on_exit() {
    local code="$1"

    if [ "$code" -eq 0 ]; then
        return 0
    fi

    set +e
    trap - EXIT

    if [ -n "$failure_upstream" ]; then
        log "Апстрим фронта возвращается на $failure_upstream: выкат не дошёл до конца"
        write_edge_upstream "$failure_upstream"
        reload_edge
    fi

    if [ -n "$failure_color" ]; then
        log "Целевой цвет $failure_color гасится, трафик остался на прежнем"
        compose_color "$failure_color" "$failure_color_release" stop
    fi

    if [ -n "$failure_release_dir" ] && [ -d "$failure_release_dir" ]; then
        log "Выкат не дошёл до конца, каталог релиза удаляется: $failure_release_dir"
        cd /
        rm -rf "$failure_release_dir"
    fi

    exit "$code"
}

trap 'on_exit $?' EXIT

# --- Состояние окружения ----------------------------------------------------

# Активный цвет читается с первой ссылки цепочки. Ссылка прежней схемы вела прямо
# на каталог релиза — для этого сценария это значит, что активного цвета ещё нет
# и выкат идёт как первый.
active_color() {
    local color

    [ -L "$CURRENT_LINK" ] || return 1
    color="$(basename "$(readlink "$CURRENT_LINK")")"

    case "$color" in
        blue | green)
            printf '%s' "$color"
            ;;
        *)
            return 1
            ;;
    esac
}

# Версия, на которую смотрит цвет. Она же — тег его образов.
color_release() {
    local color="$1"

    [ -L "$COLORS_DIR/$color" ] || return 1
    basename "$(readlink -f "$COLORS_DIR/$color")"
}

# Цвет, свободный от активного. Его занимает новая версия, и на него же ведёт откат.
free_color() {
    local active="$1"

    case "$active" in
        blue)
            printf 'green'
            ;;
        green)
            printf 'blue'
            ;;
        *)
            printf '%s' "$FIRST_COLOR"
            ;;
    esac
}

# Имена релизов от свежего к старому. Штамп московского времени возрастает,
# поэтому обратный порядок по имени — это и есть порядок от нового к старому.
release_names() {
    find "$RELEASES_DIR" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort -r
}

# Закреплённый адрес веб-сервера цвета. По нему фронт находит активный цвет, и он же
# уходит в описание цвета при запуске.
color_web_address() {
    local color="$1"

    case "$color" in
        blue)
            printf '%s' "$BLUE_WEB_ADDRESS"
            ;;
        green)
            printf '%s' "$GREEN_WEB_ADDRESS"
            ;;
        *)
            return 1
            ;;
    esac
}

# Значение из файла настроек. Содержимое `shared/.env` в журнал не попадает
# ни здесь, ни где-либо ещё.
env_value() {
    local key="$1"

    grep -E "^${key}=" "$SHARED_ENV" 2>/dev/null \
        | tail -1 \
        | sed -E "s/^${key}=//; s/^[\"']//; s/[\"']\$//" \
        || true
}

# Домен берётся из адреса приложения: отдельной переменной домена в файле настроек нет,
# её читал только постоянный слой, а он теперь приходит инвентарём плейбука.
app_domain() {
    env_value APP_URL | sed -E 's#^[a-z]+://##; s#/.*$##'
}

# --- Обращения к compose ----------------------------------------------------

compose_color() {
    local color="$1"
    local release="$2"
    shift 2

    (
        cd "$RELEASES_DIR/$release/$COMPOSE_SUBDIR" \
            && RELEASE_TAG="$release" RELEASE_COLOR="$color" \
                WEB_ADDRESS="$(color_web_address "$color")" \
                docker compose --env-file "$SHARED_ENV" "$@"
    )
}

# --- Проверки до первого действия -------------------------------------------

# Шлюз сети окружения: с него фронт хоста приходит к веб-серверу цвета, и его же
# видит приложение адресом источника запроса. Значение читается из самой сети,
# а не записывается сюда третьим списком: разметку сети задаёт плейбук.
network_gateway() {
    docker network inspect "$NETWORK_NAME" \
        --format '{{ (index .IPAM.Config 0).Gateway }}' 2>/dev/null || true
}

# Настоящий адрес клиента и схему запроса приложение берёт из заголовков фронта,
# а верит им только с одного адреса — того, что задан `TRUSTED_PROXIES`. Разойдись
# он со шлюзом сети, и сайт сломается молча: ссылки соберутся по `http` на странице,
# открытой по `https`, а предел кодов входа посчитает всех пользователей одним
# источником. Ни проверка цвета, ни проверка снаружи этого не видят — маршрут
# здоровья не зависит ни от адреса клиента, ни от схемы, — поэтому сверка стоит
# здесь, до первого действия.
require_trusted_proxies() {
    local gateway

    gateway="$(network_gateway)"

    [ -n "$gateway" ] \
        || die "у сети окружения $NETWORK_NAME нет шлюза; прогоните плейбук подготовки сервера"

    [ "$(env_value TRUSTED_PROXIES)" = "$gateway" ] \
        || die "в $SHARED_ENV значение TRUSTED_PROXIES не равно шлюзу сети $NETWORK_NAME ($gateway); приложение не узнает ни адрес клиента, ни схему запроса"
}

# Файл настроек нужен любому обращению к compose: он уходит туда `--env-file`.
# Поэтому его требуют и действия, которые ничего не выкатывают, — но требуют ровно
# там, где собираются позвать compose, а не до первого действия.
require_shared_env() {
    [ -f "$SHARED_ENV" ] || die "нет файла настроек $SHARED_ENV"
}

# Без настроек, сертификата, каталогов, сети и доверия фронту окружение поднимется
# наполовину и оставит непонятную ошибку, поэтому проверка идёт до первого действия.
# Зовут её только действия, которые поднимают цвет или применяют ему настройки:
# `deploy`, `rollback`, `reload-config` и `up`. Чтению состояния и журналов,
# а также погашению цвета ни сертификат, ни сеть, ни доверие фронту не нужны.
require_prerequisites() {
    require_shared_env
    [ -s "$SHARED_CERT" ] || die "нет корневого сертификата базы $SHARED_CERT"
    [ -d "$COLORS_DIR" ] || die "нет каталога $COLORS_DIR; прогоните плейбук подготовки сервера"
    [ -w "$EDGE_UPSTREAM_FILE" ] \
        || die "нет доступа на запись в $EDGE_UPSTREAM_FILE; прогоните плейбук подготовки сервера"
    [ -n "$(app_domain)" ] || die "в $SHARED_ENV не задан APP_URL"

    docker network inspect "$NETWORK_NAME" >/dev/null 2>&1 \
        || die "нет сети окружения $NETWORK_NAME; прогоните плейбук подготовки сервера"

    require_trusted_proxies
}

require_release_dir() {
    local release="$1"

    [ -n "$release" ] || die "не задан штамп релиза"
    [ -d "$RELEASES_DIR/$release/$COMPOSE_SUBDIR" ] || die "каталог релиза $release не распакован"
}

# Общие настройки сервера видны релизу ссылкой: файл настроек и сертификаты живут
# вне релиза и переживают смену версии.
link_shared() {
    local release_dir="$1"

    ln -sfn "$SHARED_DIR" "$release_dir/shared"
}

# --- Переключение фронта ----------------------------------------------------

# Включаемый файл апстрима переписывается целиком: в нём одна строка, и она же —
# всё переключение цвета. Запись идёт прямо в файл, а не через временный рядом:
# каталог конфигурации принадлежит машине, и пользователю выката отдан только
# этот файл.
write_edge_upstream() {
    local address="$1"

    printf "set \$release_upstream %s;\n" "$address" >"$EDGE_UPSTREAM_FILE"
}

# Перезагрузка идёт после разбора конфигурации: сама `systemctl reload` отвечает
# успехом, даже когда мастер отверг новую конфигурацию и остался на прежней, —
# и тогда переключение цвета молча не случилось бы.
reload_edge() {
    sudo angie -t
    sudo systemctl reload "$EDGE_SERVICE"

    log "Фронт перечитал конфигурацию"
}

# --- Проверки здоровья ------------------------------------------------------

# Своя проверка поднятого цвета: 200 от `/up` через его собственный веб-сервер.
# До переключения трафика она единственная, кто может отличить работающую версию
# от неработающей.
wait_for_color() {
    local color="$1"
    local release="$2"
    local attempt=1
    local code

    while [ "$attempt" -le "$HEALTH_ATTEMPTS" ]; do
        code="$(compose_color "$color" "$release" exec -T web \
            curl -sS -o /dev/null -w '%{http_code}' http://127.0.0.1/up 2>/dev/null || true)"

        if [ "$code" = '200' ]; then
            log "Цвет $color отвечает 200 на своём веб-сервере (попытка $attempt)"
            return 0
        fi

        log "Цвет $color пока отвечает «${code:-нет ответа}», попытка $attempt из $HEALTH_ATTEMPTS"
        sleep "$HEALTH_INTERVAL"
        attempt=$((attempt + 1))
    done

    return 1
}

# Общая проверка снаружи: тем же путём, которым идёт запрос пользователя, — через
# порт 443 фронта на самом сервере. Подлинность сертификата здесь не проверяется:
# первый выкат спрашивает маршрут здоровья раньше, чем центр сертификации выдаст
# сертификат домену.
wait_for_public() {
    local attempt=1
    local domain
    local code

    domain="$(app_domain)"

    while [ "$attempt" -le "$HEALTH_ATTEMPTS" ]; do
        code="$(curl -sS -k -o /dev/null -w '%{http_code}' \
            --resolve "$domain:443:127.0.0.1" \
            "https://$domain/up" 2>/dev/null || true)"

        if [ "$code" = '200' ]; then
            log "Маршрут здоровья отвечает 200 снаружи (попытка $attempt)"
            return 0
        fi

        log "Снаружи маршрут здоровья пока отвечает «${code:-нет ответа}», попытка $attempt из $HEALTH_ATTEMPTS"
        sleep "$HEALTH_INTERVAL"
        attempt=$((attempt + 1))
    done

    return 1
}

# --- Переключение цвета -----------------------------------------------------

# Шаги 6–12 целевого алгоритма: поднять цвет, убедиться в его здоровье, перевести
# на него трафик и погасить прежний. Ими же идёт откат — разница лишь в том, что
# образы отката уже лежат на сервере.
activate_color() {
    local target_color="$1"
    local target_release="$2"
    local previous_color="$3"
    local previous_release="$4"

    log "Поднимается цвет $target_color на релизе $target_release"
    failure_color="$target_color"
    failure_color_release="$target_release"
    compose_color "$target_color" "$target_release" up -d app web

    wait_for_color "$target_color" "$target_release" \
        || die "цвет $target_color не ответил 200 на своём веб-сервере; трафик не переключался"

    if [ -n "$previous_color" ]; then
        failure_upstream="$(color_web_address "$previous_color")"
    fi

    log "Апстрим фронта переводится на цвет $target_color"
    write_edge_upstream "$(color_web_address "$target_color")"
    reload_edge

    wait_for_public \
        || die "фронт не ответил 200 снаружи после перевода на $target_color"

    ln -sfn "$RELEASES_DIR/$target_release" "$COLORS_DIR/$target_color"
    ln -sfn "$COLORS_DIR/$target_color" "$CURRENT_LINK"

    # Трафик идёт на новый цвет и проверен снаружи: отыгрывать назад больше нечего.
    failure_upstream=''
    failure_color=''
    failure_color_release=''

    if [ -n "$previous_color" ]; then
        # Очередь между этими двумя шагами никто не разбирает: задачи копятся
        # и разбираются сразу после. Взамен ни одна задача не достаётся воркеру,
        # который не знает её класса, и пик памяти воркеров не удваивается.
        # Опрос бота останавливается здесь же и по более строгой причине: токен
        # у бота один, а Bot API отдаёт обновления только одному потребителю —
        # второй получал бы отказ «Conflict», пока первый не отпустит опрос.
        log "В прежнем цвете $previous_color останавливаются расписание, Horizon и опрос бота"
        compose_color "$previous_color" "$previous_release" stop scheduler horizon bot
    fi

    log "В цвете $target_color поднимаются Horizon, расписание и опрос бота"
    compose_color "$target_color" "$target_release" up -d horizon scheduler bot

    if [ -n "$previous_color" ]; then
        log "Прежний цвет $previous_color гасится целиком, освобождая память"
        compose_color "$previous_color" "$previous_release" down
    fi
}

# Остаются релизы, на которые смотрит хоть один цветной симлинк: текущий и тот,
# на который откатываются. Остальные вместе с их образами удаляются — диск в 48 ГБ
# не выдержит бесконечной истории.
prune_unused_releases() {
    local kept=''
    local color
    local release

    for color in "${COLORS[@]}"; do
        if [ -L "$COLORS_DIR/$color" ]; then
            kept="$kept $(color_release "$color")"
        fi
    done

    for release in $(release_names); do
        case " $kept " in
            *" $release "*)
                continue
                ;;
        esac

        log "Удаляется релиз $release: на него не смотрит ни один цвет"
        rm -rf "${RELEASES_DIR:?}/$release"
        docker image rm -f "iimba/app:$release" "iimba/web:$release" >/dev/null 2>&1 || true
    done
}

# --- Действия ---------------------------------------------------------------

deploy() {
    local release="$1"
    local release_dir="$RELEASES_DIR/$release"
    local target_color
    local previous_color
    local previous_release=''

    require_prerequisites
    require_release_dir "$release"

    previous_color="$(active_color || true)"

    if [ -n "$previous_color" ]; then
        previous_release="$(color_release "$previous_color")"
    fi

    target_color="$(free_color "$previous_color")"
    failure_release_dir="$release_dir"

    log "Выкат релиза $release в цвет $target_color (сейчас работает: ${previous_color:-нет})"

    link_shared "$release_dir"

    log "Сборка образов"
    compose_color "$target_color" "$release" build

    # Дальше каталог релиза и образы остаются даже при неудаче: по ним разбирают,
    # почему выкат не дошёл до конца.
    failure_release_dir=''

    log "Проверка согласованности настроек"
    compose_color "$target_color" "$release" run --rm --no-deps app php artisan config:verify

    log "Миграции схемы"
    compose_color "$target_color" "$release" run --rm --no-deps app php artisan migrate --force

    log "Обновления справочных данных"
    compose_color "$target_color" "$release" run --rm --no-deps app php artisan update:migrate --no-interaction

    activate_color "$target_color" "$release" "$previous_color" "$previous_release"

    prune_unused_releases

    log "Релиз $release работает в цвете $target_color"
}

# Откат поднимает цвет, на который смотрит второй цветной симлинк, из уже лежащих
# на сервере образов и переводит на него трафик теми же шагами 6–12, что и выкат.
# Обратные миграции не запускаются никогда.
rollback() {
    local current_color
    local current_release
    local previous_color
    local previous_release

    require_prerequisites

    current_color="$(active_color || true)"
    [ -n "$current_color" ] || die "нет активного цвета, откатывать нечего"
    current_release="$(color_release "$current_color")"

    previous_color="$(free_color "$current_color")"
    [ -L "$COLORS_DIR/$previous_color" ] || die "второго цвета нет, откатываться не на что"
    previous_release="$(color_release "$previous_color")"
    [ -d "$RELEASES_DIR/$previous_release/$COMPOSE_SUBDIR" ] || die "каталог релиза $previous_release неполон"

    log "Откат с $current_color ($current_release) на $previous_color ($previous_release)"

    activate_color "$previous_color" "$previous_release" "$current_color" "$current_release"

    log "Работает релиз $previous_release в цвете $previous_color"
}

# Правка `shared/.env` применяется активному цвету без пересоздания контейнеров.
# Три переменные так не применяются — их читает описание контейнеров, а не
# приложение: `DB_HOST`, `DB_ADDRESS` и `APP_TIMEZONE`.
reload_config() {
    local color
    local release

    require_prerequisites

    color="$(active_color || true)"
    [ -n "$color" ] || die "нет активного цвета, применять настройки некуда"
    release="$(color_release "$color")"

    log "Проверка согласованности настроек"
    compose_color "$color" "$release" run --rm --no-deps app php artisan config:verify

    log "Кэши фреймворка собираются заново в работающем приложении"
    compose_color "$color" "$release" exec -T app php artisan optimize

    # Мягкий перезапуск обязателен: `opcache.validate_timestamps = 0`, и работающие
    # обработчики иначе продолжат отдавать прежний кэш настроек. Начатые запросы
    # при этом дорабатываются.
    log "Мягкий перезапуск обработчиков php-fpm"
    compose_color "$color" "$release" kill -s SIGUSR2 app

    # Horizon дорабатывает взятые задачи и завершается, после чего его поднимает
    # заново политика перезапуска — вместе с пересборкой кэшей при старте.
    log "Horizon дорабатывает взятые задачи и поднимется заново"
    compose_color "$color" "$release" exec -T horizon php artisan horizon:terminate

    log "Перезапуск расписания и опроса бота"
    compose_color "$color" "$release" restart scheduler bot

    log "Настройки применены цвету $color"
}

# Фронт и почта живут своими службами и от выката не зависят, поэтому оба действия
# управляют только активным цветом.
up() {
    local color
    local release

    require_prerequisites

    color="$(active_color || true)"
    [ -n "$color" ] || die "нет активного цвета: окружение поднимается первым выкатом"
    release="$(color_release "$color")"

    log "Поднимается цвет $color на релизе $release"
    compose_color "$color" "$release" up -d --wait

    wait_for_public || die "окружение не ответило 200 на маршруте здоровья снаружи"
}

# Погашение — это `ExecStop` службы окружения, и отказаться оно право имеет только
# тогда, когда действительно не может погасить. Нечего гасить — успех: ни сертификат,
# ни сеть, ни доверие фронту остановке контейнеров не нужны.
down() {
    local color
    local release

    color="$(active_color || true)"

    if [ -n "$color" ]; then
        require_shared_env

        release="$(color_release "$color")"
        log "Гасится цвет $color"
        compose_color "$color" "$release" down
    fi
}

# Состояние спрашивают в том числе тогда, когда сервер настроен наполовину: между
# прогоном плейбука и заполнением `shared/.env` фронт и почта уже работают, и ответ
# про них нужен именно в этот момент. Поэтому предварительных условий у действия нет,
# а файл настроек требуется ниже — только там, где дело доходит до compose.
status() {
    local color
    local second
    local release
    local upstream

    color="$(active_color || true)"

    if [ -z "$color" ]; then
        printf 'Активного цвета нет: окружение поднимается первым выкатом\n'
    else
        printf 'Активный цвет: %s\n' "$color"
        printf 'Его релиз: %s\n' "$(color_release "$color")"

        second="$(free_color "$color")"

        if [ -L "$COLORS_DIR/$second" ]; then
            printf 'Второй цвет: %s, релиз %s — сюда ведёт откат\n' "$second" "$(color_release "$second")"
        else
            printf 'Второй цвет: нет, откатываться не на что\n'
        fi
    fi

    # Апстрим читается из самого файла, а не выводится из активного цвета: разойтись
    # они могут только при неудачном выкате, и увидеть это нужно именно здесь. Файла
    # может ещё не быть — его заводит плейбук, — и тогда состояние показывается без него.
    if [ -r "$EDGE_UPSTREAM_FILE" ]; then
        upstream="$(awk '/^set /{ sub(/;$/, "", $3); print $3; exit }' "$EDGE_UPSTREAM_FILE")"
    else
        upstream="нет файла $EDGE_UPSTREAM_FILE"
    fi

    printf '\nПостоянный слой:\n'
    printf 'Фронт: %s, апстрим ведёт на %s\n' \
        "$(systemctl is-active "$EDGE_SERVICE" || true)" \
        "$upstream"
    printf 'Почта: %s\n' "$(systemctl is-active "$MAIL_SERVICE" || true)"

    for color in "${COLORS[@]}"; do
        if [ -L "$COLORS_DIR/$color" ]; then
            require_shared_env

            printf '\nЦвет %s:\n' "$color"
            compose_color "$color" "$(color_release "$color")" ps
        fi
    done
}

# Журнал фронта и журнал почты не зависят ни от одного условия выката: оба слоя
# завёл плейбук, оба переживают выкат, и спрашивают их как раз тогда, когда с выкатом
# что-то не так. Предварительные условия остались только у ветки активного цвета.
logs() {
    local service="${1:-}"
    local color
    local release

    case "$service" in
        # Постоянный слой ведёт свои журналы сам: фронт — файлом ошибок и журналом
        # службы, почта — через Docker. Спрашиваются они по имени слоя, а не по имени
        # службы: `web` на этом сервере есть и у релиза.
        edge)
            # Спрашивают журнал фронта тогда, когда сайт отвечает 502 или не отдаёт
            # сертификат, а такие записи — отказ апстрима, сбой рукопожатия TLS,
            # неудачное продление сертификата — лежат в файле, а не в журнале службы.
            # В журнале службы есть то, чего нет в файле: отказ запуска и перезагрузки
            # вместе с разбором конфигурации, который до открытия файла не доходит.
            # Поэтому сначала показывается хвост журнала службы, а слежение идёт
            # за файлом ошибок. Слежение по имени, а не по описателю: суточная ротация
            # заменяет файл, и Angie открывает новый по тому же пути.
            journalctl --unit "$EDGE_SERVICE" --lines 20 --no-pager
            printf '\n'
            tail --lines 200 --follow=name --retry "$EDGE_ERROR_LOG"
            ;;
        mail)
            docker logs --tail 200 --follow "$MAIL_CONTAINER"
            ;;
        *)
            require_shared_env

            color="$(active_color || true)"
            [ -n "$color" ] || die "нет активного цвета"
            release="$(color_release "$color")"
            compose_color "$color" "$release" logs --tail 200 --follow "$@"
            ;;
    esac
}

main() {
    local action="${1:-}"
    shift || true

    case "$action" in
        deploy)
            deploy "${1:-}"
            ;;
        rollback)
            rollback
            ;;
        reload-config)
            reload_config
            ;;
        up)
            up
            ;;
        down)
            down
            ;;
        status)
            status
            ;;
        logs)
            logs "$@"
            ;;
        *)
            die "неизвестное действие «$action»; допустимы deploy, rollback, reload-config, up, down, status, logs"
            ;;
    esac
}

main "$@"
