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
     * Справочник голосов озвучки. Голос принадлежит модели, поэтому
     * уникальна пара «модель и идентификатор голоса»: один и тот же
     * идентификатор у разных моделей — разные голоса.
     *
     * Голос, исчезнувший из перечня, не удаляется: на нём остаются генерации.
     * Он теряет признак присутствия и перестаёт предлагаться в форме.
     */
    public function up(): void
    {
        Schema::create('audio_voices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('audio_model_id')->constrained('audio_models')->cascadeOnDelete();
            $table->string('voice_id');
            $table->string('provider_name');
            $table->string('name')->nullable();
            $table->string('language')->nullable();
            $table->string('source');
            $table->boolean('is_listed')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('preview_state');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['audio_model_id', 'voice_id']);
            $table->index(['audio_model_id', 'is_active', 'sort_order']);
        });

        DB::statement(
            'ALTER TABLE audio_voices ADD CONSTRAINT audio_voices_sort_order_non_negative CHECK (sort_order >= 0)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audio_voices');
    }
};
