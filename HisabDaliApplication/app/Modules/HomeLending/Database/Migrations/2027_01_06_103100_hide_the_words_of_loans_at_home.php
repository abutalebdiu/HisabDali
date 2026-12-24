<?php

use App\Modules\Home\Support\Home;
use App\Modules\Home\Support\HomeWords;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M52.04 Name, terms and notes of money lent and borrowed at home are kept
 * encrypted (Home\Support\HomeWords), so the columns become text; the forms
 * still limit what is typed. What homes have written so far is encrypted
 * here, and its copies in the operation and the schedule, with the sum in the
 * schedule, are taken out. Added by hand (batch 32).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $t) {
            $t->text('name')->change();
            $t->text('interest_terms')->nullable()->change();
            $t->text('notes')->nullable()->change();
        });

        HomeWords::convert(true, ['loans']);

        foreach (DB::table('loans')->whereIn('business_id', DB::table('businesses')->whereIn('type', Home::types())->select('id'))->get(['id', 'operation_id', 'schedule_id', 'loan_kind', 'code']) as $loan) {
            $kind = (string) __('loans.kind_short.'.$loan->loan_kind, [], 'bn');
            $operation = DB::table('operations')->where('id', $loan->operation_id)->first(['attributes']);
            $fields = (array) json_decode((string) $operation?->attributes, true);
            unset($fields['interest_terms']);
            DB::table('operations')->where('id', $loan->operation_id)->update(['title' => $kind, 'attributes' => json_encode((object) $fields)]);
            DB::table('schedules')->where('operation_id', $loan->operation_id)->update(['title' => __('loans.plan.schedule_title', ['code' => $loan->code, 'name' => $kind], 'bn'), 'amount_paisa' => null]);
        }
    }

    public function down(): void
    {
        HomeWords::convert(false, ['loans']);

        Schema::table('loans', function (Blueprint $t) {
            $t->string('name', 120)->change();
            $t->string('interest_terms', 200)->nullable()->change();
            $t->string('notes', 500)->nullable()->change();
        });
    }
};
