<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M85.03 The average weight of small fry is a part of a gram (2,000 pieces in
 * a kilo are half a gram each), so an amount of a record takes six places
 * after the point. What is there stays as it is. Added by hand (batch 47).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE livestock_records ALTER COLUMN qty TYPE numeric(18, 6)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE livestock_records ALTER COLUMN qty TYPE numeric(15, 3) USING round(qty, 3)');
    }
};
