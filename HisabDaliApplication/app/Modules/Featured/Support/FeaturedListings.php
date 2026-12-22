<?php

namespace App\Modules\Featured\Support;

use App\Models\Business;
use App\Modules\Featured\Models\FeaturedListing;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M21.03 The only place that makes or changes featured_listings. The seller
 * sends the money by hand to HisabDali's own number, writes the transaction
 * ID here, and an admin looks at the provider's statement and approves or
 * refuses (like BigFees, M15.14). A transaction ID counts once on the whole
 * platform. The days run by date; when the admin approves after the first
 * day asked for, all the days move on, so none is lost. The admin may put a
 * product in front for nothing, and stop any with a reason; nothing is paid
 * back by itself. Added by hand (batch 18).
 */
final class FeaturedListings
{
    /**
     * Everything that must be true to ask for it now, and what it costs.
     *
     * @return array{place: string, from: string, to: string, days: int, day_paisa: int, fee_paisa: int}
     *
     * @throws FeaturedException
     */
    public static function quote(Business $business, OnlineListing $listing, string $place, string $from, int $days): array
    {
        $day = FeaturedSettings::offered()[$place] ?? throw new FeaturedException('not_offered', field: 'place');
        $last = CarbonImmutable::parse(FeaturedListing::today())->addDays((int) FeaturedSettings::get('days_ahead'))->toDateString();

        if ($from < FeaturedListing::today() || $from > $last) {
            throw new FeaturedException('from', ['date' => Display::date(CarbonImmutable::parse($last))], 'from');
        }

        $least = (int) FeaturedSettings::get('days_min');
        $most = max($least, (int) FeaturedSettings::get('days_max'));

        if ($days < $least || $days > $most) {
            throw new FeaturedException('days', ['min' => Display::number($least), 'max' => Display::number($most)], 'days');
        }

        self::mayBeShown($business, $listing, $place);

        if (FeaturedListing::query()->where('business_id', $business->getKey())->whereIn('state', [FeaturedListing::WAITING, FeaturedListing::APPROVED])->count() >= (int) FeaturedSettings::get('max_open')) {
            throw new FeaturedException('too_many', ['max' => Display::number((int) FeaturedSettings::get('max_open'))], 'listing');
        }

        return ['place' => $place, 'from' => $from, 'to' => self::lastDay($from, $days), 'days' => $days, 'day_paisa' => $day, 'fee_paisa' => $day * $days];
    }

    /**
     * @param  array{method: string, sender_account: string, txn_id: string, paid_on: string}  $payment
     * @param  int  $seenPaisa  the sum the seller was told; another one now is refused, since the money is on its way already
     *
     * @throws FeaturedException
     */
    public static function ask(Business $business, OnlineListing $listing, string $place, string $from, int $days, int $seenPaisa, array $payment, ?string $userId): FeaturedListing
    {
        self::endDue((string) $listing->getKey());

        try {
            $row = DB::transaction(function () use ($business, $listing, $place, $from, $days, $seenPaisa, $payment, $userId) {
                // Two people of one shop at the same moment ask one after the other.
                Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
                $quote = self::quote($business, $listing, $place, $from, $days);

                if ($quote['fee_paisa'] !== $seenPaisa) {
                    throw new FeaturedException('price_changed', ['amount' => Money::show($quote['fee_paisa'])], 'txn_id');
                }

                $row = new FeaturedListing;
                $row->forceFill([
                    'business_id' => $business->getKey(), 'online_listing_id' => $listing->getKey(), 'place' => $place, 'from_on' => $quote['from'], 'to_on' => $quote['to'], 'days' => $days,
                    'day_paisa' => $quote['day_paisa'], 'fee_paisa' => $quote['fee_paisa'], 'method' => $payment['method'], 'sender_account' => $payment['sender_account'],
                    'sender_last4' => substr((string) preg_replace('/\D/', '', $payment['sender_account']), -4) ?: null,
                    'txn_id' => $payment['txn_id'], 'paid_on' => $payment['paid_on'], 'created_by' => $userId,
                ])->save();
                Audit::record('commerce.seller.featured.asked', $row, summary: __('featured.audit.asked', ['name' => $listing->name, 'amount' => Money::toTaka($row->fee_paisa)], 'bn'),
                    meta: ['txn_id' => $row->txn_id, 'place' => $place, 'days' => $days, 'fee_paisa' => $row->fee_paisa], business: $business);

                return $row;
            });
        } catch (QueryException $e) {
            throw self::twice($e);
        }

        FeaturedNotices::asked($row);

        return $row;
    }

