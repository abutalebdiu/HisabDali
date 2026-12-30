<?php

use App\Modules\BusinessTypes\Models\BusinessType;
use App\Modules\BusinessTypes\Support\TypeSync;
use Illuminate\Database\Migrations\Migration;

/**
 * M31.02 From batch 49 the sign-up page reads the table of business types. In
 * a database of an earlier batch its rows may still say what the code said
 * then, so those that no admin ever changed get what the code says today; all
 * 46 types can be picked as before. An empty table is left to the seeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (BusinessType::query()->exists()) {
            TypeSync::run();
        }
    }

    public function down(): void
    {
        // Nothing to take back: the rows say what the code says, or what an admin wrote.
    }
};
