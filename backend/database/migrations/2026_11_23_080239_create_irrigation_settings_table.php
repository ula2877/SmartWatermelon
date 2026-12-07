<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('irrigation_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('mode', ['manual', 'automatic'])->default('automatic');
            $table->unsignedTinyInteger('threshold_on')->default(30);
            $table->unsignedTinyInteger('threshold_off')->default(60);
            $table->unsignedInteger('max_pump_duration')->default(120);
            $table->unsignedInteger('min_irrigation_interval')->default(300);
            $table->unsignedInteger('sensor_read_interval')->default(10);
            $table->unsignedInteger('data_send_interval')->default(10);
            $table->unsignedInteger('offline_timeout')->default(60);
            $table->unsignedInteger('dry_adc')->default(3500);
            $table->unsignedInteger('wet_adc')->default(1500);
            $table->unsignedInteger('config_version')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('irrigation_settings');
    }
};
