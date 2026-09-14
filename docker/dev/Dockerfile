# syntax=docker/dockerfile:1

FROM alpine:3.24

ARG WWWUID=1000
ARG WWWGID=1000

COPY --from=composer:2.10 /usr/bin/composer /usr/local/bin/composer

# PHP и все расширения ставятся готовыми бинарными пакетами Alpine:
# ни одно расширение не собирается из исходников, toolchain в образ не попадает.
# `ffmpeg` нужен ради `ffprobe`: им читается длительность загруженного ролика.
# Без неё модели изменения видео, не предлагающие выбор длины, объявить цену не могут —
# длина результата у них равна длине исходника.
RUN apk add --no-cache \
        tzdata \
        ffmpeg \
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

# Приложение работает от непривилегированного пользователя с UID и GID хоста,
# чтобы файлы примонтированного проекта не оказывались во владении root.
RUN set -eux; \
    if ! getent group "${WWWGID}" > /dev/null; then \
        addgroup -g "${WWWGID}" app; \
    fi; \
    if ! getent passwd "${WWWUID}" > /dev/null; then \
        adduser -D -u "${WWWUID}" -G "$(getent group "${WWWGID}" | cut -d: -f1)" -h /home/app -s /bin/sh app; \
    fi; \
    install -d -m 0777 /tmp/composer

COPY docker/dev/php.ini /etc/php85/conf.d/99-app.ini
COPY docker/dev/php-fpm.conf /etc/php85/php-fpm.conf
COPY docker/dev/php-fpm-pool.conf /etc/php85/php-fpm.d/www.conf

ENV COMPOSER_HOME=/tmp/composer \
    COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /var/www/html

EXPOSE 9000

# `-R` разрешает мастеру php-fpm работать от root: когда UID хоста нулевой,
# без флага мастер отказывается стартовать, а nginx следом не находит upstream.
# При непривилегированном WWWUID флаг ничего не меняет.
CMD ["php-fpm", "-F", "-R"]
