#!/usr/bin/env bash
#
# Выкат и откат на рабочем сервере. Сценарий приезжает вместе с выкладываемым
# кодом и выполняется под пользователем выката, поэтому исправление порядка шагов
# действует сразу, а не через выкат.
#
#   deploy.sh deploy <штамп релиза>   — довести распакованный релиз до работающего
#   deploy.sh rollback                — вернуть предыдущий релиз
#   deploy.sh logs [служба]           — показать журнал работающего окружения
#   deploy.sh status                  — показать состояние окружения
#
# Каталог релиза к моменту вызова `deploy` уже распакован в `releases/<штамп>`.

set -Eeuo pipefail

DEPLOY_ROOT="${DEPLOY_ROOT:-/srv/iimba}"
RELEASES_DIR="$DEPLOY_ROOT/releases"
SHARED_DIR="$DEPLOY_ROOT/shared"
SHARED_ENV="$SHARED_DIR/.env"
SHARED_CERT="$SHARED_DIR/certs/root.crt"
CURRENT_LINK="$DEPLOY_ROOT/current"
SERVICE_NAME=iimba.service
COMPOSE_SUBDIR=docker/production

# Сколько релизов и их образов остаётся на сервере: текущий и тот, на который
# откатываются.
KEEP_RELEASES=2

# Сколько ждать ответа от маршрута здоровья. Первый выкат тратит часть этого
# времени на выпуск сертификата.
HEALTH_ATTEMPTS=36
HEALTH_INTERVAL=5

# Каталог релиза удаляется на любой ошибке до успешной сборки: недоделанный релиз
# не должен попасть в список, из которого выбирается откат. После сборки каталог
# и образы остаются даже при неудаче — по ним разбирают, почему выкат не дошёл.
cleanup_on_failure=''

log() {
    printf '[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" >&2
}

die() {
    log "ОШИБКА: $*"
    exit 1
}

on_error() {
    local code=$?

    if [ -n "$cleanup_on_failure" ] && [ -d "$cleanup_on_failure" ]; then
        log "Выкат не дошёл до конца, каталог релиза удаляется: $cleanup_on_failure"
        cd /
        rm -rf "$cleanup_on_failure"
    fi

    exit "$code"
}

trap on_error ERR

# Тег образов равен имени релиза, а имя релиза — имя каталога, на который смотрит
# `current`: у работающей версии один источник истины, сам симлинк.
current_release() {
    [ -L "$CURRENT_LINK" ] || return 1
    basename "$(readlink -f "$CURRENT_LINK")"
}

# Имена релизов от свежего к старому. Штамп московского времени возрастает,
# поэтому обратный порядок по имени — это и есть порядок от нового к старому.
release_names() {
    find "$RELEASES_DIR" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort -r
}

compose() {
    local release="$1"
    shift

    ( cd "$RELEASES_DIR/$release/$COMPOSE_SUBDIR" \
        && RELEASE_TAG="$release" docker compose --env-file "$SHARED_ENV" "$@" )
}

