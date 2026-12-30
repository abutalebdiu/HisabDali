<?php

namespace App\Modules\TailorMeasures\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Modules\TailorMeasures\Models\TailorMeasure;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M62.02 Measurements of customers: the only writer of tailor_measures.
 *
 *  - For a customer, for whom ("" = the customer) and a kind of clothes the
 *    last KEEP measurings stay, with their days; the same figures again are
 *    no new measuring.
 *  - No figure ever goes into the change log, a notice or an SMS: a line says
 *    only that measurements were written or erased.
 *  - They go with the customer, when he asks (erase) and after so many months
 *    without an order (purge, every night). An order has its own encrypted
 *    copy (tailor_order_lines.figures), which goes at the same times; while an
 *    order is still being sewn its copy stays until the clothes are given.
 *
 * Added by hand (batch 37).
 */
final class Measures
{
    /** "নিজে" said in words is the customer. */
    public static function who(mixed $who): string
    {
        $who = is_string($who) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $who)), 0, 60) : '';

        return in_array(mb_strtolower($who), ['নিজে', 'নিজের', 'নিজ', 'self', 'own'], true) ? '' : $who;
    }

    /** All that is kept of a customer, the newest first. @return Collection<int, TailorMeasure> */
    public static function of(Business $business, string $partyId): Collection
    {
        return TailorMeasure::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $partyId)->with('garment')->orderByDesc('measured_on')->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    /** The last one of each person and kind of clothes. @return Collection<string, TailorMeasure> "garment id|for whom" => measuring */
    public static function latest(Business $business, string $partyId): Collection
    {
        return self::of($business, $partyId)->unique(fn (TailorMeasure $m) => self::key($m->garment_id, $m->for_whom))->keyBy(fn (TailorMeasure $m) => self::key($m->garment_id, $m->for_whom));
    }

    public static function last(Business $business, string $partyId, string $garmentId, string $who): ?TailorMeasure
    {
        return self::rows($business, $partyId, $garmentId, $who)->first();
    }

    public static function key(string $garmentId, ?string $who): string
    {
        return $garmentId.'|'.mb_strtolower((string) $who);
    }

    /** @param array{places: list<array<string, mixed>>, sit: ?string} $figures as Figures::of() @throws TailorException day */
    public static function save(Business $business, Party $party, TailorGarment $garment, string $who, array $figures, ?string $measuredOn, ?string $userId): TailorMeasure
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $day = $measuredOn ?: $today;

        if ($day > $today) {
            throw new TailorException('tailor_measures.day', [], 'measured_on');
        }

        return DB::transaction(function () use ($business, $party, $garment, $who, $figures, $day, $userId) {
            // One at a time for a customer.
            Party::query()->withoutGlobalScope('business')->whereKey($party->getKey())->lockForUpdate()->first();
            $last = self::last($business, (string) $party->getKey(), (string) $garment->getKey(), $who);

            if ($last !== null && $last->figures == $figures) {
                return $last;
            }

            $row = (new TailorMeasure)->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'garment_id' => $garment->getKey(), 'for_whom' => $who, 'figures' => $figures, 'measured_on' => $day, 'created_by' => $userId]);
            $row->save();
            $keep = self::rows($business, (string) $party->getKey(), (string) $garment->getKey(), $who)->limit((int) TailorSettings::get('keep_measures'))->pluck('id');
            self::rows($business, (string) $party->getKey(), (string) $garment->getKey(), $who)->reorder()->whereNotIn('id', $keep)->delete();
            Audit::record('commerce.tailoring.measure.recorded', $party, summary: __('tailor_measures.audit.recorded', ['name' => $party->name, 'garment' => $garment->name_bn], 'bn'), business: $business);

            return $row;
        });
    }

    /** One that was written by mistake. */
    public static function drop(Business $business, TailorMeasure $row): void
    {
        DB::transaction(function () use ($business, $row) {
            $row->delete();
            Audit::record('commerce.tailoring.measure.dropped', $row->party, summary: __('tailor_measures.audit.dropped', ['name' => $row->party->name, 'garment' => $row->garment->name_bn], 'bn'), business: $business);
        });
    }

    /** The customer wants them gone: all that is kept, and the copies in orders that are done. Copies in orders that are being sewn go when the clothes are given (purge). */
    public static function erase(Business $business, Party $party): void
    {
        DB::transaction(function () use ($business, $party) {
            Party::query()->withoutGlobalScope('business')->whereKey($party->getKey())->lockForUpdate()->first();
            self::rows($business, (string) $party->getKey())->reorder()->delete();
            self::clearCopies(fn ($q) => $q->where('business_id', $business->getKey())->where('party_id', $party->getKey()));
            Audit::record('commerce.tailoring.measure.erased', $party, summary: __('tailor_measures.audit.erased', ['name' => $party->name], 'bn'), business: $business);
        });
    }

    /** Every night: nobody ordered for so many months, so the measurements go; and copies in finished orders of customers whose measurements are gone. @return int customers */
    public static function purge(): int
    {
        $gone = 0;

        \App\Support\Privacy\Retention::free(Business::query(), 'mobile_numbers', 'id')->whereIn('id', DB::table('tailor_measures')->select('business_id'))->orderBy('id')->each(function (Business $business) use (&$gone) {
            $before = CarbonImmutable::now('Asia/Dhaka')->subMonths((int) TailorSettings::of($business)['measure_months'])->toDateString();
            $old = DB::table('tailor_measures')->where('business_id', $business->getKey())->groupBy('party_id')->havingRaw('max(measured_on) < ?', [$before])
                ->when(Schema::hasTable('tailor_orders'), fn ($q) => $q->whereNotIn('party_id', DB::table('tailor_orders')->where('business_id', $business->getKey())->where(fn ($o) => $o->where('taken_on', '>=', $before)->orWhereIn('state', ['planned', 'active', 'ready']))->select('party_id')))
                ->pluck('party_id');

            if ($old->isNotEmpty()) {
                DB::table('tailor_measures')->where('business_id', $business->getKey())->whereIn('party_id', $old)->delete();
                Audit::record('commerce.tailoring.measure.expired', $business, summary: __('tailor_measures.audit.expired', ['n' => (string) $old->count()], 'bn'), business: $business);
                $gone += $old->count();
            }
        });

        self::clearCopies(fn ($q) => $q->whereNotIn('party_id', DB::table('tailor_measures')->select('party_id')));

        return $gone;
    }

    /** The owner deletes the account: nothing about the bodies of customers stays in the closed businesses. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('tailor_measures')->whereIn('business_id', $closed)->delete();
        Schema::hasTable('tailor_order_lines') && DB::table('tailor_order_lines')->whereIn('business_id', $closed)->whereNotNull('figures')->update(['figures' => null]);
    }

    /** Copies in orders that are given out or called off. @param \Closure(\Illuminate\Database\Query\Builder): mixed $which orders */
    private static function clearCopies(\Closure $which): void
    {
        if (Schema::hasTable('tailor_order_lines')) {
            $orders = DB::table('tailor_orders')->whereIn('state', ['delivered', 'cancelled']);
            $which($orders);
            DB::table('tailor_order_lines')->whereNotNull('figures')->whereIn('order_id', $orders->select('id'))->update(['figures' => null]);
        }
    }

    private static function rows(Business $business, string $partyId, ?string $garmentId = null, ?string $who = null): \Illuminate\Database\Eloquent\Builder
    {
        return TailorMeasure::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $partyId)->when($garmentId, fn ($q) => $q->where('garment_id', $garmentId))
            ->when($who !== null, fn ($q) => $q->whereRaw('lower(for_whom) = ?', [mb_strtolower((string) $who)]))->orderByDesc('measured_on')->orderByDesc('created_at')->orderByDesc('id');
    }
}
