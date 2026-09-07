<?php

declare(strict_types=1);

use App\Enums\ModelProvider;
use App\Models\ImageModel;
use Illuminate\Database\Migrations\Migration;

/**
 * Обнуление прежних правил расчёта цены моделей изображений. Правило сменило
 * форму: раньше оно хранило единицу тарификации и цену в долларах, теперь —
 * формулу количества единиц, а цену за единицу приносит синхронизация
 * от провайдера. Прежнее содержимое новой форме не соответствует, а перенос
 * дал бы цену ноль до первой синхронизации.
 *
 * До неё модель новых запросов не принимает — то же поведение, что у модели
 * без правила расчёта. Окно закрывается командой синхронизации каталога сразу
 * после развёртывания.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        ImageModel::query()
            ->where('provider', ModelProvider::Fal)
            ->update(['price_rule' => null]);
    }
};
