<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Возврат хранится отдельно от журнала операций и привязан к платежу:
     * провайдер возвращает деньги только на то платёжное средство, которым
     * была внесена оплата. Журнал знает лишь о состоявшемся списании, а путь
     * возврата — ожидание, отказ провайдера, происхождение — виден только
     * здесь. Вместе с таблицей платёж получает фактическую комиссию
     * провайдера: она приходит в ответе об оплате и нужна расчёту выплаты.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->unsignedBigInteger('provider_fee')->nullable()->after('amount');
        });

        DB::statement(
            'ALTER TABLE payments ADD CONSTRAINT payments_provider_fee_non_negative CHECK (provider_fee >= 0)'
        );

        Schema::create('payment_refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('payout_amount');
            $table->unsignedBigInteger('fee_amount');
            $table->string('status');
            $table->string('origin');
            $table->string('idempotency_key')->unique();
            $table->string('provider_refund_id')->nullable()->unique();
            $table->string('cancellation_reason')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('succeeded_at')->nullable();
            $table->timestamps();

            $table->index('payment_id');
            $table->index(['status', 'created_at']);
        });

        DB::statement(
            'ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_amounts_non_negative
            CHECK (amount >= 0 AND payout_amount >= 0 AND fee_amount >= 0)'
        );

        DB::statement(
            'ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_amount_matches_parts
            CHECK (amount = payout_amount + fee_amount)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_refunds');

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn('provider_fee');
        });
    }
};
