<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sensor_readings', function (Blueprint $table) {
            // Alasan perubahan status pompa yang dilaporkan ESP32.
            // Null pada readings biasa yang tidak mengalami perubahan status.
            $table->string('pump_reason', 32)->nullable()->after('irrigation_mode');
        });
    }

    public function down(): void
    {
        Schema::table('sensor_readings', function (Blueprint $table) {
            $table->dropColumn('pump_reason');
        });
    }
};
