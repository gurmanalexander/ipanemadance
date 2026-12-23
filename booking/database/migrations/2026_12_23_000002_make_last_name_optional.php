<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'bookings'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->string('last_name', 60)->nullable()->change());
        }
    }

    public function down(): void
    {
        foreach (['users', 'bookings'] as $table) {
            DB::table($table)->whereNull('last_name')->update(['last_name' => '']);
            Schema::table($table, fn (Blueprint $table) => $table->string('last_name', 60)->nullable(false)->change());
        }
    }
};
