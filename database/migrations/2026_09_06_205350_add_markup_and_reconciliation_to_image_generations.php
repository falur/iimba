<?php

declare(strict_types=1);

use App\Models\Setting;
use App\Support\ApplicationSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Наценка операции хранится в самой генерации: без неё смена наценки между
     * генерацией и сверкой выглядела бы расхождением с провайдером. Фактическая
     * себестоимость и отметка сверки отличают сверенную генерацию от той,
     * по которой провайдер счёт ещё не выставил.
     */
    public function up(): void
    {
        Schema::table('image_generations', function (Blueprint $table): void {
            $table->unsignedInteger('markup_percent')->nullable()->after('held_amount');
            $table->unsignedBigInteger('provider_actual_cost')->nullable()->after('provider_cost');
            $table->timestamp('reconciled_at')->nullable()->after('finished_at');
        });

        $this->fillMarkupPercent();

        Schema::table('image_generations', function (Blueprint $table): void {
            $table->unsignedInteger('markup_percent')->nullable(false)->change();

            $table->index(['reconciled_at', 'finished_at']);
        });

        DB::statement(
            'ALTER TABLE image_generations ADD CONSTRAINT image_generations_provider_actual_cost_non_negative CHECK (provider_actual_cost IS NULL OR provider_actual_cost >= 0)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE image_generations DROP CONSTRAINT IF EXISTS image_generations_provider_actual_cost_non_negative');

        Schema::table('image_generations', function (Blueprint $table): void {
            $table->dropIndex(['reconciled_at', 'finished_at']);
            $table->dropColumn(['markup_percent', 'provider_actual_cost', 'reconciled_at']);
        });
    }

    /**
     * Наценка уже существующих генераций: своя наценка модели каталога,
     * а без неё — наценка по умолчанию из настроек приложения.
     */
    private function fillMarkupPercent(): void
    {
        DB::statement(
            'UPDATE image_generations SET markup_percent = image_models.markup_percent'
            .' FROM image_models'
            .' WHERE image_models.id = image_generations.image_model_id'
            .' AND image_models.markup_percent IS NOT NULL'
        );

        DB::table('image_generations')
            ->whereNull('markup_percent')
            ->update(['markup_percent' => $this->defaultMarkupPercent()]);
    }

    /**
     * Наценка по умолчанию из настроек приложения. Отсутствующая
     * и испорченная запись подменяется значением по умолчанию приложения.
     */
    private function defaultMarkupPercent(): int
    {
        $value = DB::table('settings')
            ->where(column: 'key', operator: '=', value: Setting::DEFAULT_MARKUP_PERCENT)
            ->value('value');

        return is_string($value) && ctype_digit($value)
            ? (int) $value
            : ApplicationSettings::DEFAULT_MARKUP_PERCENT;
    }
};
