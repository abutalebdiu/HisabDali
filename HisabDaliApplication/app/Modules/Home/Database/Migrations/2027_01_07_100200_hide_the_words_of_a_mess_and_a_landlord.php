<?php

use App\Modules\Home\Support\HomeWords;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M54, M55 What a mess or a landlord wrote in words beside entries and loans
 * so far is encrypted, like that of a home (Home\Support\Home::isPrivate).
 * The columns are long enough since batch 32. Copies of the name of a loan in
 * its operation and schedule, with the sum in the schedule, are taken out.
 * Added by hand (batch 33).
 */
return new class extends Migration
{
    private const TYPES = ['mess', 'landlord'];

    public function up(): void
    {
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
        HomeWords::convert(false, null, self::TYPES);
    }
};
