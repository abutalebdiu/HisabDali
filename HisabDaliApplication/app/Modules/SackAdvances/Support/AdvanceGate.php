<?php

namespace App\Modules\SackAdvances\Support;

use App\Models\Business;
use App\Modules\SackAdvances\Models\SackAdvancePermit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M61.04 May advances against sacks be written? The plan allows them only
 * through a licensed lender: never money of HisabDali, never money of the
 * storage. So the answer is no for everybody until a platform admin has
 * written down two papers on /admin/sack_advances (AdvancePermits): the legal
 * opinion for the platform, and the licence of this lender for this storage.
 * A paper whose last day is over shuts new advances by itself.
 *
 * Asked by every service that writes a new advance or hands its money out,
 * not only by the pages. Money coming back and sacks let go never ask.
 * Nothing is remembered between two questions. Added by hand (batch 37).
 */
final class AdvanceGate
{
    public static function open(Business $b, ?string $lenderId = null): bool
    {
        return self::closed($b, $lenderId) === null;
    }

    /** In plain words why it is shut; '' when it is open. */
    public static function why(Business $b, ?string $lenderId = null): string
    {
        $reason = self::closed($b, $lenderId);

        return $reason === null ? '' : (string) __('sack_advances.shut.why.'.$reason);
    }

    /** platform, none, ended or shut; null = open for this lender, or for one at least. */
    public static function closed(Business $b, ?string $lenderId = null): ?string
    {
        // Papers count only while the module is on.
        if (! in_array('M61', $b->enabledModules(), true)) {
            return 'none';
        }

        $today = AdvanceSettings::today();
        // Inside a transaction the papers are held until it ends, so shutting waits for a payment that has begun, and one that begins later sees it shut.
        $not = fn () => SackAdvancePermit::query()->notShut()->when(DB::transactionLevel() > 0, fn ($q) => $q->sharedLock());
        $platform = $not()->whereNull('business_id')->first();

        if ($platform === null || ! $platform->counts($today)) {
            return 'platform';
        }

        $of = fn ($q) => $q->where('business_id', $b->getKey())->when($lenderId !== null, fn ($w) => $w->where('lender_party_id', $lenderId));
        $own = $of($not())->get();

        return match (true) {
            $own->contains(fn (SackAdvancePermit $p) => $p->counts($today)) => null,
            $own->isNotEmpty() => 'ended',
            $of(SackAdvancePermit::query())->exists() => 'shut',
            default => 'none',
        };
    }

    /** @throws AdvanceException shut */
    public static function assertOpen(Business $b, string $lenderId): void
    {
        if (($why = self::why($b, $lenderId)) !== '') {
            throw new AdvanceException('shut', ['why' => $why], 'lender_party_id');
        }
    }

    /** Lenders whose licence counts today, for the form: party id => name; [] while the platform is shut. @return array<string, string> */
    public static function lenders(Business $b): array
    {
        return self::closed($b) !== null ? [] : self::papers($b)->filter(fn (SackAdvancePermit $p) => $p->counts(AdvanceSettings::today()))->mapWithKeys(fn (SackAdvancePermit $p) => [(string) $p->lender_party_id => (string) $p->lender->name])->sort()->all();
    }

    /** The papers of this storage that nobody shut, also those that ended. @return Collection<int, SackAdvancePermit> */
    public static function papers(Business $b): Collection
    {
        return SackAdvancePermit::query()->notShut()->where('business_id', $b->getKey())->with('lender')->orderBy('created_at')->get();
    }
}
