<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M03.02, M03.05 (batch 50): former_names keeps the Bangla names a place had
 * before, so a record that stores the old name (businesses, addresses, ads)
 * still finds its place; police is the metropolitan police force of a thana
 * (DMP, CMP ...). Added by hand.
 */
return new class extends Migration
{
    private const TABLES = ['upazilas', 'unions', 'villages'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->jsonb('former_names')->nullable();

                if ($name === 'upazilas') {
                    $table->string('police', 10)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn($name === 'upazilas' ? ['former_names', 'police'] : ['former_names']));
        }
    }
};
