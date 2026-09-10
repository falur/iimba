# Laravel Pint Code Formatter

- Проект работает только в Docker: запускай Pint через `make` или `docker compose exec -T app`, а не на хосте.
- Стиль проверяет CI шагом `composer qa`. Отдельного обязательного прогона Pint после правки нет: когда приводить стиль, решает тот, кто делает изменение.
- Команда: `docker compose exec -T app vendor/bin/pint --format agent app tests`. Флаг `--dirty` внутри контейнера недоступен — git там не установлен, Pint отвечает «The [--dirty] option is only available when using Git», — поэтому передавай пути.
- Правила Pint не отключай комментариями и не добавляй исключения в `pint.json` без согласования.
