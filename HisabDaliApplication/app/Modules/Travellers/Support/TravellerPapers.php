<?php

namespace App\Modules\Travellers\Support;

use App\Models\Business;
use App\Models\Document;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Modules\Travellers\Models\Traveller;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M44.02 Papers of a traveller: the pictures are documents of M34 (kept
 * encrypted), numbers and last days are on the traveller.
 *
 *  - follow(): a paper added, changed or renewed in M34 brings its last day
 *    to the traveller;
 *  - due(): whose papers may go: the last journey is over since keep_months
 *    (a person without any journey counts from the day of the last change);
 *  - clear(): numbers, days, birth day, mobiles, vaccine, health and the
 *    pictures go for good; name, customer, bookings and tickets stay for the
 *    books. Never while a journey is ahead or under way.
 *
 * Nothing goes by itself: the page shows the list and a person presses.
 * Added by hand (batch 27).
 */
final class TravellerPapers
{
    /** Type of paper => field of the traveller with its last day. */
    private const FIELDS = ['passport' => 'passport_until', 'visa' => 'visa_until', 'vaccine_certificate' => 'vaccine_until'];

    /** Everything clear() takes away. */
    private const GONE = ['birth_on', 'mobile', 'emergency_mobile', 'passport', 'visa', 'vaccine_kind', 'vaccine_on', 'vaccine_until', 'hajj_prereg', 'hajj_tracking', 'health_note'];

    /** Called after a paper was added, changed or renewed on the pages of documents. */
    public static function follow(Document $paper): void
    {
        $field = self::FIELDS[$paper->kind] ?? null;

        if ($field === null || $paper->documentable_type !== 'traveller' || $paper->expires_on === null || ! $paper->isActive() || $paper->isRenewed()) {
            return;
        }

        $traveller = Traveller::query()->withoutGlobalScope('business')->where('business_id', $paper->business_id)->find($paper->documentable_id);

        if ($traveller !== null) {
            Travellers::save(Business::query()->findOrFail($paper->business_id), $traveller, [$field => $paper->expires_on->toDateString()], (string) auth()->id());
        }
    }

    /** Travellers whose papers may go now, the oldest journey first; each with last_on (or null). @return Collection<int, Traveller> */
    public static function due(Business $business): Collection
    {
        $before = CarbonImmutable::parse(TravelSettings::today())->subMonthsNoOverflow((int) TravelSettings::of($business)['keep_months'])->toDateString();
        $rows = Traveller::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNull('cleared_at')->with('party')->get();
        $last = self::lastJourneys($business, $rows->modelKeys());

        return $rows->each(fn (Traveller $t) => $t->setAttribute('last_on', $last[(string) $t->getKey()] ?? null)->syncOriginalAttribute('last_on'))
            ->filter(fn (Traveller $t) => ($t->last_on ?? $t->updated_at->setTimezone('Asia/Dhaka')->toDateString()) < $before)
            ->sortBy(fn (Traveller $t) => $t->last_on ?? $t->updated_at->toDateString())->values();
    }

    /** Is there a journey of this person that is not over yet? */
    public static function travelsAhead(Traveller $traveller): bool
    {
        return (self::lastJourneys($traveller->business_id, [(string) $traveller->getKey()])[(string) $traveller->getKey()] ?? '') >= TravelSettings::today();
    }

