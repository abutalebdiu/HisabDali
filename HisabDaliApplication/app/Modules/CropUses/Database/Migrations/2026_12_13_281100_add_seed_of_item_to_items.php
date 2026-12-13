<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M08.05 (FR-M08.05-08): items.seed_of_item_id, the crop item a seed item
 * is kept from. "ব্রি ধান ৪৯ (বীজ)" points to "ব্রি ধান ৪৯", so the next
 * "বীজ রাখা" of that crop finds the same seed item. Added by hand (batch 8).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('items', 'seed_of_item_id')) {
            return;
        }

        Schema::table('items', function (Blueprint $table) {
            $table->foreignUuid('seed_of_item_id')->nullable()->after('category_id')->constrained('items')->nullOnDelete();
            $table->index(['business_id', 'seed_of_item_id']);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('items', 'seed_of_item_id')) {
            return;
        }

        Schema::table('items', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'seed_of_item_id']);
            $table->dropConstrainedForeignId('seed_of_item_id');
        });
    }
};
