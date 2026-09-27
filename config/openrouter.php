<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Доступ к OpenRouter
    |--------------------------------------------------------------------------
    |
    | Ключ единой учётной записи проекта: все обращения идут от неё, поэтому
    | провайдер не может сопоставить запрос с конкретным пользователем.
    | Базовый адрес и пути заданы настройкой, а не литералами в коде.
    |
    */

    'key' => (string) env(key: 'OPENROUTER_KEY', default: ''),

    'base_url' => (string) env(key: 'OPENROUTER_BASE_URL', default: 'https://openrouter.ai/api/v1'),

    'paths' => [

        'models' => (string) env(key: 'OPENROUTER_MODELS_PATH', default: 'models'),

        'chat_completions' => (string) env(key: 'OPENROUTER_CHAT_COMPLETIONS_PATH', default: 'chat/completions'),

    ],

    /*
    |--------------------------------------------------------------------------
    | Таймауты
    |--------------------------------------------------------------------------
    |
    | Каталог отвечает одним ответом, а потоковое дополнение живёт всё время
    | генерации, поэтому сроки у них разные. Значения в секундах.
    |
    */

    'timeouts' => [

        'catalog' => (int) env(key: 'OPENROUTER_CATALOG_TIMEOUT', default: 30),

        'stream' => (int) env(key: 'OPENROUTER_STREAM_TIMEOUT', default: 180),

    ],

    /*
    |--------------------------------------------------------------------------
    | Перечень чат-моделей
    |--------------------------------------------------------------------------
    |
    | Состав каталога задаётся приложением и меняется только выпуском новой
    | версии: ни администратор, ни синхронизация модели не добавляют.
    | Код, убранный отсюда, остаётся в каталоге, но новых запросов не принимает.
    |
    */

    'chat_models' => [
        'deepseek/deepseek-v4-flash-0731',
        'deepseek/deepseek-v4.1-flash',
        'qwen/qwen3.8-flash',
        'qwen/qwen3.8-max-prime',
        'openai/gpt-5.6-luna',
        'openai/gpt-6-luna',
        'google/gemini-3.8-flash',
        'deepseek/deepseek-v4-pro-0813',
        'anthropic/claude-sonnet-5',
        'anthropic/claude-fable-5.1',
        'openai/gpt-5.6-terra',
        'openai/gpt-6-sol',
        'x-ai/grok-4.6',
        'x-ai/grok-4.7',
        'anthropic/claude-opus-5',
        'anthropic/claude-opus-5.5',
        'openai/gpt-6-astra',
        'moonshotai/kimi-k3',
        'mistralai/mistral-medium-3-5',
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
