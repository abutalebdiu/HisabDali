<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M53.05 The word of the head to the whole family for a month (batch 33): one for a month, encrypted (data_enc). Written by App\Modules\FamilySummary\Support\MonthWords only. Added by hand (batch 33). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_month_words', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->text('data_enc')->nullable();
            $table->foreignUuid('written_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'month']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE family_month_words ADD CONSTRAINT family_month_words_first_day_check CHECK (EXTRACT(DAY FROM month) = 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('family_month_words');
    }
};
