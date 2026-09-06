<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Setting;

/**
 * Типизированный доступ к настройкам приложения. Значения хранятся строками,
 * а наружу отдаются готовыми к использованию: отсутствующая или испорченная
 * запись подменяется значением по умолчанию, чтобы расчёт цены не падал.
 */
final class ApplicationSettings
{
    /** Наценка, применяемая пока администратор не задал свою. */
    public const int DEFAULT_MARKUP_PERCENT = 100;

    /**
     * Наценка по умолчанию в процентах: действует на все модели
     * без собственного переопределения.
     */
    public function defaultMarkupPercent(): int
    {
        $setting = Setting::query()
            ->where(column: 'key', operator: '=', value: Setting::DEFAULT_MARKUP_PERCENT)
            ->first();

        if (! $setting instanceof Setting || ! ctype_digit($setting->value)) {
            return self::DEFAULT_MARKUP_PERCENT;
        }

        return (int) $setting->value;
    }

    /**
     * Сохранить наценку по умолчанию. Значение проверяет точка входа.
     */
    public function storeDefaultMarkupPercent(int $percent): void
    {
        $setting = Setting::query()
            ->where(column: 'key', operator: '=', value: Setting::DEFAULT_MARKUP_PERCENT)
            ->first() ?? new Setting;

        $setting->key = Setting::DEFAULT_MARKUP_PERCENT;
        $setting->value = (string) $percent;
        $setting->save();
    }
}
