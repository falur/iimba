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
    | Формулы количества единиц тарификации
    |--------------------------------------------------------------------------
    |
    | Себестоимость складывается из двух половин с разными владельцами: цену
    | за единицу и название единицы даёт провайдер платформенным API цен,
    | а количество единиц считает формула отсюда. Провайдер публикует свою
    | формулу только текстом на странице модели, поэтому она задаётся здесь
    | и меняется выпуском новой версии, а синхронизация лишь переносит её
    | в каталог.
    |
    | `formula` выбирает вид расчёта: `per_image` — по числу изображений,
    | `per_area` — по площади результата в единицах 2²⁰ пикселей, `per_area_steps`
    | — ступенями по площади, `first_plus_extra` — первая единица целиком,
    | каждая следующая долей `extra_unit`, `matrix` — таблицей по сочетанию
    | значений параметров.
    |
    | Ступени и значения таблицы заданы в тысячных долях единицы, множители
    | по значению параметра — в тысячных долях. `rounds_area_up` округляет
    | площадь вверх до целой единицы там, где провайдер это объявил;
    | `counts_input` добавляет к площади результата площадь исходного
    | изображения; `prompt_token_units_per_million` добавляет надбавку
    | за токены промпта; `values` оставляют пользователю только те значения,
    | число единиц которых приложение знает.
    |
    | Долларов формула не содержит: `expected_unit` и `expected_price` — снимок
    | цен провайдера от 2026-09-06, и нужны они одной лишь сверке пришедшего
    | с объявленным. Модель без формулы в каталог не импортируется: число
    | единиц её генерации нельзя объявить до запуска.
    |
    */

    'pricing' => [

        'fal-ai/nano-banana-2' => [
            'formula' => 'per_image',
            'expected_unit' => 'images',
            'expected_price' => '0.08',
            'multipliers' => [
                'resolution' => ['0.5K' => 750, '1K' => 1000, '2K' => 1500, '4K' => 2000],
            ],
        ],

        'fal-ai/nano-banana-2/edit' => [
            'formula' => 'per_image',
            'expected_unit' => 'images',
            'expected_price' => '0.08',
            'multipliers' => [
                'resolution' => ['0.5K' => 750, '1K' => 1000, '2K' => 1500, '4K' => 2000],
            ],
        ],

        'fal-ai/nano-banana-pro' => [
            'formula' => 'per_image',
            'expected_unit' => 'images',
            'expected_price' => '0.15',
            'multipliers' => [
                'resolution' => ['0.5K' => 1000, '1K' => 1000, '2K' => 1000, '4K' => 2000],
            ],
        ],

        'fal-ai/nano-banana-pro/edit' => [
            'formula' => 'per_image',
            'expected_unit' => 'images',
            'expected_price' => '0.15',
            'multipliers' => [
                'resolution' => ['0.5K' => 1000, '1K' => 1000, '2K' => 1000, '4K' => 2000],
            ],
        ],

        'openai/gpt-image-2' => [
            'formula' => 'matrix',
            'expected_unit' => 'units',
            'expected_price' => '1',
            'prompt_token_units_per_million' => 5,
            'matrix' => [
                [
                    'when' => ['image_size' => '1024x768', 'quality' => 'low'],
                    'units' => 5,
                ],
                [
                    'when' => ['image_size' => '1024x768', 'quality' => 'medium'],
                    'units' => 37,
                ],
                [
                    'when' => ['image_size' => '1024x768', 'quality' => 'high'],
                    'units' => 145,
                ],
                [
                    'when' => ['image_size' => '1024x1024', 'quality' => 'low'],
                    'units' => 6,
                ],
                [
                    'when' => ['image_size' => '1024x1024', 'quality' => 'medium'],
                    'units' => 53,
                ],
                [
                    'when' => ['image_size' => '1024x1024', 'quality' => 'high'],
                    'units' => 211,
                ],
                [
                    'when' => ['image_size' => '1024x1536', 'quality' => 'low'],
                    'units' => 5,
                ],
                [
                    'when' => ['image_size' => '1024x1536', 'quality' => 'medium'],
                    'units' => 42,
                ],
                [
                    'when' => ['image_size' => '1024x1536', 'quality' => 'high'],
                    'units' => 165,
                ],
                [
                    'when' => ['image_size' => '1920x1080', 'quality' => 'low'],
                    'units' => 5,
                ],
                [
                    'when' => ['image_size' => '1920x1080', 'quality' => 'medium'],
                    'units' => 40,
                ],
                [
                    'when' => ['image_size' => '1920x1080', 'quality' => 'high'],
                    'units' => 158,
                ],
                [
                    'when' => ['image_size' => '2560x1440', 'quality' => 'low'],
                    'units' => 7,
                ],
                [
                    'when' => ['image_size' => '2560x1440', 'quality' => 'medium'],
                    'units' => 56,
                ],
                [
                    'when' => ['image_size' => '2560x1440', 'quality' => 'high'],
                    'units' => 222,
                ],
                [
                    'when' => ['image_size' => '3840x2160', 'quality' => 'low'],
                    'units' => 12,
                ],
                [
                    'when' => ['image_size' => '3840x2160', 'quality' => 'medium'],
                    'units' => 101,
                ],
                [
                    'when' => ['image_size' => '3840x2160', 'quality' => 'high'],
                    'units' => 401,
                ],
            ],
            'values' => [
                'image_size' => ['1024x768', '1024x1024', '1024x1536', '1920x1080', '2560x1440', '3840x2160'],
                'quality' => ['low', 'medium', 'high'],
            ],
        ],

        'openai/gpt-image-2/edit' => [
            'formula' => 'matrix',
            'expected_unit' => 'units',
            'expected_price' => '1',
            'prompt_token_units_per_million' => 5,
            'matrix' => [
                [
                    'when' => ['image_size' => '1024x768', 'quality' => 'low'],
                    'units' => 11,
                ],
                [
                    'when' => ['image_size' => '1024x768', 'quality' => 'medium'],
                    'units' => 43,
                ],
                [
                    'when' => ['image_size' => '1024x768', 'quality' => 'high'],
                    'units' => 151,
                ],
                [
                    'when' => ['image_size' => '1024x1024', 'quality' => 'low'],
                    'units' => 15,
                ],
                [
                    'when' => ['image_size' => '1024x1024', 'quality' => 'medium'],
                    'units' => 61,
                ],
                [
                    'when' => ['image_size' => '1024x1024', 'quality' => 'high'],
                    'units' => 219,
                ],
                [
                    'when' => ['image_size' => '1024x1536', 'quality' => 'low'],
                    'units' => 18,
                ],
                [
                    'when' => ['image_size' => '1024x1536', 'quality' => 'medium'],
                    'units' => 54,
                ],
                [
                    'when' => ['image_size' => '1024x1536', 'quality' => 'high'],
                    'units' => 178,
                ],
                [
                    'when' => ['image_size' => '1920x1080', 'quality' => 'low'],
                    'units' => 17,
                ],
                [
                    'when' => ['image_size' => '1920x1080', 'quality' => 'medium'],
                    'units' => 53,
                ],
                [
                    'when' => ['image_size' => '1920x1080', 'quality' => 'high'],
                    'units' => 158,
                ],
                [
                    'when' => ['image_size' => '2560x1440', 'quality' => 'low'],
                    'units' => 19,
                ],
                [
                    'when' => ['image_size' => '2560x1440', 'quality' => 'medium'],
                    'units' => 68,
                ],
                [
                    'when' => ['image_size' => '2560x1440', 'quality' => 'high'],
                    'units' => 234,
                ],
                [
                    'when' => ['image_size' => '3840x2160', 'quality' => 'low'],
                    'units' => 24,
                ],
                [
                    'when' => ['image_size' => '3840x2160', 'quality' => 'medium'],
                    'units' => 113,
                ],
                [
                    'when' => ['image_size' => '3840x2160', 'quality' => 'high'],
                    'units' => 413,
                ],
            ],
            'values' => [
                'image_size' => ['1024x768', '1024x1024', '1024x1536', '1920x1080', '2560x1440', '3840x2160'],
                'quality' => ['low', 'medium', 'high'],
            ],
        ],

        'fal-ai/flux-2-pro' => [
            'formula' => 'first_plus_extra',
            'expected_unit' => 'processed megapixels',
            'expected_price' => '0.03',
            'extra_unit' => ['numerator' => 1, 'denominator' => 2],
        ],

        'fal-ai/flux-2-pro/edit' => [
            'formula' => 'first_plus_extra',
            'expected_unit' => 'processed megapixels',
            'expected_price' => '0.03',
            'extra_unit' => ['numerator' => 1, 'denominator' => 2],
            'counts_input' => true,
        ],

        'fal-ai/flux-2-max' => [
            'formula' => 'first_plus_extra',
            'expected_unit' => 'megapixels',
            'expected_price' => '0.07',
            'extra_unit' => ['numerator' => 3, 'denominator' => 7],
        ],

        'fal-ai/flux-2-max/edit' => [
            'formula' => 'first_plus_extra',
            'expected_unit' => 'processed megapixels',
            'expected_price' => '0.07',
            'extra_unit' => ['numerator' => 3, 'denominator' => 7],
            'counts_input' => true,
        ],

        'bytedance/seedream/v5/pro/text-to-image' => [
            'formula' => 'per_area_steps',
            'expected_unit' => 'units',
            'expected_price' => '0.0675',
            'steps' => [
                ['max_pixels' => 2359296, 'units' => 1000],
                ['max_pixels' => 4194304, 'units' => 2000],
            ],
        ],

        'bytedance/seedream/v5/pro/edit' => [
            'formula' => 'per_area_steps',
            'expected_unit' => 'units',
            'expected_price' => '0.0675',
            'steps' => [
                ['max_pixels' => 2359296, 'units' => 1000],
                ['max_pixels' => 4194304, 'units' => 2000],
            ],
        ],

        'bytedance/seedream/v5/lite/text-to-image' => [
            'formula' => 'per_image',
            'expected_unit' => 'images',
            'expected_price' => '0.035',
        ],

        'bytedance/seedream/v5/lite/edit' => [
            'formula' => 'per_image',
            'expected_unit' => 'images',
            'expected_price' => '0.035',
        ],

        'alibaba/qwen-image-3/text-to-image' => [
            'formula' => 'per_area_steps',
            'expected_unit' => 'units',
            'expected_price' => '0.01',
            'steps' => [
                ['max_pixels' => 1400000, 'units' => 4000],
                ['max_pixels' => 4194304, 'units' => 7500],
            ],
        ],

        'fal-ai/recraft/v4/text-to-image' => [
            'formula' => 'per_image',
            'expected_unit' => 'images',
            'expected_price' => '0.04',
        ],

        'fal-ai/flux-1/schnell' => [
            'formula' => 'per_area',
            'expected_unit' => 'megapixels',
            'expected_price' => '0.003',
            'rounds_area_up' => true,
        ],

        'fal-ai/flux-2/klein/4b' => [
            'formula' => 'per_area',
            'expected_unit' => 'megapixels',
            'expected_price' => '0.005',
        ],

        'fal-ai/flux-2/klein/4b/edit' => [
            'formula' => 'per_area',
            'expected_unit' => 'megapixels',
            'expected_price' => '0.010',
        ],

        'ideogram/v4' => [
            'formula' => 'per_area',
            'expected_unit' => 'units',
            'expected_price' => '0.01',
            'multipliers' => [
                'rendering_speed' => ['TURBO' => 750, 'BALANCED' => 1500, 'QUALITY' => 2500],
            ],
        ],

        'ideogram/v4/image-to-image' => [
            'formula' => 'per_area',
            'expected_unit' => 'units',
            'expected_price' => '0.01',
            'multipliers' => [
                'rendering_speed' => ['TURBO' => 750, 'BALANCED' => 1500, 'QUALITY' => 2500],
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
