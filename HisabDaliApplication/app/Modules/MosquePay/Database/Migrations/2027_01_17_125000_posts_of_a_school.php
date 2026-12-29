<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** M73.04 The table of who is paid takes the posts of a school or madrasa too (MosquePay\Support\PayHouses). Added by hand (batch 43). */
return new class extends Migration
{
    public function up(): void
    {
        $this->allow("'khatib', 'imam', 'muazzin', 'khadem', 'head', 'teacher', 'accountant', 'assistant', 'ayah', 'guard', 'cook', 'other'");
    }

    public function down(): void
    {
        // Posts of a school are kept as "other" with their name in words, so the rows stay.
        foreach (['head' => 'প্রধান শিক্ষক বা মুহতামিম', 'teacher' => 'শিক্ষক', 'accountant' => 'হিসাবরক্ষক', 'assistant' => 'অফিস সহকারী', 'ayah' => 'আয়া', 'guard' => 'দারোয়ান', 'cook' => 'বাবুর্চি'] as $post => $words) {
            DB::table('mosque_staff')->where('post', $post)->update(['post' => 'other', 'post_words' => DB::raw('coalesce(post_words, '.DB::getPdo()->quote($words).')')]);
        }

        $this->allow("'khatib', 'imam', 'muazzin', 'khadem', 'other'");
    }

    private function allow(string $posts): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE mosque_staff DROP CONSTRAINT IF EXISTS mosque_staff_post_check');
            DB::statement("ALTER TABLE mosque_staff ADD CONSTRAINT mosque_staff_post_check CHECK (post IN ({$posts}) AND (until_on IS NULL OR until_on >= from_on) AND (pay_day IS NULL OR pay_day BETWEEN 1 AND 31))");
        }
    }
};
