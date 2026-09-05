# Laravel Pint Code Formatter

- Проект работает только в Docker: запускай Pint через `make` или `docker compose exec -T app`, а не на хосте.
- После изменения PHP-файлов приведи стиль: `docker compose exec -T app vendor/bin/pint --format agent app tests`.
- Флаг `--dirty` внутри контейнера недоступен: git там не установлен, Pint отвечает «The [--dirty] option is only available when using Git». Передавай пути.
- Не запускай `pint --test`: правь стиль, а не проверяй его. Правила Pint не отключай комментариями и не добавляй исключения в `pint.json` без согласования.
