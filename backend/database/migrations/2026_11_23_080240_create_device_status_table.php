<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_status', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('pump_actual_status')->default(false);
            $table->enum('active_mode', ['manual', 'automatic'])->default('automatic');
            $table->string('sensor_status')->default('ok');
            $table->unsignedInteger('applied_config_version')->default(1);
            $table->timestamp('last_status_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_status');
    }
};
