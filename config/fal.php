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

    /*
    |--------------------------------------------------------------------------
    | Хранилище провайдера
    |--------------------------------------------------------------------------
    |
    | Часть моделей принимает исходный файл только ссылкой: поле объявлено
    | адресом с пределом длины либо модель читает его сетевым запросом,
    | и содержимое в `data:`-ссылке такой модели не передать. Файл для них
    | загружается в хранилище провайдера, и в запрос идёт выданный им адрес.
    |
    */

    'storage_url' => (string) env(key: 'FAL_STORAGE_URL', default: 'https://rest.fal.ai'),

    'paths' => [

        'models' => (string) env(key: 'FAL_MODELS_PATH', default: 'v1/models'),

        'pricing' => (string) env(key: 'FAL_PRICING_PATH', default: 'v1/models/pricing'),

        'billing_events' => (string) env(key: 'FAL_BILLING_EVENTS_PATH', default: 'v1/models/billing-events'),

        'upload' => (string) env(key: 'FAL_UPLOAD_PATH', default: 'storage/upload/initiate'),

    ],

    /*
    |--------------------------------------------------------------------------
    | Таймауты
    |--------------------------------------------------------------------------
    |
    | Каждому исходящему запросу задан свой срок: каталог отвечает одним большим
    | ответом, постановка в очередь и опрос статуса — короткие, а скачивание
    | результата и загрузка исходного файла зависят от размера файла.
    | Значения в секундах.
    |
    */

    'timeouts' => [

        'catalog' => (int) env(key: 'FAL_CATALOG_TIMEOUT', default: 30),

        'submit' => (int) env(key: 'FAL_SUBMIT_TIMEOUT', default: 30),

        'upload' => (int) env(key: 'FAL_UPLOAD_TIMEOUT', default: 120),

        'status' => (int) env(key: 'FAL_STATUS_TIMEOUT', default: 15),

        'download' => (int) env(key: 'FAL_DOWNLOAD_TIMEOUT', default: 180),

        'billing' => (int) env(key: 'FAL_BILLING_TIMEOUT', default: 60),

    ],

    /*
    |--------------------------------------------------------------------------
    | Подготовительная ступень
    |--------------------------------------------------------------------------
    |
    | Часть моделей озвучки сначала снимает с образца слепок голоса отдельным
    | обращением и только потом озвучивает текст. Обе ступени принадлежат
    | одной генерации, поэтому первую задача запуска дожидается сама: срок
    | ожидания ограничен, иначе задача погибла бы на нём, оставив генерацию
    | без подтверждённого запроса. Значения в секундах.
    |
    */

    'preparation' => [

        'timeout' => (int) env(key: 'FAL_PREPARATION_TIMEOUT', default: 90),

        'interval' => (int) env(key: 'FAL_PREPARATION_POLL_INTERVAL', default: 3),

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
    | Присмотр за генерациями
    |--------------------------------------------------------------------------
    |
    | Каждый шаг обработки оставляет отметку присмотра на срок, к которому шаг
    | обязан завершиться, и сам её не продлевает: погибший шаг даёт ей
    | протухнуть, и сторож возвращает генерацию в обработку. Запас поверх срока
    | шага покрывает ожидание задачи в очереди. Генерация моложе порога
    | брошенной не считается: между созданием записи и первой отметкой проходит
    | короткое время. Значения в секундах.
    |
    */

    'watch' => [

        'grace' => (int) env(key: 'FAL_WATCH_GRACE', default: 30),

        'abandoned_after' => (int) env(key: 'FAL_WATCH_ABANDONED_AFTER', default: 60),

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
    | Перечень моделей видео
    |--------------------------------------------------------------------------
    |
    | Состав каталога задаётся приложением и меняется только выпуском новой
    | версии. Создание по тексту, оживление изображения и изменение видео —
    | разные эндпоинты, поэтому в каталоге это разные записи. Коды и фактические
    | цены сняты живьём и записаны
    | в `docs/artifacts/researches/2026-09-07_22-16_fal-video-prices-live.md`.
    |
    | Модели `fal-ai/wan/v2.2-a14b` в перечень не входят: длину результата они
    | задают числом кадров, а не секундами, и пересчёта кадров приложение
    | не делает.
    |
    */

    'video_models' => [
        'fal-ai/veo3.1',
        'fal-ai/veo3.1/fast',
        'fal-ai/veo3.1/lite',
        'fal-ai/kling-video/v3/pro/text-to-video',
        'fal-ai/kling-video/v3/standard/text-to-video',
        'fal-ai/kling-video/v2.5-turbo/pro/text-to-video',
        'bytedance/seedance-2.0/text-to-video',
        'bytedance/seedance-2.0/mini/text-to-video',
        'alibaba/wan-3.0/text-to-video',
        'fal-ai/wan/v2.7/text-to-video',
        'xai/grok-imagine-video/text-to-video',
        'google/gemini-omni-flash/v1.1/text-to-video',
        'fal-ai/minimax/hailuo-02/standard/text-to-video',
        'minimax/h3-max/text-to-video',
        'minimax/h3-max-turbo/text-to-video',
        'fal-ai/pixverse/v6/text-to-video',
        'fal-ai/veo3.1/image-to-video',
        'fal-ai/veo3.1/fast/image-to-video',
        'fal-ai/veo3.1/lite/image-to-video',
        'fal-ai/kling-video/v3/pro/image-to-video',
        'fal-ai/kling-video/v3/standard/image-to-video',
        'fal-ai/kling-video/v2.5-turbo/pro/image-to-video',
        'bytedance/seedance-2.0/image-to-video',
        'bytedance/seedance-2.0/mini/image-to-video',
        'alibaba/wan-3.0/image-to-video',
        'fal-ai/wan/v2.7/image-to-video',
        'xai/grok-imagine-video/image-to-video',
        'google/gemini-omni-flash/v1.1/image-to-video',
        'fal-ai/minimax/hailuo-02/standard/image-to-video',
        'minimax/h3-max/image-to-video',
        'minimax/h3-max-turbo/image-to-video',
        'fal-ai/pixverse/v6/image-to-video',
        'fal-ai/kling-video/o3/pro/video-to-video/edit',
        'fal-ai/kling-video/o3/standard/video-to-video/edit',
        'fal-ai/wan/v2.7/edit-video',
        'alibaba/happy-horse/video-edit',
        'xai/grok-imagine-video/edit-video',
        'google/gemini-omni-flash/v1.1/edit',
    ],

    /*
    |--------------------------------------------------------------------------
    | Формулы количества единиц тарификации видео
    |--------------------------------------------------------------------------
    |
    | Устроено так же, как у изображений: цену за единицу и её название даёт
    | платформенное API цен, а количество единиц считает формула отсюда.
    |
    | `formula` выбирает вид расчёта: `per_second` — по числу секунд заказанной
    | длительности, `per_video` — одна единица за ролик, `per_kilotoken` —
    | по тысячам токенов результата, которые провайдер выводит из ширины,
    | высоты, длительности и частоты кадров.
    |
    | Множители заданы в тысячных долях и считаются **от цены платформенного
    | API**, а не от цены со страницы модели: замер 2026-09-07 показал, что они
    | совпадают далеко не всегда и по разным правилам. `multipliers` привязаны
    | к значению одного параметра, `combinations` — к сочетанию значений,
    | `factor` — постоянный множитель там, где расхождение ни от чего не зависит.
    | Сочетание, которого в списке нет, цену не меняет, поэтому базовая
    | настройка в него не заносится. `values` оставляют пользователю только те
    | значения, цену которых приложение знает.
    |
    | `expected_unit` и `expected_price` — снимок ответа платформенного API
    | от 2026-09-07, и нужны они одной лишь сверке пришедшего с объявленным.
    |
    */

    'video_pricing' => [

        'fal-ai/veo3.1' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.40',
            'combinations' => [
                ['when' => ['resolution' => '720p', 'generate_audio' => 'false'], 'factor' => 500],
                ['when' => ['resolution' => '1080p', 'generate_audio' => 'false'], 'factor' => 500],
                ['when' => ['resolution' => '4k', 'generate_audio' => 'false'], 'factor' => 1000],
                ['when' => ['resolution' => '4k', 'generate_audio' => 'true'], 'factor' => 1500],
            ],
        ],

        'fal-ai/veo3.1/fast' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.15',
            'combinations' => [
                ['when' => ['resolution' => '720p', 'generate_audio' => 'false'], 'factor' => 667],
                ['when' => ['resolution' => '1080p', 'generate_audio' => 'false'], 'factor' => 667],
                ['when' => ['resolution' => '4k', 'generate_audio' => 'false'], 'factor' => 2000],
                ['when' => ['resolution' => '4k', 'generate_audio' => 'true'], 'factor' => 2334],
            ],
        ],

        'fal-ai/veo3.1/lite' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.05',
            'combinations' => [
                ['when' => ['resolution' => '720p', 'generate_audio' => 'false'], 'factor' => 600],
                ['when' => ['resolution' => '1080p', 'generate_audio' => 'true'], 'factor' => 1600],
            ],
        ],

        'fal-ai/kling-video/v3/pro/text-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.14',
            'multipliers' => [
                'generate_audio' => ['false' => 800, 'true' => 1200],
            ],
        ],

        'fal-ai/kling-video/v3/standard/text-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.14',
            'multipliers' => [
                'generate_audio' => ['false' => 600, 'true' => 900],
            ],
        ],

        'fal-ai/kling-video/v2.5-turbo/pro/text-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.07',
        ],

        'bytedance/seedance-2.0/text-to-video' => [
            'formula' => 'per_kilotoken',
            'expected_unit' => '1000 tokens',
            'expected_price' => '0.014',
            'frames_per_second' => 24,
            'multipliers' => [
                'resolution' => ['4k' => 572],
            ],
            'values' => [
                'aspect_ratio' => ['16:9', '9:16', '1:1', '21:9'],
            ],
        ],

        'bytedance/seedance-2.0/mini/text-to-video' => [
            'formula' => 'per_kilotoken',
            'expected_unit' => '1000 tokens',
            'expected_price' => '0.007',
            'frames_per_second' => 24,
            'values' => [
                'aspect_ratio' => ['16:9', '9:16', '1:1', '21:9'],
            ],
        ],

        'alibaba/wan-3.0/text-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.05',
            'multipliers' => [
                'resolution' => ['480p' => 1000, '720p' => 2000, '1080p' => 4000],
            ],
        ],

        'fal-ai/wan/v2.7/text-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.10',
            'multipliers' => [
                'resolution' => ['720p' => 1000, '1080p' => 1500],
            ],
        ],

        'xai/grok-imagine-video/text-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.05',
            'multipliers' => [
                'resolution' => ['480p' => 1000, '720p' => 1400],
            ],
        ],

        'google/gemini-omni-flash/v1.1/text-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.03',
            'multipliers' => [
                'resolution' => ['360p' => 1000, '720p' => 3334, '1080p' => 5000, '4k' => 10000],
            ],
        ],

        'fal-ai/minimax/hailuo-02/standard/text-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.045',
        ],

        'minimax/h3-max/text-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.0125',
            'multipliers' => [
                'resolution' => ['480P' => 1000, '768P' => 1600],
            ],
        ],

        'minimax/h3-max-turbo/text-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.00625',
            'multipliers' => [
                'resolution' => ['480P' => 1000, '768P' => 1600],
            ],
        ],

        'fal-ai/pixverse/v6/text-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.005',
            'multipliers' => [
                'resolution' => ['360p' => 7000, '540p' => 9000, '720p' => 12000, '1080p' => 23000],
            ],
        ],

        // Оживление изображения тарифицируется как создание по тексту той же линейки:
        // цена платформенного API у пары кодов совпадает.
        'fal-ai/veo3.1/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.40',
            'combinations' => [
                ['when' => ['resolution' => '720p', 'generate_audio' => 'false'], 'factor' => 500],
                ['when' => ['resolution' => '1080p', 'generate_audio' => 'false'], 'factor' => 500],
                ['when' => ['resolution' => '4k', 'generate_audio' => 'false'], 'factor' => 1000],
                ['when' => ['resolution' => '4k', 'generate_audio' => 'true'], 'factor' => 1500],
            ],
        ],

        'fal-ai/veo3.1/fast/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.15',
            'combinations' => [
                ['when' => ['resolution' => '720p', 'generate_audio' => 'false'], 'factor' => 667],
                ['when' => ['resolution' => '1080p', 'generate_audio' => 'false'], 'factor' => 667],
                ['when' => ['resolution' => '4k', 'generate_audio' => 'false'], 'factor' => 2000],
                ['when' => ['resolution' => '4k', 'generate_audio' => 'true'], 'factor' => 2334],
            ],
        ],

        'fal-ai/veo3.1/lite/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.05',
            'combinations' => [
                ['when' => ['resolution' => '720p', 'generate_audio' => 'false'], 'factor' => 600],
                ['when' => ['resolution' => '1080p', 'generate_audio' => 'true'], 'factor' => 1600],
            ],
        ],

        'fal-ai/kling-video/v3/pro/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.14',
            'multipliers' => [
                'generate_audio' => ['false' => 800, 'true' => 1200],
            ],
        ],

        'fal-ai/kling-video/v3/standard/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.14',
            'multipliers' => [
                'generate_audio' => ['false' => 600, 'true' => 900],
            ],
        ],

        'fal-ai/kling-video/v2.5-turbo/pro/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.07',
        ],

        'bytedance/seedance-2.0/image-to-video' => [
            'formula' => 'per_kilotoken',
            'expected_unit' => '1000 tokens',
            'expected_price' => '0.014',
            'frames_per_second' => 24,
            'multipliers' => [
                'resolution' => ['4k' => 572],
            ],
            'values' => [
                'aspect_ratio' => ['16:9', '9:16', '1:1', '21:9'],
            ],
        ],

        'bytedance/seedance-2.0/mini/image-to-video' => [
            'formula' => 'per_kilotoken',
            'expected_unit' => '1000 tokens',
            'expected_price' => '0.007',
            'frames_per_second' => 24,
            'values' => [
                'aspect_ratio' => ['16:9', '9:16', '1:1', '21:9'],
            ],
        ],

        'alibaba/wan-3.0/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.05',
            'multipliers' => [
                'resolution' => ['480p' => 1000, '720p' => 2000, '1080p' => 4000],
            ],
        ],

        'fal-ai/wan/v2.7/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.10',
            'multipliers' => [
                'resolution' => ['720p' => 1000, '1080p' => 1500],
            ],
        ],

        'xai/grok-imagine-video/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.05',
            'multipliers' => [
                'resolution' => ['480p' => 1000, '720p' => 1400],
            ],
        ],

        'google/gemini-omni-flash/v1.1/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.03',
            'multipliers' => [
                'resolution' => ['360p' => 1000, '720p' => 3334, '1080p' => 5000, '4k' => 10000],
            ],
        ],

        'fal-ai/minimax/hailuo-02/standard/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.045',
        ],

        'minimax/h3-max/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.0125',
            'multipliers' => [
                'resolution' => ['480P' => 1000, '768P' => 1600],
            ],
        ],

        'minimax/h3-max-turbo/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.00625',
            'multipliers' => [
                'resolution' => ['480P' => 1000, '768P' => 1600],
            ],
        ],

        'fal-ai/pixverse/v6/image-to-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.005',
            'multipliers' => [
                'resolution' => ['360p' => 7000, '540p' => 9000, '720p' => 12000, '1080p' => 23000],
            ],
        ],

        'fal-ai/kling-video/o3/pro/video-to-video/edit' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.14',
            'factor' => 1200,
        ],

        'fal-ai/kling-video/o3/standard/video-to-video/edit' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.14',
            'factor' => 900,
        ],

        'fal-ai/wan/v2.7/edit-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.10',
            'multipliers' => [
                'resolution' => ['720p' => 1000, '1080p' => 1500],
            ],
        ],

        'alibaba/happy-horse/video-edit' => [
            'formula' => 'per_second',
            'expected_unit' => 'units',
            'expected_price' => '0.14',
            'multipliers' => [
                'resolution' => ['720p' => 2000, '1080p' => 4000],
            ],
        ],

        'xai/grok-imagine-video/edit-video' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.05',
            'multipliers' => [
                'resolution' => ['480p' => 1200, '720p' => 1600],
            ],
            'values' => [
                'resolution' => ['480p', '720p'],
            ],
        ],

        'google/gemini-omni-flash/v1.1/edit' => [
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.03',
            'multipliers' => [
                'resolution' => ['360p' => 1000, '720p' => 3334, '1080p' => 5000, '4k' => 10000],
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Перечень аудио-моделей
    |--------------------------------------------------------------------------
    |
    | Состав каталога задаётся приложением и меняется только выпуском новой
    | версии. Вид — озвучка, музыка, эффекты, расшифровка, изменение аудио
    | или звук к видео — стоит здесь, потому что категория провайдера этих
    | видов не различает: у всех она одна.
    |
    | `operation` уточняет вид изменения аудио: переделка по описанию,
    | продление и достройка, очистка записи или разделение на дорожки.
    | Пользователь выбирает операцию до модели, поэтому она свойство записи.
    |
    | `source_file` объявляет, что модель принимает готовым файлом: `audio` —
    | запись, `video` — ролик. Отсюда берутся допустимые форматы загрузки
    | и история, из которой предлагается выбор. Виду, который с готового файла
    | начинается, объявлять нечего — он и есть ответ, — а вот у озвучки
    | образцом голоса говорит не всякая модель, и отличает их только этот
    | ключ. Схема провайдера на вопрос не отвечает вовсе:
    | `fal-ai/elevenlabs/audio-isolation` объявляет поля и записи, и ролика
    | сразу, а шлём мы ей только запись.
    |
    | `source_seconds_max` — предел длительности исходного файла у моделей,
    | которые его объявляют не схемой, а страницей: обе модели Mirelo
    | озвучивают за запуск не больше десяти секунд ролика.
    |
    | `preparation` описывает первую ступень двухступенчатой модели: отдельный
    | эндпоинт, превращающий образец в слепок голоса, и формулу его цены.
    | Цену за единицу по нему снимает та же синхронизация, а объявленная цена
    | модели — сумма обеих ступеней.
    |
    | `formula` выбирает вид расчёта количества единиц и следует из единицы,
    | которую отдаёт платформенное API цен: `per_kilocharacter` для
    | `1000 characters`, `per_second` для `seconds`, `per_minute` для `minutes`,
    | `per_generation` для `audios` и `generations`. Сам расчёт всегда идёт
    | по цене провайдера; `expected_unit` и `expected_price` — снимок цен
    | от 2026-09-20, и нужны они одной лишь сверке пришедшего с объявленным.
    |
    | `whole_units` объявляет модель, у которой провайдер берёт не меньше
    | целой единицы: три секунды музыки стоят у неё как минута, а сорок
    | знаков — как тысяча. Из формулы это не следует — соседние модели
    | одного провайдера тарифицируются и дробно, и целыми единицами, —
    | поэтому признак ставится только там, где счёт провайдера по живой
    | генерации подтвердил целую единицу. Без него объявленная цена
    | оказывается в разы ниже факта, и разницу дописывает суточная сверка
    | уже после того, как пользователь увидел сумму.
    |
    | `completed_units` объявляет обратное `whole_units`: провайдер берёт
    | только за законченные единицы, а начатую отбрасывает — тысяча сто знаков
    | стоят у такой модели ровно тысячу. Оба признака сразу модель не несёт:
    | это одно и то же округление в разные стороны. Рядом с `completed_units`
    | обязателен `billed_min_units`, иначе заказ короче единицы обошёлся бы
    | даром: счёт за него провайдер всё равно выставляет.
    |
    | `billed_min_units` объявляет наименьший счёт модели: сколько бы единиц
    | ни заказали, меньше этого числа провайдер не выставляет. От `whole_units`
    | это отличается тем, что округляется не начатая единица, а весь счёт:
    | заказанная секунда и заказанные три у такой модели стоят одинаково,
    | а четыре — уже дороже. Как и остальное здесь, узнаётся оно счётом
    | провайдера по живым генерациям разной длительности.
    |
    | `billed_samples` — за сколько вариантов провайдер берёт плату за один
    | запрос, `billed_extra_units` — сколько единиц он приписывает к готовому
    | счёту, выдав чуть больше заказанного и округлив выданное вверх.
    | Приписка считается после вариантов: провайдер округляет весь счёт разом,
    | а не каждый вариант по отдельности. Обе величины — свойства модели,
    | а не формулы, и ставятся только там, где счёт провайдера их подтвердил.
    |
    | `fixed` — значения полей, которые уходят провайдеру всегда. Без них
    | запрос не выполнится или выполнится дороже объявленного: `output_format`
    | у MiniMax по умолчанию возвращает звук строкой прямо в теле ответа,
    | у Sonilo — отдаёт `aac` вместо mp3, а Mirelo по умолчанию отдаёт два
    | варианта и счёт за оба. Имена полей у моделей разные, поэтому они
    | перечисляются, а не выводятся. Значение бывает и списком — им задаётся
    | перечень дорожек разделения: провайдер отдаёт дорожки по своему
    | умолчанию, а состав результата — решение приложения, и меняется оно
    | выпуском версии.
    |
    | `name` — название, которым модель показывается пользователю вместо
    | названия провайдера. Нужно оно там, где провайдер зовёт два разных
    | эндпоинта одинаково: в выборе модели они оказываются двумя строками
    | с одним именем, и различить их пользователю нечем. Нужно оно и там,
    | где имя провайдера не говорит ничего: рядом с «V1.1 Video to Sound
    | Effects» строка «V1.1» не объясняет, что эта модель делает. Название
    | администратора важнее и этого: оно задаётся в карточке модели.
    |
    | `lyrics_required` объявляет модель, которая без текста песни отвечает
    | отказом. Схема входа объявляет это поле необязательным, и узнаётся
    | расхождение живой генерацией — как и всё остальное в этом перечне.
    | Без признака пользователь тратит попытку и получает «Ошибка» вместо
    | подписи под полем.
    |
    | `voices` задаёт перечень голосов там, где схема модели его не объявляет,
    | то есть поле голоса у неё свободная строка, или где владелец хочет
    | предложить больше объявленного. Пустой перечень означает, что голоса
    | берутся из схемы: её перечисление, а при его отсутствии — единственное
    | значение поля голоса по умолчанию.
    |
    */

    'audio_models' => [

        // Озвучка: все девять тарифицируются за тысячу знаков введённого
        // текста и длительности не имеют — она выходит какой выйдет.
        'fal-ai/elevenlabs/tts/eleven-v3' => [
            'kind' => 'speech',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.10',
            'voices' => ['Rachel'],
        ],

        'fal-ai/elevenlabs/tts/multilingual-v2' => [
            'kind' => 'speech',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.10',
            'voices' => ['Rachel'],
        ],

        'fal-ai/elevenlabs/tts/turbo-v2.5' => [
            'kind' => 'speech',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.05',
            'voices' => ['Rachel'],
        ],

        'fal-ai/minimax/speech-2.8-hd' => [
            'kind' => 'speech',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.10',
            'fixed' => ['output_format' => 'url'],
            'voices' => ['Wise_Woman'],
        ],

        'fal-ai/minimax/speech-2.8-turbo' => [
            'kind' => 'speech',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.06',
            'fixed' => ['output_format' => 'url'],
            'voices' => ['Wise_Woman'],
        ],

        'fal-ai/inworld-tts' => [
            'kind' => 'speech',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.01',
        ],

        'xai/tts/v1' => [
            'kind' => 'speech',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.015',
        ],

        'fal-ai/gemini-3.1-flash-tts' => [
            'kind' => 'speech',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.05',
        ],

        'alibaba/qwen-audio-3-tts' => [
            'kind' => 'speech',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.05',
        ],

        // Музыка.
        'elevenlabs/music/v2.5' => [
            'kind' => 'music',
            'formula' => 'per_minute',
            'expected_unit' => 'minutes',
            'expected_price' => '0.60',
            'whole_units' => true,
        ],

        // Обе модели MiniMax без текста песни отвечают отказом: поле объявлено
        // схемой необязательным, а запрос без него провайдер не принимает.
        // Узнаётся это живой генерацией, поэтому объявляет перечень.
        'minimax/music-3' => [
            'kind' => 'music',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.002',
            'lyrics_required' => true,
        ],

        'fal-ai/minimax-music/v2.6' => [
            'kind' => 'music',
            'formula' => 'per_generation',
            'expected_unit' => 'audios',
            'expected_price' => '0.15',
            'lyrics_required' => true,
        ],

        'fal-ai/lyria3/pro' => [
            'kind' => 'music',
            'formula' => 'per_generation',
            'expected_unit' => 'audios',
            'expected_price' => '0.08',
        ],

        'google/lyria-3.5' => [
            'kind' => 'music',
            'formula' => 'per_generation',
            'expected_unit' => 'generations',
            'expected_price' => '0.10',
        ],

        'fal-ai/stable-audio-25/text-to-audio' => [
            'kind' => 'music',
            'formula' => 'per_generation',
            'expected_unit' => 'audios',
            'expected_price' => '0.20',
        ],

        // Счёт провайдера по живой генерации: десять заказанных секунд обошлись
        // в целую минуту — модель берёт не меньше целой единицы.
        'cassetteai/music-generator' => [
            'kind' => 'music',
            'formula' => 'per_minute',
            'expected_unit' => 'minutes',
            'expected_price' => '0.02',
            'whole_units' => true,
        ],

        'fal-ai/ace-step' => [
            'kind' => 'music',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.0002',
        ],

        // Звуковые эффекты.
        'fal-ai/elevenlabs/sound-effects/v2' => [
            'kind' => 'sound_effect',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.002',
        ],

        // Модель выдаёт чуть больше заказанного, а счёт провайдер выставляет
        // за выданное, округлённое вверх: два заказанных секунды обошлись
        // в три. Поэтому к заказанным единицам приписывается одна начатая —
        // `billed_extra_units`.
        'mirelo-ai/sfx1.6/text-to-audio' => [
            'kind' => 'sound_effect',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.01',
            'billed_extra_units' => 1,
            'fixed' => ['num_samples' => '1'],
        ],

        'cassetteai/sound-effects-generator' => [
            'kind' => 'sound_effect',
            'formula' => 'per_generation',
            'expected_unit' => 'generations',
            'expected_price' => '0.01',
        ],

        // Меньше трёх секунд провайдер не выставляет: счёт по двум живым
        // генерациям — заказанная секунда и заказанные три — оказался
        // одинаковым, по три единицы, а выданная запись в обоих случаях
        // была ровно заказанной длины. Значит, округляется не длительность,
        // а сам счёт, — `billed_min_units`.
        //
        // Формат отдаваемого файла модель называет полем `audio_format`:
        // поля `output_format` в её схеме нет вовсе, и запрос с ним уходил
        // впустую — провайдер отдавал `aac` по своему умолчанию.
        'sonilo/v1.1/text-to-sound-effects' => [
            'kind' => 'sound_effect',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.0018',
            'billed_min_units' => 3,
            'fixed' => ['audio_format' => 'mp3'],
        ],

        // Расшифровка речи в текст. Число единиц тут даёт не заказанная
        // величина, а длительность загруженной записи: она читается из файла
        // при загрузке, и цена известна до запуска. Поля языка приложение
        // не шлёт — язык эти модели определяют сами значением по умолчанию,
        // и расстановку знаков препинания приложение тоже оставляет
        // провайдеру. Из ответа берётся один сплошной текст: разбивку
        // по говорящим и отметки звуковых событий приложение отбрасывает.
        //
        // Модели с тарификацией по машинному времени сюда не попадают
        // по общему правилу каталога — так отсеиваются `fal-ai/wizper`
        // и `fal-ai/speech-to-text`.
        'fal-ai/elevenlabs/speech-to-text/scribe-v2' => [
            'kind' => 'transcription',
            'formula' => 'per_minute',
            'expected_unit' => 'minutes',
            'expected_price' => '0.008',
            'whole_units' => true,
        ],

        'nvidia/nemotron-asr-multilingual/asr' => [
            'kind' => 'transcription',
            'formula' => 'per_minute',
            'expected_unit' => 'minutes',
            'expected_price' => '0.008',
        ],

        'fal-ai/cohere-transcribe' => [
            'kind' => 'transcription',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.0000695',
        ],

        // Озвучка голосом с загруженного образца. Голоса из справочника
        // у этих моделей не берутся: голос приносит сама запись пользователя,
        // а поле образца у каждой модели своё. Модели, объявляющие себя
        // говорящими с образца, но поля образца не имеющие, в перечень
        // не входят: передать им запись нечем.
        'fal-ai/chatterbox/text-to-speech' => [
            'kind' => 'speech',
            'source_file' => 'audio',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.025',
            'whole_units' => true,
        ],

        // Обе модели берут не меньше целой тысячи знаков: счёт провайдера
        // по живым генерациям на 27 и 39 знаков — ровно одна единица,
        // а на 1102 и 1134 знака — ровно две. Вторая пара чисел и отличает
        // целую единицу вверх от дробного счёта: он дал бы 1,102 и 1,134.
        'resemble-ai/chatterboxhd/text-to-speech' => [
            'kind' => 'speech',
            'source_file' => 'audio',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.04',
            'whole_units' => true,
        ],

        // Эта модель, в отличие от двух соседних, начатую тысячу знаков
        // отбрасывает и берёт только за законченные, а за текст короче
        // тысячи выставляет одну единицу. Счёт провайдера по пяти живым
        // генерациям: 27, 1102, 1134, 1674 и 2269 знаков дали 1, 1, 1, 1
        // и 2 единицы. Целая единица вверх дала бы 1, 2, 2, 2 и 3, простой
        // дробный счёт — 1, 1.102, 1.134, 1.674 и 2.269; через все пять точек
        // проходит только отбрасывание начатой единицы с наименьшим счётом
        // в одну. Запрос в 1674 знака отличал его от округления к ближайшему.
        'fal-ai/zonos' => [
            'kind' => 'speech',
            'source_file' => 'audio',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.05',
            'completed_units' => true,
            'billed_min_units' => 1,
        ],

        // Выбор модели синтеза у `f5-tts` обязателен и значения по умолчанию
        // не имеет: запрос без него провайдер отклоняет на входе. Выбор
        // принадлежит приложению, а не пользователю, — в форме его нет, —
        // поэтому уходит основная из двух.
        'fal-ai/f5-tts' => [
            'kind' => 'speech',
            'source_file' => 'audio',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.05',
            'fixed' => ['model_type' => 'F5-TTS'],
        ],

        // Две ступени: `clone-voice` снимает с образца слепок голоса,
        // `text-to-speech` озвучивает им текст. Озвучка идёт за тысячу
        // знаков и берёт начатую тысячу целой: 1102 знака обошлись ровно
        // в две единицы.
        //
        // Подготовка по счёту провайдера идёт **за генерацию**, хотя цену
        // он объявляет за минуту и единицу в счёте называет `minutes`.
        // Семь живых генераций с образцами в 3, 4, 5, 81 и 161 секунду дали
        // ровно одну единицу каждая — ни целая минута вверх, ни отбрасывание
        // начатой минуты этого не объясняют: образец в 161 секунду дал бы
        // у них 3 и 2 единицы. Эндпоинт берёт из образца только начало,
        // поэтому его длительность в счёт не входит вовсе. Ожидаемая единица
        // оставлена прежней: сверка сравнивает её с тем, что отдаёт
        // платформенное API цен, а оно по-прежнему отдаёт `minutes`.
        'fal-ai/qwen-3-tts/text-to-speech/1.7b' => [
            'kind' => 'speech',
            'source_file' => 'audio',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.09',
            'whole_units' => true,
            'preparation' => [
                'model_code' => 'fal-ai/qwen-3-tts/clone-voice/1.7b',
                'formula' => 'per_generation',
                'expected_unit' => 'minutes',
                'expected_price' => '0.0008',
            ],
        ],

        // Младшая пара считает так же, как старшая: счёт живых генераций
        // на 1102 и 1134 знака — ровно две тысячи знаков за озвучку,
        // а снятие слепка голоса с образцов в 3, 81 и 161 секунду — ровно
        // одна единица за каждое.
        'fal-ai/qwen-3-tts/text-to-speech/0.6b' => [
            'kind' => 'speech',
            'source_file' => 'audio',
            'formula' => 'per_kilocharacter',
            'expected_unit' => '1000 characters',
            'expected_price' => '0.07',
            'whole_units' => true,
            'preparation' => [
                'model_code' => 'fal-ai/qwen-3-tts/clone-voice/0.6b',
                'formula' => 'per_generation',
                'expected_unit' => 'minutes',
                'expected_price' => '0.0007',
            ],
        ],

        // Изменение аудио: переделка готовой записи по описанию.
        'fal-ai/stable-audio-3/medium/audio-to-audio' => [
            'kind' => 'audio_edit',
            'operation' => 'rework',
            'formula' => 'per_generation',
            'expected_unit' => 'audios',
            'expected_price' => '0.0417',
            'fixed' => ['output_format' => 'mp3'],
        ],

        'fal-ai/stable-audio-25/audio-to-audio' => [
            'kind' => 'audio_edit',
            'operation' => 'rework',
            'formula' => 'per_generation',
            'expected_unit' => 'audios',
            'expected_price' => '0.20',
        ],

        // `original_tags` описывает звучание исходной записи и обязательно
        // без значения по умолчанию: запрос без него провайдер отклоняет
        // на входе. Приложение исходного звучания не знает и не спрашивает —
        // форма просит только описание желаемого, — поэтому уходит общее
        // слово: переделка считается сдвигом от него к описанию пользователя.
        'fal-ai/ace-step/audio-to-audio' => [
            'kind' => 'audio_edit',
            'operation' => 'rework',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.0002',
            'fixed' => ['original_tags' => 'music'],
        ],

        // Изменение аудио: продление записи и достройка внутри неё.
        //
        // Обеим моделям ACE-Step провайдер выставляет счёт не за длину
        // исходной записи, а за ту работу, которую заказали парой чисел, —
        // так же, как паре Mirelo SFX1.6 ниже. Сверка счёта провайдера
        // по живым генерациям: запись 4 с с достройкой 1 + 2 — три единицы,
        // запись 5 с с той же достройкой — тоже три; запись 4 с с участком
        // 1–3 — две единицы, запись 5 с с участком 1–2 — одна. Ни одно
        // из четырёх чисел не совпало с длиной записи, и все четыре совпали
        // с заказанной работой. Поэтому число единиц даёт сама пара —
        // `duration_source = range`.
        //
        // Смысл пары у моделей разный, и объявляет его не перечень,
        // а схема входа: `audio-outpaint` принимает `extend_before_duration`
        // и `extend_after_duration` — достроенные секунды складываются, —
        // а `audio-inpaint` принимает `start_time` и `end_time`, и работа
        // тут длина заменяемого участка.
        'fal-ai/ace-step/audio-outpaint' => [
            'kind' => 'audio_edit',
            'operation' => 'extend',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.0002',
            'duration_source' => 'range',
        ],

        'fal-ai/ace-step/audio-inpaint' => [
            'kind' => 'audio_edit',
            'operation' => 'extend',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.0002',
            'duration_source' => 'range',
        ],

        'fal-ai/stable-audio-3/medium/audio-outpainting' => [
            'kind' => 'audio_edit',
            'operation' => 'extend',
            'formula' => 'per_generation',
            'expected_unit' => 'audios',
            'expected_price' => '0.0446',
            'fixed' => ['output_format' => 'mp3'],
        ],

        // Обе модели читают исходную запись сами и `data:`-ссылку не берут:
        // провайдер отвечает «No connection adapters were found». Файл уходит
        // им загрузкой в хранилище провайдера.
        //
        // Счёт провайдер выставляет не за длину исходной записи, а за ту
        // работу, которую заказали парой чисел: достроенные секунды
        // у продления и заменённый участок у достройки внутри записи.
        // Поэтому число единиц даёт сама пара — `duration_source = range`.
        'mirelo-ai/sfx1.6/extend-audio' => [
            'kind' => 'audio_edit',
            'name' => 'Mirelo SFX1.6 (достройка к записи)',
            'operation' => 'extend',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.01',
            'uploads_source_file' => true,
            'duration_source' => 'range',
            'fixed' => ['num_samples' => '1', 'upload_audio_format' => 'mp3'],
        ],

        'mirelo-ai/sfx1.6/inpaint-audio' => [
            'kind' => 'audio_edit',
            'name' => 'Mirelo SFX1.6 (участок внутри записи)',
            'operation' => 'extend',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.01',
            'uploads_source_file' => true,
            'duration_source' => 'range',
            'fixed' => ['num_samples' => '1', 'upload_audio_format' => 'mp3'],
        ],

        // Изменение аудио: очистка записи от всего, кроме голоса.
        // `audio-isolation` принимает и запись, и ролик, но шлём мы ей запись.
        'fal-ai/elevenlabs/audio-isolation' => [
            'kind' => 'audio_edit',
            'operation' => 'clean',
            'formula' => 'per_minute',
            'expected_unit' => 'minutes',
            'expected_price' => '0.10',
            'whole_units' => true,
        ],

        'fal-ai/deepfilternet3' => [
            'kind' => 'audio_edit',
            'operation' => 'clean',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.001',
            'fixed' => ['audio_format' => 'mp3'],
        ],

        // Изменение аудио: разделение записи на дорожки. Перечень дорожек
        // задаёт приложение: провайдер отдаёт свой набор по умолчанию,
        // а состав результата — наше решение и меняется выпуском версии.
        // Счёт за запрос один и считается по длительности записи, поэтому
        // число дорожек на цену не влияет.
        'fal-ai/demucs' => [
            'kind' => 'audio_edit',
            'operation' => 'split',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.0007',
            'fixed' => [
                'output_format' => 'mp3',
                'stems' => ['vocals', 'drums', 'bass', 'guitar', 'piano', 'other'],
            ],
        ],

        // Звук к своему ролику. Обе модели Mirelo озвучивают за запуск
        // не больше десяти секунд ролика. Поле ролика объявлено у них адресом
        // не длиннее 2083 знаков, и `data:`-ссылка в него не помещается
        // ни при каком ролике: файл уходит им загрузкой в хранилище
        // провайдера.
        //
        // Меньше двух вариантов за запрос эти модели не делают: схема входа
        // объявляет `num_samples` с `minimum: 2`, и запрос с единицей
        // провайдер отклоняет всегда. Пользователю уходит первый вариант —
        // результатом вида объявлен один файл, — а счёт провайдер выставляет
        // за оба, поэтому число единиц удваивает `billed_samples`: удержанная
        // и списанная суммы обязаны считать то же, что считает провайдер.
        //
        // Считает он при этом не длину ролика, а длину выданного звука,
        // и округляет вверх весь счёт разом: ролик 9,000 с дал звук 9,009 с
        // и счёт в 19 единиц, а не в 18. Выданное сверх заказа — доли
        // секунды, и целой единицы приписки хватает на любой ролик; ставится
        // она после вариантов, потому что округляется сумма по обоим.
        // Ролики 3 и 5 секунд, где выданное в целую секунду уложилось,
        // обошлись ровно в 6 и 10 единиц — там приписка объявляет на единицу
        // больше факта, и лишнее возвращает суточная сверка. Продавать
        // дешевле себестоимости нельзя, а переплату сверка возвращает.
        'mirelo-ai/sfx-v1.5/video-to-audio' => [
            'kind' => 'video_sound',
            'source_seconds_max' => 10,
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.01',
            'uploads_source_file' => true,
            'billed_samples' => 2,
            'billed_extra_units' => 1,
            'fixed' => ['num_samples' => '2'],
        ],

        // Устройство то же, что у старшей модели, вплоть до схемы входа
        // и числа оплачиваемых вариантов, поэтому приписка стоит и здесь.
        // Живым запросом она у этой модели не проверена: оба её наблюдения —
        // ролики 1 и 5 секунд — попали туда, где выданный звук в целую
        // секунду укладывался (2 и 10 единиц). Проверяется роликом в 9 секунд.
        'mirelo-ai/sfx-v1/video-to-audio' => [
            'kind' => 'video_sound',
            'source_seconds_max' => 10,
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.007',
            'uploads_source_file' => true,
            'billed_samples' => 2,
            'billed_extra_units' => 1,
            'fixed' => ['num_samples' => '2'],
        ],

        // Наименьший счёт тот же, что у соседней модели эффектов этого
        // поставщика: ролик в секунду обошёлся в три единицы, а ролик
        // в пять секунд — ровно в пять. Выданная запись в обоих случаях
        // была длиной с ролик, значит округляется не длительность,
        // а сам счёт.
        'sonilo/v1.1/video-to-sound-effects' => [
            'kind' => 'video_sound',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.009',
            'billed_min_units' => 3,
            'fixed' => ['audio_format' => 'mp3'],
        ],

        // Меньше десяти единиц провайдер за запрос не выставляет: счёт
        // по трём живым генерациям — ролики в 5, 8 и 12 секунд — вышел
        // 10, 10 и 12 единиц. Плата за два варианта дала бы 10, 16 и 24,
        // простой счёт за секунду — 5, 8 и 12; через все три точки проходит
        // один наименьший счёт. Ответ провайдера говорит то же самое
        // с другой стороны: вариант в нём один, и запись длиной с ролик.
        //
        // Формата результата эта модель не принимает вовсе — поля
        // `audio_format` в её схеме нет, в отличие от двух соседних Sonilo, —
        // поэтому она отдаёт `aac`, а mp3 делает перекодирование
        // на стороне приложения.
        'sonilo/v1.1/video-to-music' => [
            'kind' => 'video_sound',
            'name' => 'V1.1 Video to Music',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.009',
            'billed_min_units' => 10,
            'fixed' => ['num_samples' => '1'],
        ],

        // Подсказка этой модели обязательна: её поле объявлено со своим
        // значением по умолчанию, и запрос без текста вернул бы звук
        // из примера провайдера, а не по ролику пользователя.
        'fal-ai/kling-video/video-to-audio' => [
            'kind' => 'video_sound',
            'prompt_required' => true,
            'formula' => 'per_generation',
            'expected_unit' => 'videos',
            'expected_price' => '0.035',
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
