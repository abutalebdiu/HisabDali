<?php

namespace App\Modules\SalonBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesException;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonBills\Models\SalonBillLine;
use App\Modules\SalonPackages\Models\SalonPackageUse;
use App\Modules\SalonPackages\Support\Packages;
use App\Modules\SalonPackages\Support\PlanException;
use App\Modules\SalonPackages\Support\PlanMoney;
use App\Modules\SalonPackages\Support\Types\SalonPlanType;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Collection;

/**
 * Batch 27: a service that a package paid for is given back through a sale
 * return. The customer paid for the package, not for this bill, so no money
 * goes out for it: the use is in the package again, and what the packages
 * paid of the bill (salon_package_use, PV) is written anew without it, so
 * that 2160 owes the service once more.
 *
 * Called by SalesService::createReturn (before and after the voucher, in its
 * transaction) and by SalonBillKeeper when a return is reversed: then the
 * use is taken out again, or the reversal is refused when the package has
 * nothing left for it. Locks: the sale, its bill, then the packages.
 * Returns written before batch 27 have no use of their own and are left as
 * they are. Added by hand.
 */
final class PackageReturns
{
    /** The return voucher's meta: how much of it went back into packages. */
    public const META = 'package_back_paisa';

    /**
     * What of these lines came out of packages; [] for a sale without.
     *
     * @param  list<array<string, mixed>>  $lines  voucher lines of the return (ref_line_id, qty)
     * @return Collection<int, SalonPackageUse> locked
     *
     * @throws SalesException use_whole, use_over, use_closed, refund_package
     */
    public static function before(Voucher $sale, array $lines, int $total, int $refund): Collection
    {
        $bill = self::bill($sale);
        $lines = $bill === null ? collect() : collect($lines)->filter(fn (array $l) => filled($l['ref_line_id'] ?? null))->keyBy('ref_line_id');
        $billLines = $lines->isEmpty() ? collect() : SalonBillLine::query()->withoutGlobalScope('business')->where('salon_bill_id', $bill->getKey())->whereNotNull('package_id')->whereIn('voucher_line_id', $lines->keys())->get()->keyBy('id');

        if ($billLines->isEmpty()) {
            return collect();
        }

        foreach ($billLines as $line) {
            if (Num::parse((string) $lines[$line->voucher_line_id]['qty'], Num::QTY) !== Num::parse((string) $line->qty, Num::QTY)) {
                throw new SalesException('use_whole', ['service' => $line->name], 'lines.'.$line->voucher_line_id.'.qty', 'salon_packages');
            }
        }

        try {
            $uses = Packages::returning($billLines->keys()->map(fn ($id) => (string) $id)->all(), PlanMoney::today());
        } catch (PlanException $e) {
            throw new SalesException($e->reason, $e->values, 'lines', 'salon_packages');
        }

        $worth = (int) $uses->sum('paisa');

        if ($refund > $total - $worth) {
            throw new SalesException('refund_package', ['sum' => Money::show($worth), 'most' => Money::show(max(0, $total - $worth))], 'refunds', 'salon_packages');
        }

        return $uses;
    }

    /** The return is written: the uses go back and the voucher of the uses is set right. @param Collection<int, SalonPackageUse> $uses */
    public static function after(Voucher $sale, Voucher $return, Collection $uses, ?string $userId): void
    {
        if ($uses->isEmpty()) {
            return;
        }

        Packages::returned($uses, (string) $return->getKey());
        self::setPaid(self::bill($sale), -(int) $uses->sum('paisa'), 'with_return', (string) $return->number, $userId);
    }

    /** The return was a mistake: its uses are taken out of the packages again. @throws VoucherException */
    public static function reversed(Voucher $return): void
    {
        $sale = Voucher::query()->withoutGlobalScope('business')->find($return->ref_voucher_id);
        $bill = $sale === null ? null : self::bill($sale);

        if ($bill === null) {
            return;
        }

        try {
            $sum = Packages::takeAgain((string) $return->getKey());
        } catch (PlanException $e) {
            throw new VoucherException('salon_'.$e->reason, $e->userMessage(), ['field' => 'reason']);
        }

        if ($sum > 0) {
            self::setPaid($bill, $sum, 'without_return', (string) $return->number, null);
        }
    }

    /** For the form of a return: sale line id => what a package paid for it. @return array<string, int> */
    public static function shown(Voucher $sale): array
    {
        return SalonPackageUse::query()->whereNull('undone_at')->join('salon_bill_lines', 'salon_bill_lines.id', '=', 'salon_package_uses.salon_bill_line_id')->join('salon_bills', 'salon_bills.id', '=', 'salon_bill_lines.salon_bill_id')
            ->where('salon_bills.voucher_id', $sale->getKey())->pluck('salon_package_uses.paisa', 'salon_bill_lines.voucher_line_id')->map(fn ($p) => (int) $p)->all();
    }

    /** What packages pay of this bill now, written anew; nothing when no use is left on it. */
    private static function setPaid(SalonBill $bill, int $more, string $note, string $number, ?string $userId): void
    {
        $was = $bill->packageVoucher;
        $sum = ($was !== null && $was->isPosted() ? (int) VoucherLine::query()->withoutGlobalScope('business')->where('voucher_id', $was->getKey())->sum('amount_paisa') : 0) + $more;

        if ($was !== null && $was->isPosted()) {
            SalonBillKeeper::within(fn () => Vouchers::reverse($was, (string) __('salon_bills.notes.'.$note, ['number' => $number], 'bn'), $userId));
        }

        if ($sum > 0) {
            $business = Business::query()->findOrFail($bill->business_id);
            $new = Vouchers::create($business, 'salon_package_use', [
                'voucher_date' => PlanMoney::today(), 'party_id' => (string) $bill->party_id,
                'meta' => ['allocations' => [['voucher_id' => (string) $bill->voucher_id, 'number' => (string) $bill->voucher->number, 'amount_paisa' => $sum]]],
            ], [PlanMoney::line($business, SalonPlanType::OWED, 'debit', $sum)], $userId);
            // The bill keeps the newest one; when nothing is left it keeps the reversed one, so that a reversed return finds its way.
            $bill->forceFill(['package_voucher_id' => $new->getKey()])->save();
        }
    }

    private static function bill(Voucher $sale): ?SalonBill
    {
        return SalonBill::query()->withoutGlobalScope('business')->where('voucher_id', $sale->getKey())->where('state', SalonBill::OPEN)->lockForUpdate()->first();
    }
}
