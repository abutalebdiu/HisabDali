<?php

namespace App\Modules\FamilySummary\Support;

use App\Models\Business;
use App\Modules\FamilySummary\Models\FamilyMonthWord;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** M53.05 The only writer of family_month_words: a word of the head to all, one for a month; an empty one takes it away. Everybody who may open the summary reads it. Added by hand (batch 33). */
final class MonthWords
{
    public static function of(Business $business, string $month): ?string
    {
        $said = FamilyMonthWord::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('month', $month.'-01')->first()?->data;

        return filled($said) ? (string) $said : null;
    }

    public static function save(Business $business, string $month, ?string $words, string $userId): void
    {
        DB::transaction(function () use ($business, $month, $words, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $row = FamilyMonthWord::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('month', $month.'-01')->first();

            if (blank($words)) {
                $row?->delete();
            } else {
                $row ??= new FamilyMonthWord;
                $row->forceFill(['business_id' => $business->getKey(), 'month' => $month.'-01', 'data' => $words, 'written_by' => $userId])->save();
            }

            Audit::record('home.family.summary.word', $business, summary: __('family_summary.audit.word', [], 'bn'), meta: ['month' => $month, 'taken_away' => blank($words)], business: $business);
        });
    }

    /** M01.05: the words in the families of this owner, that are closed now. */
    public static function forget(string $userId): void
    {
        DB::table('family_month_words')->whereIn('business_id', Business::query()->where('owner_id', $userId)->where('status', 'closed')->select('id'))->delete();
    }
}
