<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nilai sensor yang tidak logik tidak lagi disimpan: lajur itu jadi NULL (cth. kekeruhan 3000 NTU
 * apabila probe tercabut), manakala nilai lain yang sah dalam bacaan yang sama tetap disimpan.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE sensor_data
            MODIFY temperature DOUBLE NULL,
            MODIFY ph_level DOUBLE NULL,
            MODIFY turbidity DOUBLE NULL');
    }

    public function down(): void
    {
        DB::statement('UPDATE sensor_data SET temperature = COALESCE(temperature, 0), ph_level = COALESCE(ph_level, 0), turbidity = COALESCE(turbidity, 0)');
        DB::statement('ALTER TABLE sensor_data
            MODIFY temperature DOUBLE NOT NULL,
            MODIFY ph_level DOUBLE NOT NULL,
            MODIFY turbidity DOUBLE NOT NULL');
    }
};
