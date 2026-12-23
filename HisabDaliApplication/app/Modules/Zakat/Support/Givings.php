<?php

namespace App\Modules\Zakat\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\Zakat\Models\ZakatPayment;
use App\Modules\Zakat\Models\ZakatSheet;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M13.19 Zakat that is given, in parts: the only writer of zakat_payments.
 * Out of the money of the open business it is a voucher zakat_paid (the
 * owner's drawing, never an expense); out of the own pocket it is only
 * written down here. To whom is never asked for, and stands neither in the
 * voucher nor in the audit log. Added by hand (batch 26).
 */
final class Givings
{
    /** What was given of a sheet, the newest first; what was taken back too. @return list<ZakatPayment> */
    public static function of(ZakatSheet $sheet): array
    {
        return ZakatPayment::query()->with('voucher')->where('series_id', $sheet->series_id)->orderByDesc('paid_on')->orderByDesc('created_at')->orderByDesc('id')->get()->all();
    }

    /** @param iterable<ZakatPayment> $payments */
    public static function sum(iterable $payments): int
    {
        return (int) collect($payments)->sum(fn (ZakatPayment $p) => $p->stands() ? $p->paisa() : 0);
    }

    /** May this person take it out of the open business for this sheet? For the own sheet only out of the own business. */
    public static function fromBusiness(ZakatSheet $sheet): bool
    {
        return ! $sheet->isPersonal() || VoucherAccess::isOwner();
    }

    /** @param array{form_key: string, paid_on: string, paisa: int, account_id: ?string, whom: ?string} $data */
    public static function give(ZakatSheet $sheet, Business $business, User $user, array $data): ZakatPayment
    {
        return DB::transaction(function () use ($sheet, $business, $user, $data) {
            ZakatSheet::query()->where('series_id', $sheet->series_id)->orderBy('version_no')->lockForUpdate()->get()->isNotEmpty() || throw new ZakatException('gone');

            if (($sent = ZakatPayment::query()->where('form_key', $data['form_key'])->first()) !== null) {
                return $sent->series_id === $sheet->series_id ? $sent : throw new ZakatException('gone');
            }

            $voucher = null;

            if ($data['account_id'] !== null) {
                if (! self::fromBusiness($sheet)) {
                    throw new ZakatException('not_owner', field: 'source');
                }

                $voucher = Vouchers::create($business, 'zakat_paid', ['voucher_date' => $data['paid_on']],
                    [['line_kind' => VoucherLine::PAYMENT, 'account_id' => $data['account_id'], 'amount_paisa' => $data['paisa']]], (string) $user->getKey());
            }

            $words = array_filter(['paisa' => $voucher === null ? $data['paisa'] : null, 'whom' => $data['whom']], fn ($v) => $v !== null && $v !== '');
            $payment = new ZakatPayment;
            $payment->forceFill([
                'series_id' => $sheet->series_id, 'form_key' => $data['form_key'], 'paid_on' => $data['paid_on'], 'business_id' => $voucher?->business_id, 'voucher_id' => $voucher?->getKey(),
                'data' => $words === [] ? null : json_encode($words, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'created_by' => $user->getKey(),
            ])->save();
            $voucher === null && self::log($sheet, 'noted');

            return $payment;
        });
    }

    /** Take one back: the voucher is reversed, or the note is struck out. */
    public static function undo(ZakatSheet $sheet, Business $business, User $user, string $id, string $reason): void
    {
        DB::transaction(function () use ($sheet, $business, $user, $id, $reason) {
            $payment = ZakatPayment::query()->with('voucher')->where('series_id', $sheet->series_id)->whereKey($id)->lockForUpdate()->first() ?? throw new ZakatException('gone', field: 'reason');

            if (! $payment->stands()) {
                throw new ZakatException('undone', field: 'reason');
            }

            if ($payment->voucher !== null) {
                if ((string) $payment->business_id !== (string) $business->getKey()) {
                    throw new ZakatException('other_business', field: 'reason');
                }

                if (VoucherAccess::ownerOnlyReverse($business) && ! VoucherAccess::isOwner()) {
                    throw new ZakatException('owner_reverses', field: 'reason');
                }

                Vouchers::reverse($payment->voucher, $reason, (string) $user->getKey());
            }

            $payment->forceFill(['undone_at' => now()])->save();
            $payment->voucher === null && self::log($sheet, 'struck');
        });
    }

    /** What has no voucher leaves a trace of its own, without the sum; on a person's own sheet nothing is logged. */
    private static function log(ZakatSheet $sheet, string $what): void
    {
        if (! $sheet->isPersonal()) {
            Audit::record('core.ledger.zakat.'.$what, $sheet, summary: __('zakat.audit.'.$what, ['day' => $sheet->on_day->format('d-m-Y')], 'bn'), business: (string) $sheet->business_id);
        }
    }
}
