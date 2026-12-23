<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('business_name', 80)->nullable();
            $table->string('slug', 80)->nullable()->unique()->comment('Появляется после первой настройки расписания');
            $table->string('timezone', 64);
            $table->string('webhook_mode', 10);
            $table->string('webhook_url', 2048)->nullable();
            $table->text('webhook_secret')->comment('Зашифрован ключом приложения');
            $table->timestampsTz();
        });

        Schema::create('schedule_intervals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('calendar_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday')->comment('ISO: 1 — понедельник, 7 — воскресенье');
            $table->unsignedSmallInteger('starts_at')->comment('Минуты от полуночи по времени календаря');
            $table->unsignedSmallInteger('ends_at');
            $table->string('format', 10);
            $table->unsignedSmallInteger('capacity');
            $table->index(['calendar_id', 'weekday']);
        });

        Schema::create('closed_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('calendar_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unique(['calendar_id', 'date']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('calendar_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('users')->cascadeOnDelete();
            $table->string('first_name', 60);
            $table->string('last_name', 60);
            $table->string('phone', 16);
            $table->string('format', 10);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('status', 10);
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancelled_by', 10)->nullable();
            $table->timestampsTz();
            $table->index(['calendar_id', 'status', 'starts_at']);
            $table->index(['client_id', 'starts_at']);
        });

        // Последний рубеж против двойной записи: действует, даже если проверка в коде будет сломана.
        DB::statement("CREATE UNIQUE INDEX bookings_active_unique ON bookings (calendar_id, client_id, starts_at) WHERE status = 'active'");
        DB::statement('ALTER TABLE schedule_intervals ADD CONSTRAINT schedule_intervals_valid CHECK (weekday BETWEEN 1 AND 7 AND ends_at <= 1440 AND ends_at - starts_at >= 60 AND capacity >= 1)');

        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 16)->unique()->comment('Действует только последний код');
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestampTz('expires_at')->index();
            $table->timestampTz('created_at');
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment('Он же идентификатор события для получателя');
            $table->foreignId('calendar_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('booking_id')->constrained()->cascadeOnDelete();
            $table->string('event', 40);
            $table->json('payload');
            $table->string('url', 2048)->nullable();
            $table->string('status', 10);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->string('error')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampsTz();
            $table->index(['calendar_id', 'created_at']);
            $table->index(['status', 'next_attempt_at']);
        });

        Schema::create('webhook_receipts', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->foreignId('calendar_id')->constrained()->cascadeOnDelete();
            $table->json('payload');
            $table->timestampTz('received_at');
        });
    }

    public function down(): void
    {
        foreach (['webhook_receipts', 'webhook_deliveries', 'otp_codes', 'bookings', 'closed_dates', 'schedule_intervals', 'calendars'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