    /** @throws FeaturedException */
    public static function free(OnlineListing $listing, string $place, string $from, int $days, string $note, string $adminId): FeaturedListing
    {
        $business = Business::query()->findOrFail($listing->business_id);
        self::endDue((string) $listing->getKey());

        if ($from < FeaturedListing::today()) {
            throw new FeaturedException('from_past', field: 'from');
        }

        self::notOwn($business, $adminId, 'listing');

        try {
            $row = DB::transaction(function () use ($business, $listing, $place, $from, $days, $note, $adminId) {
                self::mayBeShown($business, $listing, $place);
                $row = new FeaturedListing;
                $row->forceFill([
                    'business_id' => $business->getKey(), 'online_listing_id' => $listing->getKey(), 'place' => $place, 'from_on' => $from, 'to_on' => self::lastDay($from, $days), 'days' => $days,
                    'is_free' => true, 'state' => FeaturedListing::APPROVED, 'note' => $note, 'decided_by' => $adminId, 'decided_at' => now(), 'created_by' => $adminId,
                ])->save();
                self::note($row, 'free', ['note' => $note, 'place' => $place, 'days' => $days]);

                return $row;
            });
        } catch (QueryException $e) {
            throw self::twice($e);
        }

        FeaturedNotices::seller($row, 'free');

        return $row;
    }

    /** @throws FeaturedException decided, own_business, txn_used, and what may never be in front */
    public static function approve(FeaturedListing $featured, int $receivedPaisa, ?string $note, ?string $txnCorrected, string $adminId): void
    {
        $row = DB::transaction(function () use ($featured, $receivedPaisa, $note, $txnCorrected, $adminId) {
            $row = self::waiting($featured, $adminId);

            if (($why = FeaturedRules::whyNot($row->business, $row->listing)) !== null) {
                throw new FeaturedException($why);
            }

            $corrected = filled($txnCorrected) && $txnCorrected !== $row->txn_id ? $txnCorrected : null;

            if ($corrected !== null && SmsOrders::txnUsed($row->method, $corrected)) {
                throw new FeaturedException('txn_used', field: 'txn_id_corrected');
            }

            $from = max($row->from_on->toDateString(), FeaturedListing::today());
            $row->forceFill(['state' => FeaturedListing::APPROVED, 'from_on' => $from, 'to_on' => self::lastDay($from, $row->days), 'received_paisa' => $receivedPaisa, 'note' => $note, 'decided_by' => $adminId, 'decided_at' => now()]
                + ($corrected === null ? [] : ['txn_id_claimed' => $row->txn_id, 'txn_id' => $corrected]))->save();
            self::note($row, 'approved', ['received_paisa' => $receivedPaisa, 'note' => $note, 'from' => $from]);

            return $row;
        });

        FeaturedNotices::seller($row, 'approved');
    }

    /** @throws FeaturedException decided, own_business */
    public static function reject(FeaturedListing $featured, string $reason, string $adminId): void
    {
        $row = DB::transaction(function () use ($featured, $reason, $adminId) {
            $row = self::waiting($featured, $adminId);
            $row->forceFill(['state' => FeaturedListing::REJECTED, 'note' => $reason, 'decided_by' => $adminId, 'decided_at' => now()])->save();
            self::note($row, 'rejected', ['reason' => $reason]);

            return $row;
        });

        FeaturedNotices::seller($row, 'rejected');
    }

    /** @throws FeaturedException not_running */
    public static function stop(FeaturedListing $featured, string $reason, string $adminId): void
    {
        $row = DB::transaction(function () use ($featured, $reason, $adminId) {
            $row = FeaturedListing::query()->with(['business', 'listing'])->lockForUpdate()->findOrFail($featured->getKey());

            if (! $row->canStop()) {
                throw new FeaturedException('not_running', field: 'stop_reason');
            }

            $row->forceFill(['state' => FeaturedListing::STOPPED, 'stop_reason' => $reason, 'stopped_by' => $adminId, 'stopped_at' => now()])->save();
            self::note($row, 'stopped', ['reason' => $reason]);

            return $row;
        });

        FeaturedNotices::seller($row, 'stopped');
    }

    /** Kept from being shown, or let again; the seller hears of it once each time. */
    public static function hold(FeaturedListing $featured, ?string $why): void
    {
        if (FeaturedListing::query()->whereKey($featured->getKey())->where('state', FeaturedListing::APPROVED)
            ->where(fn ($q) => $why === null ? $q->whereNotNull('hold_reason') : $q->whereNull('hold_reason')->orWhere('hold_reason', '!=', $why))
            ->update(['hold_reason' => $why, 'updated_at' => now()]) === 1 && $why !== null) {
            FeaturedNotices::seller($featured->refresh(), 'held_'.$why);
        }
    }

