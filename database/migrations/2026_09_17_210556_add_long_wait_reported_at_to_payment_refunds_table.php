<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Отметка о сообщённом зависании возврата. Предельного срока у возврата
     * нет намеренно, поэтому перешагнувший порог возврат остаётся в ожидании
     * навсегда, а фоновая досверка видит его каждую минуту. Без отметки она
     * каждую минуту и писала бы в журнал одно и то же предупреждение; с ней
     * оно пишется один раз — при первом переходе через порог.
     */
    public function up(): void
    {
        Schema::table('payment_refunds', function (Blueprint $table): void {
            $table->timestamp('long_wait_reported_at')->nullable()->after('succeeded_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payment_refunds', function (Blueprint $table): void {
            $table->dropColumn('long_wait_reported_at');
        });
    }
};
