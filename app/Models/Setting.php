<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Настройка приложения, редактируемая администратором. Значение хранится
 * строкой, а типизированный доступ к нему даёт `App\Support\ApplicationSettings`.
 *
 * @property int $id
 * @property string $key
 * @property string $value
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['key', 'value'])]
final class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    /** Наценка по умолчанию в процентах: применяется к моделям без своего переопределения. */
    public const string DEFAULT_MARKUP_PERCENT = 'default_markup_percent';
}