    /**
     * The job, every hour: those whose last day is over end, each one that
     * runs is asked again whether it still may, old figures go.
     *
     * @return array{ended: int, held: int}
     */
    public static function run(): array
    {
        $done = ['ended' => self::endDue(), 'held' => 0];

        FeaturedListing::query()->running()->with(['business', 'listing'])->chunkById(100, function ($rows) use (&$done) {
            foreach ($rows as $row) {
                try {
                    $why = $row->listing === null || $row->business === null ? null : FeaturedRules::whyNot($row->business, $row->listing);
                    self::hold($row, $why);
                    $done['held'] += $why === null ? 0 : 1;
                } catch (Throwable $e) {
                    Log::warning('featured.check failed', ['id' => (string) $row->getKey(), 'error' => $e->getMessage()]);
                }
            }
        });
        DB::table('featured_days')->where('day', '<', CarbonImmutable::parse(FeaturedListing::today())->subMonths(max(1, (int) FeaturedSettings::get('keep_months')))->toDateString())->delete();

        return $done;
    }

    /** This module's side; SmsOrders::txnUsed asks it with the others. */
    public static function usedHere(string $method, string $txnId): bool
    {
        return FeaturedListing::query()->where('method', $method)->where(fn ($q) => $q->where('txn_id', $txnId)->orWhere('txn_id_claimed', $txnId))->exists();
    }

    public static function lastDay(string $from, int $days): string
    {
        return CarbonImmutable::parse($from)->addDays($days - 1)->toDateString();
    }

    private static function endDue(?string $listingId = null): int
    {
        $ended = 0;

        foreach (FeaturedListing::query()->with(['business', 'listing'])->where('state', FeaturedListing::APPROVED)->where('to_on', '<', FeaturedListing::today())
            ->when($listingId !== null, fn ($q) => $q->where('online_listing_id', $listingId))->orderBy('id')->get() as $row) {
            if (FeaturedListing::query()->whereKey($row->getKey())->where('state', FeaturedListing::APPROVED)->update(['state' => FeaturedListing::ENDED, 'updated_at' => now()]) === 1) {
                FeaturedNotices::seller($row, 'ended');
                $ended++;
            }
        }

        return $ended;
    }

    /** @throws FeaturedException */
    private static function mayBeShown(Business $business, OnlineListing $listing, string $place): void
    {
        if (! $listing->isOnSale() || ! in_array((string) $business->getKey(), PublicListings::sellerIds(), true)) {
            throw new FeaturedException('not_on_sale', field: 'listing');
        }

        if (($why = FeaturedRules::whyNot($business, $listing)) !== null) {
            throw new FeaturedException($why, field: 'listing');
        }

        if (FeaturedListing::query()->where('online_listing_id', $listing->getKey())->where('place', $place)->whereIn('state', [FeaturedListing::WAITING, FeaturedListing::APPROVED])->exists()) {
            throw new FeaturedException('already', field: 'place');
        }
    }

    private static function waiting(FeaturedListing $featured, string $adminId): FeaturedListing
    {
        $row = FeaturedListing::query()->with(['business', 'listing'])->lockForUpdate()->findOrFail($featured->getKey());

        if (! $row->isWaiting()) {
            throw new FeaturedException('decided');
        }

        self::notOwn($row->business, $adminId);

        return $row;
    }

    /** Nobody decides on their own business. */
    private static function notOwn(Business $business, string $adminId, string $field = 'state'): void
    {
        if ((string) $business->owner_id === $adminId) {
            throw new FeaturedException('own_business', field: $field);
        }
    }

    /** The database's own word against two at the same moment. */
    private static function twice(QueryException $e): Throwable
    {
        return match (true) {
            str_contains($e->getMessage(), 'featured_listings_one_open') => new FeaturedException('already', field: 'place'),
            str_contains($e->getMessage(), 'featured_listings_method_txn_id_unique') => new FeaturedException('txn_used', field: 'txn_id'),
            default => $e,
        };
    }

    /** @param array<string, mixed> $meta */
    private static function note(FeaturedListing $row, string $what, array $meta): void
    {
        $row->loadMissing(['business', 'listing']);
        Audit::record('platform.featured.'.$what, $row, summary: __('featured.audit.'.$what, ['seller' => $row->business->name, 'name' => $row->listing->name], 'bn'),
            meta: array_filter($meta + ['txn_id' => $row->txn_id, 'txn_id_claimed' => $row->txn_id_claimed]), business: (string) $row->business_id);
    }
}
