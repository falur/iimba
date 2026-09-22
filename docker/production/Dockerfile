# syntax=docker/dockerfile:1

# Образ рабочего сервера. Код лежит внутри образа, а не приезжает смонтированным
# каталогом: тогда откат сводится к запуску предыдущего тега, а не к возне с файлами.
# Здесь описаны оба образа окружения — `app` и `web`; какой собирать, выбирает
# `target` соответствующей службы в `compose.yaml`.

# --- Общая основа PHP -------------------------------------------------------
#
# Набор расширений повторяет `docker/dev/Dockerfile`: приложение одно и то же,
# и расхождение набора означало бы, что на сервере работает не то, что проверено
# локально. Отдельного пакета `php85-opcache` в Alpine нет — OPcache входит
# в сам `php85` и включён по умолчанию; на рабочем сервере ему только запрещено
# перечитывать файлы, см. `php.ini`.
#
# `ffmpeg` нужен ради `ffprobe`: им читается длительность загруженного ролика.
# `fcgi` даёт `cgi-fcgi` — им проверяется здоровье службы `app`: php-fpm говорит
# не по HTTP, и спросить у него `/up` больше нечем.
FROM alpine:3.24 AS php

RUN apk add --no-cache \
        tzdata \
        ffmpeg \
        fcgi \
        php85 \
        php85-fpm \
        php85-pdo \
        php85-pdo_pgsql \
        php85-pgsql \
        php85-pecl-redis \
        php85-gd \
        php85-intl \
        php85-zip \
        php85-exif \
        php85-pcntl \
        php85-posix \
        php85-mbstring \
        php85-openssl \
        php85-curl \
        php85-dom \
        php85-xml \
        php85-xmlreader \
        php85-xmlwriter \
        php85-simplexml \
        php85-session \
        php85-tokenizer \
        php85-fileinfo \
        php85-ctype \
        php85-phar \
        php85-iconv \
        php85-sodium \
        php85-bcmath \
    && ln -sf /usr/bin/php85 /usr/local/bin/php \
    && ln -sf /usr/sbin/php-fpm85 /usr/local/bin/php-fpm

# --- Зависимости приложения -------------------------------------------------
#
# Набор разработки не ставится, автозагрузчик оптимизируется. Ассеты Filament
# и TallStackUI публикуются здесь же: `composer install` доводит дело до
# `filament:upgrade` своим скриптом `post-autoload-dump`.
FROM php AS vendor

COPY --from=composer:2.10 /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_HOME=/tmp/composer \
    COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /var/www/html

COPY . .

# Рабочие каталоги в образ не копируются: их содержимое к коду не относится.
# Но `package:discover` пишет манифест пакетов уже здесь, поэтому места для него
# и для кэша фреймворка обязаны существовать до установки зависимостей.
RUN install -d \
        bootstrap/cache \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs

RUN composer install \
        --no-dev \
        --optimize-autoloader \
        --no-interaction \
        --no-progress \
        --prefer-dist \
    && composer clear-cache

# --- Сборка ассетов ---------------------------------------------------------
#
# Tailwind сканирует не только `resources/views`, но и исходники TallStackUI
# с шаблонами постраничной навигации Laravel, поэтому собранные зависимости
# приезжают сюда до запуска сборки.
FROM node:24-alpine3.24 AS assets

WORKDIR /var/www/html

# Манифесты рабочих пространств приезжают до установки: без них `npm ci`
# не знает о пакете редактора и его зависимостях, а слой установки перестаёт
# кэшироваться по изменению манифестов.
COPY package.json package-lock.json ./
COPY packages/image-editor/package.json ./packages/image-editor/

RUN npm ci --no-audit --no-fund

COPY . .
COPY --from=vendor /var/www/html/vendor ./vendor

# Корневая сборка собирает сначала пакет редактора, затем ассеты приложения:
# приложение подключает собранный вход пакета, а не его исходники.
RUN npm run build

# --- Образ приложения -------------------------------------------------------
FROM php AS app

# Приложение работает от непривилегированного пользователя. Идентификаторы
# закреплены: на рабочем сервере в контейнер монтируется только каталог общих
# настроек сервера, и подгонять их под владельца не нужно.
RUN addgroup -g 1000 app \
    && adduser -D -u 1000 -G app -h /var/www -s /bin/sh app

COPY docker/production/php.ini /etc/php85/conf.d/99-app.ini
COPY docker/production/php-fpm.conf /etc/php85/php-fpm.conf
COPY docker/production/php-fpm-pool.conf /etc/php85/php-fpm.d/www.conf

WORKDIR /var/www/html

COPY --from=vendor --chown=app:app /var/www/html ./
COPY --from=assets --chown=app:app /var/www/html/public/build ./public/build

# Кэш шаблонов и фреймворка живёт внутри контейнера и уезжает вместе с ним:
# файлов, которые пережили бы смену релиза, здесь нет.
RUN install -d -o app -g app \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache

# Настройки приходят файлом из смонтированного каталога общих настроек сервера,
# а не переменными окружения контейнера: ссылка ведёт к свежему содержимому
# и после правки редактором, которая меняет inode файла. Смонтируй сюда файл
# напрямую — и такая правка оставила бы контейнеру прежнее содержимое,
# а применение настроек без пересоздания контейнера стало бы невозможным.
RUN ln -s /var/www/shared/.env .env

USER app

EXPOSE 9000

CMD ["php-fpm", "-F"]

# --- Образ веб-сервера ------------------------------------------------------
#
# Статику отдаёт Angie из собственной копии `public`, собранной из образа
# приложения: общий том пережил бы смену релиза и показал бы новому коду
# прежние ассеты. Конфигурация приезжает шаблоном — адрес своего php-fpm
# подставляется из окружения при запуске контейнера. Портов наружу этот образ
# не открывает: их держит постоянный фронт, конфигурация которого в образ
# не собирается вовсе.
FROM docker.angie.software/angie:1.12.1-templated AS web

RUN rm -f /etc/angie/http.d/default.conf

COPY docker/production/angie/iimba.conf /etc/angie/templates/http.d/iimba.conf
COPY --from=app /var/www/html/public /var/www/html/public
