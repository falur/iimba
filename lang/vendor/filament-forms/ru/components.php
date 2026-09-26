<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Строки полей формы, которых нет в переводе Filament
|--------------------------------------------------------------------------
|
| Здесь лежат только ключи, отсутствующие в русском переводе пакета: Laravel
| сливает этот файл поверх перевода пакета, а запасная локаль приложения тоже
| русская, поэтому ненайденный ключ показывался бы пользователю сырым.
|
*/

return [

    'color_picker' => [
        'panel_label' => 'Выбор цвета',
    ],

    'date_time_picker' => [

        'hour_input' => [
            'label' => 'Часы',
        ],

        'minute_input' => [
            'label' => 'Минуты',
        ],

        'month_select' => [
            'label' => 'Месяц',
        ],

        'second_input' => [
            'label' => 'Секунды',
        ],

        'year_input' => [
            'label' => 'Год',
        ],

    ],

    'file_upload' => [

        'actions' => [

            'download' => [
                'label' => 'Скачать',
            ],

            'open' => [
                'label' => 'Открыть в новой вкладке',
            ],

        ],

        'editor' => [
            'label' => 'Редактор изображения',
        ],

    ],

    'key_value' => [

        'columns' => [

            'actions' => [
                'label' => 'Действия',
            ],

            'reorder' => [
                'label' => 'Порядок',
            ],

        ],

    ],

    'repeater' => [

        'columns' => [

            'actions' => [
                'label' => 'Действия',
            ],

            'reorder' => [
                'label' => 'Порядок',
            ],

        ],

    ],

    'rich_editor' => [

        'toolbar' => [
            'label' => 'Панель редактора',
        ],

    ],

    'select' => [

        'actions' => [

            'clear' => [
                'label' => 'Очистить выбор',
            ],

            'remove_option' => [
                'label' => 'Убрать :label',
            ],

        ],

        'search_label' => 'Поиск',

    ],

    'tags_input' => [
        'tag_added' => 'Добавлено: :tag',
        'tag_removed' => 'Убрано: :tag',
    ],

];
