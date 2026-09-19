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
     * Платёж пополнения хранится отдельно от журнала операций: журнал знает
     * только о состоявшемся зачислении, а путь платежа до него — ожидание,
     * отказ провайдера, истёкший срок — виден лишь здесь.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('status');
            $table->string('idempotency_key')->unique();
            $table->string('provider_payment_id')->nullable()->unique();
            $table->string('confirmation_url')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        DB::statement(
            'ALTER TABLE payments ADD CONSTRAINT payments_amount_non_negative CHECK (amount >= 0)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