# Без настроек и корневого сертификата окружение поднимется наполовину и оставит
# непонятную ошибку, поэтому проверка идёт до первого действия.
require_prerequisites() {
    [ -f "$SHARED_ENV" ] || die "нет файла настроек $SHARED_ENV"
    [ -s "$SHARED_CERT" ] || die "нет корневого сертификата базы $SHARED_CERT"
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

restart_environment() {
    sudo systemctl restart "$SERVICE_NAME"
}

# Ответ 200 от `/up` спрашивается изнутри окружения тем же путём, которым идёт
# запрос пользователя: через Angie по HTTPS на его собственный адрес.
wait_until_healthy() {
    local release="$1"
    local domain
    local attempt=1
    local code

    domain="$(grep -E '^APP_DOMAIN=' "$SHARED_ENV" | tail -1 | cut -d= -f2- | tr -d '"'"'"'')"
    [ -n "$domain" ] || die "в $SHARED_ENV не задан APP_DOMAIN"

    while [ "$attempt" -le "$HEALTH_ATTEMPTS" ]; do
        code="$(compose "$release" exec -T web \
            curl -sS -k -o /dev/null -w '%{http_code}' \
            --resolve "$domain:443:127.0.0.1" \
            "https://$domain/up" 2>/dev/null || true)"

        if [ "$code" = '200' ]; then
            log "Маршрут здоровья отвечает 200 (попытка $attempt)"
            return 0
        fi

        log "Маршрут здоровья пока отвечает «${code:-нет ответа}», попытка $attempt из $HEALTH_ATTEMPTS"
        sleep "$HEALTH_INTERVAL"
        attempt=$((attempt + 1))
    done

    return 1
}

# Остаются последние релизы и их образы, остальные удаляются: диск в 48 ГБ
# не выдержит бесконечной истории образов.
prune_old_releases() {
    local keep="$1"
    local release

    for release in $(release_names | tail -n "+$((keep + 1))"); do
        if [ "$release" = "$(current_release)" ]; then
            continue
        fi

        log "Удаляется старый релиз $release"
        rm -rf "${RELEASES_DIR:?}/$release"
        docker image rm -f "iimba/app:$release" "iimba/web:$release" >/dev/null 2>&1 || true
    done
}

deploy() {
    local release="$1"
    local release_dir="$RELEASES_DIR/$release"
    local previous

    require_prerequisites
    require_release_dir "$release"

    previous="$(current_release || true)"
    cleanup_on_failure="$release_dir"

    log "Выкат релиза $release (работающий сейчас: ${previous:-нет})"

    link_shared "$release_dir"

    log "Сборка образов"
    compose "$release" build

    # Дальше каталог релиза и образы остаются даже при неудаче: по ним разбирают,
    # почему выкат не дошёл до конца.
    cleanup_on_failure=''

    log "Проверка согласованности настроек"
    compose "$release" run --rm --no-deps app php artisan config:verify

    log "Миграции схемы"
    compose "$release" run --rm --no-deps app php artisan migrate --force

    log "Обновления справочных данных"
    compose "$release" run --rm --no-deps app php artisan update:migrate --no-interaction

    log "Переключение на новый релиз"
    ln -sfn "$release_dir" "$CURRENT_LINK"
    restart_environment

    if ! wait_until_healthy "$release"; then
        log "Окружение не ответило на маршруте здоровья. Работающим остался релиз $release,"
        log "вернуть предыдущий можно командой: $0 rollback"
        exit 1
    fi

    prune_old_releases "$KEEP_RELEASES"

    log "Релиз $release работает"
}

# Откат переставляет `current` на предыдущий релиз и перезапускает окружение
# на его теге образа. Обратные миграции не запускаются никогда.
rollback() {
    local current
    local previous

    require_prerequisites

    current="$(current_release || true)"
    [ -n "$current" ] || die "нет работающего релиза, откатывать нечего"

    previous="$(release_names | grep -v "^$current\$" | head -1)"
    [ -n "$previous" ] || die "предыдущего релиза на сервере нет"
    [ -d "$RELEASES_DIR/$previous/$COMPOSE_SUBDIR" ] || die "каталог релиза $previous неполон"

    log "Откат с $current на $previous"

    ln -sfn "$RELEASES_DIR/$previous" "$CURRENT_LINK"
    restart_environment

    if ! wait_until_healthy "$previous"; then
        die "после отката окружение не ответило на маршруте здоровья"
    fi

    log "Работает релиз $previous"
}

logs() {
    local release
    release="$(current_release)" || die "нет работающего релиза"

    compose "$release" logs --tail 200 --follow "$@"
}

status() {
    local release
    release="$(current_release)" || die "нет работающего релиза"

    printf 'Работает релиз: %s\n' "$release"
    compose "$release" ps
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
        logs)
            logs "$@"
            ;;
        status)
            status
            ;;
        *)
            die "неизвестное действие «$action»; допустимы deploy, rollback, logs, status"
            ;;
    esac
}

main "$@"
