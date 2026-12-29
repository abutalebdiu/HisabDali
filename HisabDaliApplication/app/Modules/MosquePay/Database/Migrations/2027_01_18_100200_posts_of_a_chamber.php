<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** M76.03 The table of who is paid takes the posts of a chamber too (MosquePay\Support\PayHouses). Added by hand (batch 44). */
return new class extends Migration
{
    public function up(): void
    {
        $this->allow("'khatib', 'imam', 'muazzin', 'khadem', 'head', 'teacher', 'accountant', 'assistant', 'ayah', 'guard', 'cook', 'chamber_assistant', 'receptionist', 'cleaner', 'other'");
    }

    public function down(): void
    {
        // Posts of a chamber are kept as "other" with their name in words, so the rows stay.
        foreach (['chamber_assistant' => 'চেম্বার সহকারী', 'receptionist' => 'রিসেপশনিস্ট', 'cleaner' => 'পরিচ্ছন্নতাকর্মী'] as $post => $words) {
            DB::table('mosque_staff')->where('post', $post)->update(['post' => 'other', 'post_words' => DB::raw('coalesce(post_words, '.DB::getPdo()->quote($words).')')]);
        }

        $this->allow("'khatib', 'imam', 'muazzin', 'khadem', 'head', 'teacher', 'accountant', 'assistant', 'ayah', 'guard', 'cook', 'other'");
    }

    private function allow(string $posts): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE mosque_staff DROP CONSTRAINT IF EXISTS mosque_staff_post_check');
            DB::statement("ALTER TABLE mosque_staff ADD CONSTRAINT mosque_staff_post_check CHECK (post IN ({$posts}) AND (until_on IS NULL OR until_on >= from_on) AND (pay_day IS NULL OR pay_day BETWEEN 1 AND 31))");
        }
    }
};
