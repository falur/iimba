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
     * Удалённый чат остаётся в системе: без него нельзя разобрать спорное
     * списание, поэтому удаление мягкое.
     */
    public function up(): void
    {
        Schema::create('chats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chat_model_id')->constrained('chat_models')->restrictOnDelete();
            $table->string('title');
            $table->boolean('is_title_manual')->default(false);
            $table->unsignedSmallInteger('context_depth')->default(10);
            $table->timestamp('last_message_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['user_id', 'last_message_at']);
        });

        DB::statement(
            'ALTER TABLE chats ADD CONSTRAINT chats_context_depth_within_limits CHECK (context_depth >= 0 AND context_depth <= 20)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chats');
    }
};
