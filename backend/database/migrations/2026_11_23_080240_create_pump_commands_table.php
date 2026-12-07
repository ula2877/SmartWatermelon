<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pump_commands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->string('command_uid')->unique();
            $table->enum('command', ['on', 'off']);
            $table->enum('status', ['pending', 'acknowledged', 'executed', 'failed', 'expired'])->default('pending');
            $table->enum('source', ['manual', 'automatic', 'safety'])->default('manual');
            $table->timestamp('requested_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['device_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pump_commands');
    }
};
