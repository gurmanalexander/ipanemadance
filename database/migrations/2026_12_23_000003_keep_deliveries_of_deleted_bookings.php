<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Клиент удалил аккаунт — его записи удаляются, но событие об отмене ещё нужно доставить.
 * Поэтому журнал больше не удаляется вместе с записью. Номер записи остаётся: по нему события идут по порядку.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_deliveries', fn (Blueprint $table) => $table->dropForeign(['booking_id']));
    }

    public function down(): void
    {
        DB::statement('DELETE FROM webhook_deliveries WHERE booking_id NOT IN (SELECT id FROM bookings)');
        Schema::table('webhook_deliveries', fn (Blueprint $table) => $table->foreign('booking_id')->references('id')->on('bookings')->cascadeOnDelete());
    }
};