    /**
     * The last day of the last journey, by traveller: groups of bookings that stand, and air tickets. Without an entry: none.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public static function lastJourneys(Business|string $business, array $ids): array
    {
        $id = $business instanceof Business ? (string) $business->getKey() : $business;
        $out = [];
        $take = function (iterable $rows) use (&$out) {
            foreach ($rows as $key => $day) {
                $day !== null && $out[$key] = max($out[$key] ?? '', substr((string) $day, 0, 10));
            }
        };

        if ($ids === []) {
            return [];
        }

        if (Schema::hasTable('travel_booking_lines')) {
            $take(DB::table('travel_booking_lines as l')->join('travel_bookings as b', 'b.id', '=', 'l.booking_id')->join('travel_groups as g', 'g.id', '=', 'b.group_id')
                ->where('l.business_id', $id)->whereIn('l.traveller_id', $ids)->where('l.state', 'in')->where('b.state', '!=', 'cancelled')->where('g.state', '!=', 'cancelled')
                ->groupBy('l.traveller_id')->selectRaw('l.traveller_id as id, max(g.returns_on) as day')->pluck('day', 'id'));
        }

        if (Schema::hasTable('air_tickets')) {
            $take(DB::table('air_tickets')->where('business_id', $id)->whereIn('traveller_id', $ids)->whereNotIn('state', ['void', 'refunded'])
                ->groupBy('traveller_id')->selectRaw('traveller_id as id, max(coalesce(returns_on, departs_on)) as day')->pluck('day', 'id'));
        }

        return $out;
    }

    /** @param string $why old (the time is over) or asked (the person asked) @throws TravellerException travels_ahead */
    public static function clear(Traveller $traveller, string $why, ?string $userId = null, bool $closing = false): Traveller
    {
        return DB::transaction(function () use ($traveller, $why, $closing) {
            $row = Traveller::query()->withoutGlobalScope('business')->whereKey($traveller->getKey())->lockForUpdate()->firstOrFail();

            if (! $closing && self::travelsAhead($row)) {
                throw new TravellerException('travels_ahead', ['name' => $row->displayName()]);
            }

            foreach (self::GONE as $field) {
                $row->setAttribute($field, null);
            }

            $row->forceFill(['sex' => null, 'emergency_name' => null, 'relation' => null, 'passport_issued_on' => null, 'passport_until' => null, 'visa_country' => null, 'visa_kind' => null, 'visa_until' => null,
                'health_agreed_at' => null, 'health_agreed_by' => null, 'cleared_at' => now()])->save();
            $files = self::dropFiles($row);
            Audit::record('service.travel.traveller.cleared', $row, summary: __('travellers.audit.cleared', ['name' => $row->name], 'bn'), meta: ['why' => $why, 'papers' => $files], business: (string) $row->business_id, actorType: $closing ? 'system' : null);

            return $row;
        });
    }

    /** Away for good: only somebody who is in no booking and on no ticket. @throws TravellerException in_use */
    public static function delete(Traveller $traveller): void
    {
        DB::transaction(function () use ($traveller) {
            $row = Traveller::query()->withoutGlobalScope('business')->whereKey($traveller->getKey())->lockForUpdate()->firstOrFail();

            foreach (['travel_booking_lines', 'air_tickets'] as $table) {
                if (Schema::hasTable($table) && DB::table($table)->where('traveller_id', $row->getKey())->exists()) {
                    throw new TravellerException('in_use', ['name' => $row->displayName()]);
                }
            }

            $files = self::dropFiles($row);
            Audit::record('service.travel.traveller.deleted', $row, summary: __('travellers.audit.deleted', ['name' => $row->name], 'bn'), meta: ['papers' => $files], business: (string) $row->business_id);
            $row->delete();
        });
    }

    /** M01.08: the travel agencies of this owner are closed: papers and numbers of their travellers go. */
    public static function forget(string $userId): void
    {
        Traveller::query()->withoutGlobalScope('business')->whereNull('cleared_at')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))
            ->get()->each(fn (Traveller $t) => self::clear($t, 'closed', null, true));
    }

    /** The files go when the transaction stands; the rows stay as removed papers without title or notes. */
    private static function dropFiles(Traveller $traveller): int
    {
        $papers = Document::query()->withoutGlobalScope('business')->where('documentable_type', 'traveller')->where('documentable_id', $traveller->getKey())->whereNull('purged_at')->get();
        $paths = $papers->pluck('file_path')->filter()->values()->all();

        foreach ($papers as $paper) {
            $paper->forceFill(['status' => Document::ARCHIVED, 'archived_at' => $paper->archived_at ?? now(), 'title' => null, 'notes' => null, 'expires_on' => null, 'sha256' => null, 'purged_at' => now()])->save();
        }

        DB::afterCommit(fn () => DocumentStore::disk()->delete($paths));

        return $papers->count();
    }
}
