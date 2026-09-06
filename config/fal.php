<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Доступ к fal
    |--------------------------------------------------------------------------
    |
    | Ключ единой учётной записи проекта: все обращения идут от неё, поэтому
    | провайдер не может сопоставить запрос с конкретным пользователем.
    | Платформа отдаёт метаданные и цены моделей, очередь принимает генерации.
    |
    */

    'key' => (string) env(key: 'FAL_KEY', default: ''),

    /*
    |--------------------------------------------------------------------------
    | Ключ платформенного API
    |--------------------------------------------------------------------------
    |
    | Фактический счёт по каждому запросу отдаёт платформенное API, и ключом
    | генерации оно отвечает отказом: нужен отдельный ключ с правами Admin.
    | Держать его отдельно обязательно — правами он шире ключа генерации.
    |
    */

    'admin_key' => (string) env(key: 'FAL_ADMIN_KEY', default: ''),

    'platform_url' => (string) env(key: 'FAL_PLATFORM_URL', default: 'https://api.fal.ai'),

    'queue_url' => (string) env(key: 'FAL_QUEUE_URL', default: 'https://queue.fal.run'),

    'paths' => [

        'models' => (string) env(key: 'FAL_MODELS_PATH', default: 'v1/models'),

        'pricing' => (string) env(key: 'FAL_PRICING_PATH', default: 'v1/models/pricing'),

        'billing_events' => (string) env(key: 'FAL_BILLING_EVENTS_PATH', default: 'v1/models/billing-events'),

    ],

    /*
    |--------------------------------------------------------------------------
    | Таймауты
    |--------------------------------------------------------------------------
    |
    | Каждому исходящему запросу задан свой срок: каталог отвечает одним большим
    | ответом, постановка в очередь и опрос статуса — короткие, а скачивание
    | результата зависит от размера файла. Значения в секундах.
    |
    */

    'timeouts' => [

        'catalog' => (int) env(key: 'FAL_CATALOG_TIMEOUT', default: 30),

        'submit' => (int) env(key: 'FAL_SUBMIT_TIMEOUT', default: 30),

        'status' => (int) env(key: 'FAL_STATUS_TIMEOUT', default: 15),

        'download' => (int) env(key: 'FAL_DOWNLOAD_TIMEOUT', default: 60),

        'billing' => (int) env(key: 'FAL_BILLING_TIMEOUT', default: 60),

    ],

    /*
    |--------------------------------------------------------------------------
    | Опрос очереди
    |--------------------------------------------------------------------------
    |
    | Webhook не используется: приложение размещено в РФ и входящих соединений
    | от провайдера не принимает. Первое время запрос опрашивается часто,
    | дальше — реже. Значения в секундах, период — в минутах.
    |
    */

    'polling' => [

        'initial_interval' => (int) env(key: 'FAL_POLL_INITIAL_INTERVAL', default: 5),

        'initial_period_minutes' => (int) env(key: 'FAL_POLL_INITIAL_PERIOD_MINUTES', default: 3),

        'interval' => (int) env(key: 'FAL_POLL_INTERVAL', default: 30),

    ],

    /*
    |--------------------------------------------------------------------------
    | Перечень моделей изображений
    |--------------------------------------------------------------------------
    |
    | Состав каталога задаётся приложением и меняется только выпуском новой
    | версии: ни администратор, ни синхронизация модели не добавляют. Режимы
    | создания и изменения — разные эндпоинты, поэтому в каталоге это разные
    | записи. Код, убранный отсюда, остаётся в каталоге, но новых запросов
    | не принимает. За один запрос метаданных и цен провайдер принимает
    | не больше пятидесяти кодов.
    |
    */

    'catalog_batch_size' => 50,

    /*
    |--------------------------------------------------------------------------
    | Страница счёта провайдера
    |--------------------------------------------------------------------------
    |
    | События счёта читаются страницами по курсору. Провайдер ограничивает
    | частоту обращений, поэтому страница берётся крупной: суточный объём
    | укладывается в единицы запросов.
    |
    */

    'billing_events_page_size' => 5000,

    'image_models' => [
        'fal-ai/nano-banana-2',
        'fal-ai/nano-banana-pro',
        'openai/gpt-image-2',
        'fal-ai/flux-2-pro',
        'fal-ai/flux-2-max',
        'bytedance/seedream/v5/pro/text-to-image',
        'bytedance/seedream/v5/lite/text-to-image',
        'alibaba/qwen-image-3/text-to-image',
        'fal-ai/recraft/v4/text-to-image',
        'fal-ai/flux-1/schnell',
        'fal-ai/flux-2/klein/4b',
        'ideogram/v4',
        'fal-ai/nano-banana-2/edit',
        'fal-ai/nano-banana-pro/edit',
        'openai/gpt-image-2/edit',
        'fal-ai/flux-2-pro/edit',
        'fal-ai/flux-2-max/edit',
        'bytedance/seedream/v5/pro/edit',
        'bytedance/seedream/v5/lite/edit',
        'fal-ai/flux-2/klein/4b/edit',
        'ideogram/v4/image-to-image',
    ],

    /*
    |--------------------------------------------------------------------------
    | Правила расчёта цены
    |--------------------------------------------------------------------------
    |
    | Провайдер публикует формулу цены только текстом на странице модели,
    | а в ответе о ценах отдаёт одну усреднённую цифру, которая расходится
    | с фактическим счётом. Поэтому правило задаётся здесь и меняется выпуском
    | новой версии, а синхронизация лишь переносит его в каталог.
    |
    | Цены указаны в долларах за единицу тарификации, как их публикует провайдер;
    | в тысячные доли копейки их переводит синхронизация по курсу из денежного
    | контура. `first_price` — цена первой единицы, если она дороже следующих.
    | `tiers` задают цену по площади результата, `multipliers` — коэффициент
    | в тысячных долях по значению параметра, `counts_input` включает в счёт
    | мегапиксели исходного изображения.
    |
    | Модель без правила в каталог не импортируется: её цену нельзя объявить
    | до запуска. `matrix` задаёт цену сочетанием значений параметров — так
    | тарифицируется `openai/gpt-image-2`, у которого цена не выводится
    | из площади: провайдер публикует таблицу «размер × качество». `values`
    | оставляют пользователю только те значения, цену которых приложение знает,
    | а `input_price` добавляет плату за входное изображение.
    |
    */

    'pricing' => [

        'fal-ai/nano-banana-2' => [
            'unit' => 'image',
            'price' => '0.08',
            'multipliers' => [
                'resolution' => ['0.5K' => 750, '1K' => 1000, '2K' => 1500, '4K' => 2000],
            ],
        ],

        'fal-ai/nano-banana-2/edit' => [
            'unit' => 'image',
            'price' => '0.08',
            'multipliers' => [
                'resolution' => ['0.5K' => 750, '1K' => 1000, '2K' => 1500, '4K' => 2000],
            ],
        ],

        'fal-ai/nano-banana-pro' => [
            'unit' => 'image',
            'price' => '0.15',
            'multipliers' => [
                'resolution' => ['0.5K' => 1000, '1K' => 1000, '2K' => 1000, '4K' => 2000],
            ],
        ],

        'fal-ai/nano-banana-pro/edit' => [
            'unit' => 'image',
            'price' => '0.15',
            'multipliers' => [
                'resolution' => ['0.5K' => 1000, '1K' => 1000, '2K' => 1000, '4K' => 2000],
            ],
        ],

        'openai/gpt-image-2' => [
            'unit' => 'image',
            'price' => '0.401',
            'matrix' => [
                ['when' => ['image_size' => '1024x768', 'quality' => 'low'], 'price' => '0.005'],
                ['when' => ['image_size' => '1024x768', 'quality' => 'medium'], 'price' => '0.037'],
                ['when' => ['image_size' => '1024x768', 'quality' => 'high'], 'price' => '0.145'],
                ['when' => ['image_size' => '1024x1024', 'quality' => 'low'], 'price' => '0.006'],
                ['when' => ['image_size' => '1024x1024', 'quality' => 'medium'], 'price' => '0.053'],
                ['when' => ['image_size' => '1024x1024', 'quality' => 'high'], 'price' => '0.211'],
                ['when' => ['image_size' => '1024x1536', 'quality' => 'low'], 'price' => '0.005'],
                ['when' => ['image_size' => '1024x1536', 'quality' => 'medium'], 'price' => '0.042'],
                ['when' => ['image_size' => '1024x1536', 'quality' => 'high'], 'price' => '0.165'],
                ['when' => ['image_size' => '1920x1080', 'quality' => 'low'], 'price' => '0.005'],
                ['when' => ['image_size' => '1920x1080', 'quality' => 'medium'], 'price' => '0.040'],
                ['when' => ['image_size' => '1920x1080', 'quality' => 'high'], 'price' => '0.158'],
                ['when' => ['image_size' => '2560x1440', 'quality' => 'low'], 'price' => '0.007'],
                ['when' => ['image_size' => '2560x1440', 'quality' => 'medium'], 'price' => '0.056'],
                ['when' => ['image_size' => '2560x1440', 'quality' => 'high'], 'price' => '0.222'],
                ['when' => ['image_size' => '3840x2160', 'quality' => 'low'], 'price' => '0.012'],
                ['when' => ['image_size' => '3840x2160', 'quality' => 'medium'], 'price' => '0.101'],
                ['when' => ['image_size' => '3840x2160', 'quality' => 'high'], 'price' => '0.401'],
            ],
            'values' => [
                'image_size' => ['1024x768', '1024x1024', '1024x1536', '1920x1080', '2560x1440', '3840x2160'],
                'quality' => ['low', 'medium', 'high'],
            ],
        ],

        'openai/gpt-image-2/edit' => [
            'unit' => 'image',
            'price' => '0.401',
            'input_price' => '0.012',
            'matrix' => [
                ['when' => ['image_size' => '1024x768', 'quality' => 'low'], 'price' => '0.005'],
                ['when' => ['image_size' => '1024x768', 'quality' => 'medium'], 'price' => '0.037'],
                ['when' => ['image_size' => '1024x768', 'quality' => 'high'], 'price' => '0.145'],
                ['when' => ['image_size' => '1024x1024', 'quality' => 'low'], 'price' => '0.006'],
                ['when' => ['image_size' => '1024x1024', 'quality' => 'medium'], 'price' => '0.053'],
                ['when' => ['image_size' => '1024x1024', 'quality' => 'high'], 'price' => '0.211'],
                ['when' => ['image_size' => '1024x1536', 'quality' => 'low'], 'price' => '0.005'],
                ['when' => ['image_size' => '1024x1536', 'quality' => 'medium'], 'price' => '0.042'],
                ['when' => ['image_size' => '1024x1536', 'quality' => 'high'], 'price' => '0.165'],
                ['when' => ['image_size' => '1920x1080', 'quality' => 'low'], 'price' => '0.005'],
                ['when' => ['image_size' => '1920x1080', 'quality' => 'medium'], 'price' => '0.040'],
                ['when' => ['image_size' => '1920x1080', 'quality' => 'high'], 'price' => '0.158'],
                ['when' => ['image_size' => '2560x1440', 'quality' => 'low'], 'price' => '0.007'],
                ['when' => ['image_size' => '2560x1440', 'quality' => 'medium'], 'price' => '0.056'],
                ['when' => ['image_size' => '2560x1440', 'quality' => 'high'], 'price' => '0.222'],
                ['when' => ['image_size' => '3840x2160', 'quality' => 'low'], 'price' => '0.012'],
                ['when' => ['image_size' => '3840x2160', 'quality' => 'medium'], 'price' => '0.101'],
                ['when' => ['image_size' => '3840x2160', 'quality' => 'high'], 'price' => '0.401'],
            ],
            'values' => [
                'image_size' => ['1024x768', '1024x1024', '1024x1536', '1920x1080', '2560x1440', '3840x2160'],
                'quality' => ['low', 'medium', 'high'],
            ],
        ],

        'fal-ai/flux-2-pro' => [
            'unit' => 'megapixel',
            'first_price' => '0.03',
            'price' => '0.015',
            'counts_input' => true,
        ],

        'fal-ai/flux-2-pro/edit' => [
            'unit' => 'megapixel',
            'first_price' => '0.03',
            'price' => '0.015',
            'counts_input' => true,
        ],

        'fal-ai/flux-2-max' => [
            'unit' => 'megapixel',
            'first_price' => '0.07',
            'price' => '0.03',
            'counts_input' => true,
        ],

        'fal-ai/flux-2-max/edit' => [
            'unit' => 'megapixel',
            'first_price' => '0.07',
            'price' => '0.03',
            'counts_input' => true,
        ],

        'bytedance/seedream/v5/pro/text-to-image' => [
            'unit' => 'image',
            'price' => '0.135',
            'tiers' => [
                ['max_pixels' => 2359296, 'price' => '0.0675'],
                ['max_pixels' => 4194304, 'price' => '0.135'],
            ],
        ],

        'bytedance/seedream/v5/pro/edit' => [
            'unit' => 'image',
            'price' => '0.135',
            'tiers' => [
                ['max_pixels' => 2359296, 'price' => '0.0675'],
                ['max_pixels' => 4194304, 'price' => '0.135'],
            ],
        ],

        'bytedance/seedream/v5/lite/text-to-image' => [
            'unit' => 'image',
            'price' => '0.035',
        ],

        'bytedance/seedream/v5/lite/edit' => [
            'unit' => 'image',
            'price' => '0.035',
        ],

        'alibaba/qwen-image-3/text-to-image' => [
            'unit' => 'image',
            'price' => '0.075',
            'tiers' => [
                ['max_pixels' => 1400000, 'price' => '0.04'],
                ['max_pixels' => 4194304, 'price' => '0.075'],
            ],
        ],

        'fal-ai/recraft/v4/text-to-image' => [
            'unit' => 'image',
            'price' => '0.04',
        ],

        'fal-ai/flux-1/schnell' => [
            'unit' => 'megapixel',
            'price' => '0.003',
        ],

        'fal-ai/flux-2/klein/4b' => [
            'unit' => 'megapixel',
            'price' => '0.009',
            'counts_input' => true,
        ],

        'fal-ai/flux-2/klein/4b/edit' => [
            'unit' => 'megapixel',
            'price' => '0.009',
            'counts_input' => true,
        ],

        'ideogram/v4' => [
            'unit' => 'megapixel',
            'price' => '0.0025',
            'multipliers' => [
                'rendering_speed' => ['TURBO' => 3000, 'BALANCED' => 6000, 'QUALITY' => 10000],
            ],
        ],

        'ideogram/v4/image-to-image' => [
            'unit' => 'megapixel',
            'price' => '0.0025',
            'multipliers' => [
                'rendering_speed' => ['TURBO' => 3000, 'BALANCED' => 6000, 'QUALITY' => 10000],
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Прокси
    |--------------------------------------------------------------------------
    |
    | Единственный выход к провайдеру: приложение размещено в РФ, прямые
    | обращения запрещены. Узел предоставляется извне и меняется настройкой.
    |
    */

    'proxy' => (string) env(key: 'PROXY_URL', default: ''),

];
