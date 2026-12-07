<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sensor_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->decimal('temperature', 5, 2);
            $table->decimal('air_humidity', 5, 2);
            $table->decimal('soil_moisture', 5, 2);
            $table->unsignedInteger('soil_adc_raw')->nullable();
            $table->boolean('pump_status')->default(false);
            $table->enum('irrigation_mode', ['manual', 'automatic'])->default('automatic');
            $table->timestamp('recorded_at');
            $table->timestamp('created_at')->nullable();

            $table->index('recorded_at');
            $table->index(['device_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sensor_readings');
    }
};
