<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MySQL dengan explicit_defaults_for_timestamp=0 otomatis memberi kolom TIMESTAMP
 * pertama sifat DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP. Pada
 * irrigation_logs, kolom itu adalah started_at, sehingga setiap kali sesi
 * ditutup (UPDATE) waktu mulai ikut tertimpa waktu lokal server.
 *
 * Migration ini menghapus perilaku ON UPDATE tanpa mengubah nilai yang sudah
 * tersimpan, agar started_at tetap merekam waktu mulai yang sebenarnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `irrigation_logs` MODIFY `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `irrigation_logs` MODIFY `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
    }
};
