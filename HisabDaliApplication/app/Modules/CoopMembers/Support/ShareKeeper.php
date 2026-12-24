<?php

namespace App\Modules\CoopMembers\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopMembers\Models\CoopShareMove;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Collection;

/**
 * M49.01 A voucher of fees and shares taken back, from whatever page: the
 * register follows its vouchers, so nothing has to be changed. Refused when
 * somebody would then hold fewer shares than none, or shares and what was
 * paid for them would no longer fit: the later step is taken back first.
 * Added by hand (batch 30).
 */
final class ShareKeeper implements VoucherKeeper
{
    public const TYPES = ['coop_join', 'coop_share_back'];

    public static function beforeReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, self::TYPES, true)) {
            return;
        }

        Members::lock(Business::query()->findOrFail($voucher->business_id));

        foreach (self::rows($voucher) as $row) {
            $now = Shares::figures($row->party);
            $count = $now['count'] - $row->count;
            $value = $now['value'] - $row->value_paisa;
            $paid = $now['paisa'] - self::moved($voucher, $row);

            if ($count < 0 || $paid < 0 || $paid > $value || ($count === 0 && $value !== 0)) {
                throw new VoucherException('coop_later_first', __('coop_members.errors.later_first', ['name' => $row->party->name]), ['field' => 'reason']);
            }
        }
    }

    public static function afterReverse(Voucher $voucher): void {}

    /** Lines of the register beside a voucher. @return \Illuminate\Support\Collection<int, CoopShareMove> */
    public static function rows(Voucher $voucher): Collection
    {
        return CoopShareMove::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with('party')->orderBy('count')->get();
    }

    /** Whom a voucher is about, those of its lines too. @return \Illuminate\Support\Collection<int, Party> */
    public static function people(Voucher $voucher): Collection
    {
        return Party::query()->withoutGlobalScope('business')->whereIn('id', self::rows($voucher)->pluck('party_id')->push($voucher->party_id)->filter()->unique())->orderBy('name')->get();
    }

    /** What the voucher put on the share account of the member of this row, in paisa. */
    private static function moved(Voucher $voucher, CoopShareMove $row): int
    {
        $sum = (int) VoucherLine::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('line_kind', VoucherLine::ACCOUNT)
            ->whereIn('account_id', fn ($q) => $q->select('id')->from('accounts')->where('business_id', $voucher->business_id)->where('code', CoopBooks::SHARES))->sum('amount_paisa');

        return in_array($row->kind, [CoopShareMove::HAND_OUT, CoopShareMove::BACK], true) ? -$sum : $sum;
    }
}
