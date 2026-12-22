<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M03.10 Saved addresses of a person. In the shape of "php artisan hisab:crud
 * addresses", written by hand (batch 13): the person it belongs to and one
 * default per person. The place is kept as the rest of the website keeps it:
 * the district's key and the upazila's Bangla name. An order keeps its own
 * copy, so changing or deleting a row here never changes an order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_addresses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('label', 30);
            $table->string('district', 30);
            $table->string('upazila', 100);
            $table->string('address_line', 300);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX user_addresses_one_default ON user_addresses (user_id) WHERE is_default');
            DB::statement('ALTER TABLE user_addresses ADD CONSTRAINT user_addresses_line_check CHECK (char_length(address_line) >= 5)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_addresses');
    }
};
