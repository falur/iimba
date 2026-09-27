# Описание локального стека живёт в `docker/dev`, а переменные подставляются
# из корневого `.env`: без `--env-file` compose искал бы его рядом с файлом стека.
DC := docker compose -f docker/dev/compose.yaml --env-file .env
RUN := $(DC) run --rm
EXEC := $(DC) exec

.DEFAULT_GOAL := help

.PHONY: help init hooks-install up down build dev qa test editor-dev editor-portable artisan composer npm fresh logs shell psql redis deploy rollback reload-config deploy-logs deploy-status

help: ## Показать список целей
	@grep -hE '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-10s\033[0m %s\n", $$1, $$2}'

init: ## Поднять проект с нуля: образы, зависимости, база, ассеты
	$(MAKE) hooks-install
	@[ -f .env ] || cp .env.example .env
	$(DC) build
	$(DC) up -d pgsql redis
	$(RUN) app composer install
	$(RUN) app php artisan key:generate --force
	$(RUN) node npm ci
	$(RUN) node npm run build
	$(DC) up -d
	$(RUN) app php artisan migrate --force
	$(RUN) app php artisan update:migrate --no-interaction

hooks-install: ## Включить Git pre-push hook с полным QA
	git config --local core.hooksPath .githooks

up: ## Запустить сервисы
	$(DC) up -d

down: ## Остановить сервисы
	$(DC) down

build: ## Пересобрать образ приложения
	$(DC) build

dev: ## Запустить Vite dev-сервер в контейнере Node
	$(EXEC) node npm run dev

# Песочница пакета редактора: он запускается в отрыве от приложения, поэтому
# занимает тот же порт, что и dev-сервер приложения, — вместе они не нужны.
editor-dev: ## Запустить песочницу пакета редактора
	$(EXEC) node sh -c 'cd packages/image-editor && npm run dev -- --host 0.0.0.0 --port 5173'

qa: ## Прогнать все обязательные проверки: приложение, пакет редактора и его выносимость
	$(RUN) app composer qa
	$(RUN) node npm run test
	$(RUN) node npm run editor:qa
	$(MAKE) editor-portable

# Выносимость пакета не декларируется, а проверяется: его исходники уезжают
# архивом во временный каталог вне рабочего пространства и ставят зависимости
# заново. Зависимость, поднятая в корневую `node_modules` и не объявленная
# в манифесте пакета, падает здесь, а не в день переноса в отдельный репозиторий.
editor-portable: ## Проверить выносимость пакета редактора вне рабочего пространства
	$(RUN) node sh -euc 'work="$$(mktemp -d)"; \
		trap "rm -rf \"$$work\"" EXIT; \
		tar -c -C packages/image-editor --exclude node_modules --exclude dist . | tar -x -C "$$work"; \
		cd "$$work"; \
		npm install --no-audit --no-fund; \
		npm run check; \
		npm run typecheck; \
		npm test; \
		npm run build'

# Быстрый прогон для работы: около двух минут против пяти с половиной. Тесты
# правил статического анализа пропускаются — каждая поднимает PHPStan отдельным
# процессом, и старт занимает семь секунд при долях секунды на сам разбор.
#
# Параллельный прогон изредка падает сам по себе: процессы делят каталог
# скомпилированных шаблонов и тестовые базы, и при пересоздании процесса один
# уносит каталог другого. Падение такого рода перепроверяется повтором.
# Обязательный набор `make qa` идёт в один поток и этой особенности лишён.
test: ## Быстро прогнать тесты без проверок правил статического анализа
	$(RUN) app composer test

artisan: ## Выполнить artisan-команду: make artisan ARGS="migrate:status"
	$(RUN) app php artisan $(ARGS)

composer: ## Выполнить composer-команду: make composer ARGS="install"
	$(RUN) app composer $(ARGS)

npm: ## Выполнить npm-команду: make npm ARGS="ci"
	$(RUN) node npm $(ARGS)

fresh: ## Пересоздать базу вместе со справочными данными
	$(RUN) app php artisan migrate:fresh --force
	$(RUN) app php artisan update:migrate --no-interaction

logs: ## Показать логи всех сервисов
	$(DC) logs -f

shell: ## Открыть оболочку в контейнере приложения
	$(EXEC) app sh

psql: ## Открыть консоль PostgreSQL
	$(EXEC) pgsql sh -c 'psql -U "$$POSTGRES_USER" -d "$$POSTGRES_DB"'

redis: ## Открыть консоль Redis
	$(EXEC) redis redis-cli

# Ручной выкат с машины разработчика. Тот же сценарий, который запускает workflow,
# только архив собирается из текущего HEAD. Адрес и пользователь приходят
# переменными окружения: в репозитории адреса сервера нет.
DEPLOY_HOST ?=
DEPLOY_USER ?= deploy
SSH := ssh -o BatchMode=yes $(DEPLOY_USER)@$(DEPLOY_HOST)

define require_deploy_host
	@[ -n "$(DEPLOY_HOST)" ] || { echo "Задайте адрес сервера: make $@ DEPLOY_HOST=..."; exit 1; }
endef

deploy: ## Выкатить текущий HEAD вручную: make deploy DEPLOY_HOST=...
	$(require_deploy_host)
	git archive --format=tar HEAD | gzip -9 | $(SSH) 'cat > /tmp/release.tar.gz'
	$(SSH) 'set -Eeuo pipefail; \
		release="$$(date "+%Y-%m-%d_%H-%M-%S")"; \
		release_dir="/srv/iimba/releases/$$release"; \
		trap "rm -rf $$release_dir /tmp/release.tar.gz" ERR; \
		mkdir -p "$$release_dir"; \
		tar -xzf /tmp/release.tar.gz -C "$$release_dir"; \
		rm -f /tmp/release.tar.gz; \
		trap - ERR; \
		"$$release_dir/deploy/production/deploy.sh" deploy "$$release"'

rollback: ## Вернуть релиз второго цвета: make rollback DEPLOY_HOST=...
	$(require_deploy_host)
	$(SSH) '/srv/iimba/current/deploy/production/deploy.sh rollback'

# Правка `shared/.env` применяется работающему окружению: контейнеры не пересоздаются,
# и выкладывать ради неё новую версию не нужно.
reload-config: ## Применить правку настроек рабочего сервера: make reload-config DEPLOY_HOST=...
	$(require_deploy_host)
	$(SSH) '/srv/iimba/current/deploy/production/deploy.sh reload-config'

deploy-logs: ## Показать журнал рабочего сервера: make deploy-logs DEPLOY_HOST=... ARGS="horizon"
	$(require_deploy_host)
	$(SSH) -t '/srv/iimba/current/deploy/production/deploy.sh logs $(ARGS)'

deploy-status: ## Показать состояние окружения рабочего сервера: make deploy-status DEPLOY_HOST=...
	$(require_deploy_host)
	$(SSH) '/srv/iimba/current/deploy/production/deploy.sh status'
