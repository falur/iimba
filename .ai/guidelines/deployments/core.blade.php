# Deployment

- Приложение размещается в РФ на собственной инфраструктуре: nginx, PostgreSQL, Redis с Horizon, медиа в Timeweb Object Storage. Laravel Cloud не используется.
- Развёртывание применяет и миграции схемы, и обновления справочных данных: `php artisan migrate` и `php artisan update:migrate`. Одной команды недостаточно.
