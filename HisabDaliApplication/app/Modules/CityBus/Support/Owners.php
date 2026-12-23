<?php

namespace App\Modules\CityBus\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\CityBus\Models\BusOwner;
use App\Modules\CityBus\Models\BusShare;
use App\Modules\CityBus\Models\BusTerms;
use App\Modules\Parties\Models\Party;
use App\Modules\Trips\Support\TripPeople;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M40.03 Whose a bus is: the only writer of bus_terms and bus_owners. The
 * shares are hundredths of a percent and come to 100% together; what the
 * others do not have is the business's own. A change counts from a day on and
 * is a new row; it never reaches into a time that was shared. Added by hand
 * (batch 26).
 */
final class Owners
{
    /**
     * @param  array{from_on: string, owners: list<array{party_id: ?string, name: ?string, mobile: ?string, bp: int, at: int}>, fee_kind: string, fee_paisa: int, fee_bp: int, note: ?string}  $data  at = the row of the form
     *
     * @throws BusException vehicle, from_shared, from_taken, owner_twice, too_much, nobody
     */
    public static function set(Business $business, string $assetId, array $data, string $userId): BusTerms
    {
        return DB::transaction(function () use ($business, $assetId, $data, $userId) {
            $asset = self::bus($business, $assetId);
            $last = self::lastShared($assetId);

            if ($last !== null && $data['from_on'] <= $last) {
                throw BusException::share('from_shared', ['day' => Display::date(CarbonImmutable::parse($last))], 'from_on');
            }
            if (BusTerms::query()->withoutGlobalScope('business')->where('asset_id', $assetId)->where('from_on', $data['from_on'])->exists()) {
                throw BusException::share('from_taken', [], 'from_on');
            }

            $parts = [];

            foreach ($data['owners'] as $owner) {
                $field = 'owners.'.$owner['at'];
                $party = (string) (blank($owner['party_id']) ? TripPeople::find($business, $owner, 'supplier', $field.'.name') : self::party($business, $owner['party_id'], $field.'.party_id'))->getKey();

                if (isset($parts[$party])) {
                    throw BusException::share('owner_twice', [], $field.'.party_id');
                }

                $parts[$party] = $owner['bp'];
            }

            $others = array_sum($parts);

            if ($others > 10000) {
                throw BusException::share('too_much', ['percent' => self::percent($others)], 'owners');
            }

            $terms = new BusTerms;
            $terms->forceFill(['business_id' => $business->getKey(), 'asset_id' => $assetId, 'from_on' => $data['from_on'], 'fee_kind' => $data['fee_kind'], 'fee_paisa' => $data['fee_kind'] === BusTerms::DAY ? $data['fee_paisa'] : 0,
                'fee_bp' => $data['fee_kind'] === BusTerms::PERCENT ? $data['fee_bp'] : 0, 'note' => $data['note'], 'created_by' => $userId])->save();
            $terms->setRelation('asset', $asset);

            foreach (['' => 10000 - $others] + $parts as $party => $bp) {
                (new BusOwner)->forceFill(['business_id' => $business->getKey(), 'bus_terms_id' => $terms->getKey(), 'party_id' => $party === '' ? null : $party, 'percent_bp' => $bp])->save();
            }

            Audit::record('transport.city_bus.terms.created', $terms, summary: __('bus_shares.audit.terms', ['terms' => $terms->auditLabel()], 'bn'),
                meta: ['own_bp' => 10000 - $others, 'others_bp' => array_values($parts), 'fee' => $data['fee_kind']], business: $business);

            return $terms->load('owners.party');
        });
    }

    /** Written wrongly and never used for a sharing that stands. @throws BusException terms_used */
    public static function drop(BusTerms $terms): void
    {
        DB::transaction(function () use ($terms) {
            Sheets::lock((string) $terms->asset_id);

            if (BusShare::query()->withoutGlobalScope('business')->standing()->where('asset_id', $terms->asset_id)->where('to_on', '>=', $terms->from_on->toDateString())->exists()) {
                throw BusException::share('terms_used', [], 'terms');
            }

            Audit::record('transport.city_bus.terms.dropped', $terms, summary: __('bus_shares.audit.terms_dropped', ['terms' => $terms->auditLabel()], 'bn'), business: (string) $terms->business_id);
            $terms->delete();
        });
    }

    /** What counts on a day, or null. */
    public static function on(string $assetId, string $day): ?BusTerms
    {
        return BusTerms::query()->withoutGlobalScope('business')->where('asset_id', $assetId)->where('from_on', '<=', $day)->orderByDesc('from_on')->with('owners.party')->first();
    }

    /** All rows of the buses, the newest first. @return Collection<string, Collection<int, BusTerms>> by asset id */
    public static function all(string $businessId): Collection
    {
        return BusTerms::query()->withoutGlobalScope('business')->where('business_id', $businessId)->with(['owners.party', 'asset'])->orderByDesc('from_on')->get()->groupBy(fn (BusTerms $t) => (string) $t->asset_id);
    }

    /** The last day of the bus that was shared, or null. */
    public static function lastShared(string $assetId): ?string
    {
        $day = BusShare::query()->withoutGlobalScope('business')->standing()->where('asset_id', $assetId)->max('to_on');

        return $day === null ? null : substr((string) $day, 0, 10);
    }

    /** "33.33%" in the digits of the page. */
    public static function percent(int $bp): string
    {
        return Display::digits(rtrim(rtrim(number_format($bp / 100, 2, '.', ''), '0'), '.')).'%';
    }

    /** @throws BusException vehicle */
    public static function bus(Business $business, string $assetId): Asset
    {
        $asset = Asset::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->ofType(Vehicles::TYPE)->whereKey($assetId)->lockForUpdate()->first();

        return $asset ?? throw new BusException('vehicle', [], 'asset_id');
    }

    /** An owner keeps the roles he has. @throws BusException owner */
    private static function party(Business $business, string $id, string $field): Party
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->find($id) ?? throw BusException::share('owner', [], $field);
    }
}
