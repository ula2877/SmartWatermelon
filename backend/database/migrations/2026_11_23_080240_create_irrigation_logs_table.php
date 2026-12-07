<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('irrigation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('stopped_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->enum('mode', ['manual', 'automatic']);
            $table->decimal('start_soil_moisture', 5, 2)->nullable();
            $table->decimal('end_soil_moisture', 5, 2)->nullable();
            $table->string('start_reason');
            $table->string('stop_reason')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();

            $table->index(['device_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('irrigation_logs');
    }
};
