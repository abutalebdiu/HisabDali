<?php

namespace App\Modules\GarageBills\Support;

use App\Models\Voucher;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Support\Jobs;
use App\Modules\GarageMechanics\Support\Commission;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Str;
use Throwable;

/**
 * M84.03 A paper of a garage is taken back, from whatever page: the bill (the
 * vehicle is ready again, commission and warranty go), a part that was bought
 * elsewhere, or money that was given back or kept (it stands for the customer
 * again). Money that went back already cannot be taken off a second time.
 * Added by hand (batch 47).
 */
final class GarageKeeper implements VoucherKeeper
{
    /** For Sales\Support\SalesService, before it locks the sale: the job first, as JobMoney does. */
    public static function asked(Voucher $voucher): void
    {
        $bill = self::billOf($voucher);
        $bill === null || Jobs::lock($bill->job);
    }

    public static function beforeReverse(Voucher $voucher): void
    {
        // The job before any of its papers, as JobMoney has it, or two people wait for each other.
        self::lockJob($voucher);

        if ($voucher->voucher_type === 'collection' && Str::isUuid($voucher->metaValue('garage_job_id'))
            // As it is now, not as the page read it: somebody may have given the money back since.
            && collect((array) Voucher::query()->withoutGlobalScope('business')->lockForUpdate()->find($voucher->getKey())?->metaValue('allocations', []))->contains(fn ($a) => ! empty($a['garage_done']))) {
            throw new VoucherException('garage_given_back', __('garage_bills.errors.given_back'), ['field' => 'reason']);
        }

        if (($bill = self::billOf($voucher)) !== null) {
            self::said(fn () => Others::mayGo($bill));
        }

        $voucher->voucher_type === 'expense' && OutsideParts::lockOf($voucher);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (($bill = self::billOf($voucher)) !== null) {
            self::said(fn () => JobMoney::undone($bill, $voucher->reversed_by === null ? null : (string) $voucher->reversed_by));
        } elseif ($voucher->voucher_type === 'expense') {
            OutsideParts::voucherGone($voucher);
        } elseif ($voucher->voucher_type === 'sale_return' && $voucher->ref_voucher_id !== null) {
            // The commission of work that was given back is there again (batch 51).
            ($sale = Voucher::query()->withoutGlobalScope('business')->find($voucher->ref_voucher_id)) === null || Commission::returned($sale, $voucher->reversed_by === null ? null : (string) $voucher->reversed_by);
        }

        if ($voucher->party_id !== null && in_array($voucher->voucher_type, ['advance_back', 'income'], true)) {
            self::free($voucher);
        }
    }

    /** Money of a job, before the bill or after it: a collection, what went back, what was kept (an income with the job as its operation), a bill. */
    private static function lockJob(Voucher $voucher): void
    {
        $id = match ($voucher->voucher_type) {
            'sale', 'collection', 'advance_back' => $voucher->metaValue('garage_job_id'), 'income' => $voucher->operation_id, default => null
        };
        Str::isUuid($id) && GarageJob::query()->withoutGlobalScope('business')->whereKey($id)->lockForUpdate()->first(['id']);
    }

    private static function billOf(Voucher $voucher): ?GarageBill
    {
        return $voucher->voucher_type === 'sale' && Str::isUuid($voucher->metaValue('garage_job_id'))
            ? GarageBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', GarageBill::OPEN)->first() : null;
    }

    /** What a neighbour refuses comes out in its own words, on the page of the sale too. */
    private static function said(\Closure $do): void
    {
        try {
            $do();
        } catch (Throwable $e) {
            throw $e instanceof VoucherException || ! method_exists($e, 'userMessage') ? $e : new VoucherException('garage_bill', $e->userMessage(), ['field' => 'reason']);
        }
    }

    /** Money that was set against this paper is free again. */
    private static function free(Voucher $voucher): void
    {
        $paid = Voucher::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('party_id', $voucher->party_id)->where('voucher_type', 'collection')->where('status', Voucher::POSTED)
            ->whereRaw("meta->>'garage_job_id' IS NOT NULL")->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => (string) $voucher->getKey()]])])->orderBy('id')->lockForUpdate()->get();

        foreach ($paid as $row) {
            $meta = (array) $row->meta;
            $meta['allocations'] = array_values(array_filter((array) $meta['allocations'], fn ($a) => (string) ($a['voucher_id'] ?? '') !== (string) $voucher->getKey()));
            $row->forceFill(['meta' => $meta])->save();
        }
    }
}
