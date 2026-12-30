<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M17.04: wrong or damaged goods can be sent back for 7 days, not 3 (the
 * owner, 30 December 2026). The new starting value stands in
 * config/hisabdali.php; where an admin has saved the shop rules before, the
 * old starting value was saved with them and is changed here. Any other
 * number was somebody's choice and stays. Added by hand.
 */
return new class extends Migration
{
    private const OLD = 3;

    private const NEW = 7;

    public function up(): void
    {
        $value = DB::table('settings')->where('key', 'shop.rules')->value('value');
        $rules = is_string($value) ? json_decode($value, true) : null;

        if (is_array($rules) && (int) ($rules['wrong_days'] ?? 0) === self::OLD) {
            $rules['wrong_days'] = self::NEW;
            DB::table('settings')->where('key', 'shop.rules')->update(['value' => json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Nothing: whether a 7 was put here or chosen by an admin cannot be seen any more.
    }
};
