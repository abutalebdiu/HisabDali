<?php

namespace App\Modules\ServiceMembers\Support;

use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceMembers\Models\ServiceMembership;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** M81.16 What one membership saved, bill by bill, always read from the bills: the discount on them, and the fee of HisabDali that fell away. Added by hand (batch 48). */
final class MemberSavings
{
    /** The fee falls away only on a bill with something to pay. */
    private const FEE = "CASE WHEN service_bills.total_paisa > 0 THEN coalesce((b.terms->>'member_fee_paisa')::bigint, 0) ELSE 0 END";

    /** @return array{less: int, fee: int, sum: int, bills: int} */
    public static function sum(ServiceMembership $row): array
    {
        $r = self::bills($row)->toBase()->selectRaw('coalesce(sum(service_bills.less_paisa), 0) as less, coalesce(sum('.self::FEE.'), 0) as fee, count(*) as bills')->first();

        return ['less' => (int) $r->less, 'fee' => (int) $r->fee, 'sum' => (int) $r->less + (int) $r->fee, 'bills' => (int) $r->bills];
    }

    /** Each bill with less_paisa and member_fee, the newest first. */
    public static function rows(ServiceMembership $row, int $perPage = 20): LengthAwarePaginator
    {
        return self::bills($row)->with('booking')->select('service_bills.*')->selectRaw(self::FEE.' as member_fee')->orderByDesc('service_bills.issued_at')->orderBy('service_bills.id')->paginate($perPage, pageName: 'saved')->withQueryString();
    }

    private static function bills(ServiceMembership $row): Builder
    {
        return ServiceBill::query()->join('service_bookings as b', 'b.id', '=', 'service_bills.service_booking_id')->where('service_bills.kind', ServiceBill::WORK)->whereRaw("b.terms->>'member_id' = ?", [(string) $row->getKey()])
            // The index of the person first; the bill of an office is of whoever asked for the work.
            ->when($row->service_office_id === null, fn (Builder $q) => $q->where('service_bills.user_id', $row->user_id));
    }
}
