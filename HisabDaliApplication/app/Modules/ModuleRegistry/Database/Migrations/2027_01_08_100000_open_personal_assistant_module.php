<?php

use App\Models\Business;
use App\Modules\Home\Support\HomeWords;
use App\Modules\Ledger\Support\BusinessBooks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M56 The personal assistant (batch 34) reaches every district in a database
 * that had it as "coming", like a new install, unless an admin set its
 * rollout. Books that exist get the headings of a home that they miss, and
 * what was written in words beside entries is encrypted, like that of a
 * person (Home\Support\Home::isPrivate). Added by hand (batch 34).
 */
return new class extends Migration
{
    private const TYPES = ['assistant'];

    public function up(): void
    {
        if (Schema::hasTable('modules')) {
            DB::table('modules')->where('key', 'M56')->where('rollout', 'off')->whereNull('rollout_changed_at')
                ->update(['rollout' => 'all', 'status' => 'built', 'updated_at' => now()]);
        }

        Business::query()->whereIn('type', self::TYPES)->eachById(fn (Business $b) => BusinessBooks::setUp($b, 'home'));
        HomeWords::convert(true, null, self::TYPES);

        foreach (DB::table('loans')->whereIn('business_id', DB::table('businesses')->whereIn('type', self::TYPES)->select('id'))->get(['operation_id', 'loan_kind', 'code']) as $loan) {
            $kind = (string) __('loans.kind_short.'.$loan->loan_kind, [], 'bn');
            $fields = (array) json_decode((string) DB::table('operations')->where('id', $loan->operation_id)->value('attributes'), true);
            unset($fields['interest_terms']);
            DB::table('operations')->where('id', $loan->operation_id)->update(['title' => $kind, 'attributes' => json_encode((object) $fields)]);
            DB::table('schedules')->where('operation_id', $loan->operation_id)->update(['title' => __('loans.plan.schedule_title', ['code' => $loan->code, 'name' => $kind], 'bn'), 'amount_paisa' => null]);
        }
    }

    public function down(): void
    {
        // The rollout is the admin's, and headings may have entries: both stay.
        HomeWords::convert(false, null, self::TYPES);
    }
};
