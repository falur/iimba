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
     * Журнал денежных операций — источник истины. Связь с генерацией
     * полиморфная: изображения и видео подключатся без миграции журнала.
     */
    public function up(): void
    {
        Schema::create('balance_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('direction');
            $table->unsignedBigInteger('amount');
            $table->string('status');
            $table->string('idempotency_key')->unique();
            $table->nullableMorphs('subject');
            $table->unsignedBigInteger('provider_cost')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'type', 'status']);
        });

        DB::statement(
            'ALTER TABLE balance_operations ADD CONSTRAINT balance_operations_amount_non_negative CHECK (amount >= 0)'
        );

        DB::statement(
            'ALTER TABLE balance_operations ADD CONSTRAINT balance_operations_provider_cost_non_negative CHECK (provider_cost IS NULL OR provider_cost >= 0)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('balance_operations');
    }
};
