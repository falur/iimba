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
     */
    public function up(): void
    {
        Schema::create('chat_models', function (Blueprint $table): void {
            $table->id();
            $table->string('provider');
            $table->string('model_code');
            $table->string('provider_name');
            $table->text('provider_description')->nullable();
            $table->string('provider_status');
            $table->boolean('is_listed')->default(true);
            $table->boolean('is_active')->default(false);
            $table->unsignedSmallInteger('markup_percent')->nullable();
            $table->string('name')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedInteger('context_length')->default(0);
            $table->unsignedBigInteger('input_price_per_million_tokens')->default(0);
            $table->unsignedBigInteger('output_price_per_million_tokens')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'model_code']);
        });

        DB::statement(
            'ALTER TABLE chat_models ADD CONSTRAINT chat_models_markup_percent_non_negative CHECK (markup_percent IS NULL OR markup_percent >= 0)'
        );

        DB::statement(
            'ALTER TABLE chat_models ADD CONSTRAINT chat_models_sort_order_non_negative CHECK (sort_order >= 0)'
        );

        DB::statement(
            'ALTER TABLE chat_models ADD CONSTRAINT chat_models_context_length_non_negative CHECK (context_length >= 0)'
        );

        DB::statement(
            'ALTER TABLE chat_models ADD CONSTRAINT chat_models_input_price_non_negative CHECK (input_price_per_million_tokens >= 0)'
        );

        DB::statement(
            'ALTER TABLE chat_models ADD CONSTRAINT chat_models_output_price_non_negative CHECK (output_price_per_million_tokens >= 0)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chat_models');
    }
};
