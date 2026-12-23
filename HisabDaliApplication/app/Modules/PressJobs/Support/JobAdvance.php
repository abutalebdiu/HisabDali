<?php

namespace App\Modules\PressJobs\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLink;
use App\Modules\Quotations\Support\QuotationException;
use App\Modules\Quotations\Support\QuotationInvoicer;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Sales\Support\SalesException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M46.03 The advance of a job: what was agreed (a sum written for the job, or
 * the percent of the settings), what came and what is missing. The money goes
 * the way of the quotation (M12.07) and no other; this only makes the
 * quotation and the order first when there is none. Added by hand (batch 29).
 */
final class JobAdvance
{
    /**
     * In paisa. Several jobs of one quotation share its money, so they are reckoned together.
     *
     * @return array{agreed: ?int, own: bool, came: int, missing: int, shared: int, papers: Collection<int, QuotationLink>}
     */
    public static function of(Business $business, PressJob $job): array
    {
        $q = $job->liveQuotation();
        $jobs = $q === null ? collect([$job]) : collect(Jobs::ofQuotation($q));
        $jobs->contains(fn (PressJob $one) => $one->is($job)) || $jobs = collect([$job]);
        $bp = PressSettings::of($business)['advance_bp'];
        $sums = $jobs->map(fn (PressJob $one) => $one->advance_paisa ?? self::percent($one->price_paisa, $bp))->reject(fn ($sum) => $sum === null);
        $agreed = $sums->isEmpty() ? null : (int) $sums->sum();
        $came = $q === null ? 0 : JobMoney::of($q)['paid'];
        $papers = $q === null ? collect() : QuotationLink::query()->withoutGlobalScope('business')->where('quotation_id', $q->getKey())->where('kind', QuotationLink::ADVANCE)->with('voucher')->orderBy('created_at')->get()->filter(fn ($l) => $l->voucher?->status === Voucher::POSTED)->values();

        return ['agreed' => $agreed, 'own' => $job->advance_paisa !== null, 'came' => $came, 'missing' => max(0, (int) $agreed - $came), 'shared' => $jobs->count() - 1, 'papers' => $papers];
    }

    /** Should the start of the work ask, because the agreed advance has not come? */
    public static function warns(Business $business, PressJob $job): bool
    {
        $set = PressSettings::of($business);

        return $set['advance_warn'] && $set['advance_bp'] !== null && self::of($business, $job)['missing'] > 0;
    }

    /**
     * Money in hand from the customer, in one press: the quotation and the order are made first when there are none.
     *
     * @param  array<string, mixed>  $input  voucher_date, payments, notes
     *
     * @throws PressException|QuotationException|SalesException
     */
    public static function take(Business $business, PressJob $given, array $input, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $given, $input, $userId) {
            $row = Jobs::lock($given);
            $row->state === PressJob::CANCELLED && throw new PressException('state', ['state' => $row->stateLabel()]);
            $q = $row->liveQuotation() ?? Jobs::quote($row, $userId, true);
            $q->isOrder() || $q = Quotations::order($business, $q, $userId);

            return QuotationInvoicer::advance($business, $q, $input, $userId);
        });
    }

    /** Can an advance be written now, and what has to be made first? 'take', 'make' (quotation and order), 'order', or null. */
    public static function way(PressJob $job, ?Quotation $q): ?string
    {
        return match (true) {
            $job->state === PressJob::CANCELLED => null,
            $q === null => (int) $job->price_paisa > 0 ? 'make' : null,
            $q->canTakeAdvance() => 'take',
            $q->canOrder() => 'order',
            default => null,
        };
    }

    /** Up to the next whole taka. */
    private static function percent(?int $paisa, ?int $bp): ?int
    {
        return $paisa === null || $bp === null ? null : min($paisa, intdiv(intdiv($paisa * $bp + 9999, 10000) + 99, 100) * 100);
    }
}
