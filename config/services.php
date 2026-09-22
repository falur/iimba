<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env(key: 'AWS_DEFAULT_REGION', default: 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Быстрый вход через соцсети
    |--------------------------------------------------------------------------
    |
    | Учётные данные приложений VK ID и Яндекс OAuth: их читает Socialite,
    | поэтому ключ раздела обязан совпадать с именем драйвера и со значением
    | перечисления `App\Enums\SocialProvider`. Пустой `client_id` означает,
    | что провайдер не настроен: вход через него невозможен, и кнопки на
    | странице входа нет.
    |
    | Одноклассники и Mail — те же учётные данные VK ID: одно приложение VK ID
    | пускает человека по любому из трёх аккаунтов, и способ выбирается
    | параметром страницы согласия. Раздел у каждого свой, потому что адрес
    | возврата у них разный, а Socialite ищет настройку по имени драйвера.
    |
    | Адрес возврата задан путём — он превращается в полный по `APP_URL`,
    | поэтому окружения не расходятся. Таймаут обращения общий на всех
    | провайдеров: возврата ждёт человек на странице.
    |
    */

    'vkid' => [
        'client_id' => (string) env(key: 'VKID_CLIENT_ID', default: ''),
        'client_secret' => (string) env(key: 'VKID_CLIENT_SECRET', default: ''),
        'redirect' => (string) env(key: 'VKID_REDIRECT_URI', default: '/auth/vkid/callback'),
        'guzzle' => ['timeout' => (int) env(key: 'SOCIAL_LOGIN_TIMEOUT', default: 15)],
    ],

    'ok_ru' => [
        'client_id' => (string) env(key: 'VKID_CLIENT_ID', default: ''),
        'client_secret' => (string) env(key: 'VKID_CLIENT_SECRET', default: ''),
        'redirect' => (string) env(key: 'OK_RU_REDIRECT_URI', default: '/auth/ok_ru/callback'),
        'guzzle' => ['timeout' => (int) env(key: 'SOCIAL_LOGIN_TIMEOUT', default: 15)],
    ],

    'mail_ru' => [
        'client_id' => (string) env(key: 'VKID_CLIENT_ID', default: ''),
        'client_secret' => (string) env(key: 'VKID_CLIENT_SECRET', default: ''),
        'redirect' => (string) env(key: 'MAIL_RU_REDIRECT_URI', default: '/auth/mail_ru/callback'),
        'guzzle' => ['timeout' => (int) env(key: 'SOCIAL_LOGIN_TIMEOUT', default: 15)],
    ],

    'yandex' => [
        'client_id' => (string) env(key: 'YANDEX_CLIENT_ID', default: ''),
        'client_secret' => (string) env(key: 'YANDEX_CLIENT_SECRET', default: ''),
        'redirect' => (string) env(key: 'YANDEX_REDIRECT_URI', default: '/auth/yandex/callback'),
        'guzzle' => ['timeout' => (int) env(key: 'SOCIAL_LOGIN_TIMEOUT', default: 15)],
    ],

];
