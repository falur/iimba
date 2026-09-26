<?php

declare(strict_types=1);

namespace App\Data\Audio;

use App\Enums\MediaParameterForm;
use Spatie\LaravelData\Data;

/**
 * Значение поля, которое приложение шлёт провайдеру всегда: формат результата,
 * число вариантов за запуск, перечень дорожек разделения. Без таких полей
 * запрос выполнится не так, как объявлено пользователю, или дороже: модель
 * отдаст два варианта и счёт за оба либо вернёт звук не в mp3.
 *
 * Форма значения хранится рядом с ним: одно и то же поле у разных моделей
 * объявлено то строкой, то числом, то списком, а посланное не в той форме
 * провайдер отклоняет.
 */
final class AudioFixedFieldData extends Data
{
    /**
     * @param  string  $name  имя поля провайдера, возможно путь через точку
     * @param  string  $value  значение; у списка — элементы через запятую
     */
    public function __construct(
        public string $name,
        public string $value,
        public MediaParameterForm $form,
    ) {}
}
