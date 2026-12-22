<?php

namespace App\Modules\AiDrafts\Support;

use App\Models\Business;
use App\Models\Voucher;

/**
 * M36.03 Is this paper in the books already? Entries of the same kind, day
 * and total (and the same party when both have one), so a memo typed in the
 * morning is noticed when its photo comes in the evening. Only a warning:
 * two equal bills on one day are possible. Added by hand (batch 11).
 */
final class SimilarBills
{
    /** @return list<array{id: string, number: string, party: ?string}> */
    public static function find(Business $b, string $kind, array $eval): array
    {
        $date = (string) ($eval['values']['voucher_date'] ?? '');

        if (($eval['total'] ?? 0) <= 0 || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return [];
        }

        $party = $eval['values']['party_id'] ?? null;

        return Voucher::query()->withoutGlobalScope('business')->with('party')
            ->where('business_id', $b->getKey())->where('voucher_type', $kind)->where('status', Voucher::POSTED)
            ->whereDate('voucher_date', $date)->where('total_paisa', (int) $eval['total'])
            ->when($party, fn ($q) => $q->where(fn ($w) => $w->whereNull('party_id')->orWhere('party_id', $party)))
            ->latest('created_at')->limit((int) AiDraftSettings::get('photo.similar_max'))->get()
            ->map(fn (Voucher $v) => ['id' => (string) $v->getKey(), 'number' => (string) $v->number, 'party' => $v->party?->name])->all();
    }
}
