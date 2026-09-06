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
     * У каждого ответа сохраняется модель, которой он получен, и списанная
     * за него сумма: смена модели чата прошлые списания не пересчитывает.
     */
    public function up(): void
    {
        Schema::create('chat_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chat_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->text('content');
            $table->foreignId('chat_model_id')->nullable()->constrained('chat_models')->nullOnDelete();
            $table->string('status');
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();
            $table->unsignedBigInteger('provider_cost')->nullable();
            $table->unsignedBigInteger('charged_amount')->nullable();
            $table->string('provider_generation_id')->nullable();
            $table->timestamps();

            $table->index(['chat_id', 'id']);
        });

        DB::statement(
            'ALTER TABLE chat_messages ADD CONSTRAINT chat_messages_prompt_tokens_non_negative CHECK (prompt_tokens IS NULL OR prompt_tokens >= 0)'
        );

        DB::statement(
            'ALTER TABLE chat_messages ADD CONSTRAINT chat_messages_completion_tokens_non_negative CHECK (completion_tokens IS NULL OR completion_tokens >= 0)'
        );

        DB::statement(
            'ALTER TABLE chat_messages ADD CONSTRAINT chat_messages_provider_cost_non_negative CHECK (provider_cost IS NULL OR provider_cost >= 0)'
        );

        DB::statement(
            'ALTER TABLE chat_messages ADD CONSTRAINT chat_messages_charged_amount_non_negative CHECK (charged_amount IS NULL OR charged_amount >= 0)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
    }
};
