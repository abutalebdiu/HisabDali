<?php

namespace App\Modules\Agents\Support;

use App\Models\Business;
use App\Models\Union;
use App\Models\Upazila;
use App\Modules\Agents\Models\AgentZone;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\ParcelWeight;
use App\Modules\Stock\Support\Num;
use App\Support\Site\Locations;
use App\Support\Site\Unions;
use App\Support\Site\Upazilas;

/**
 * M19.05, M19.06 From where to where an order goes, who works in both
 * places, and what the way costs. An address has no box for the union, so a
 * union is known only when its name stands in the address. Added by hand
 * (batch 17).
 */
final class AgentZones
{
    /**
     * @return array{district: string, from_upazila: string, from_union: ?string, to_upazila: string, to_union: ?string, tier: string, milli_kg: int, fee_paisa: int}|null null when the two are not in one district or an upazila is not known
     */
    public static function route(Business $business, SellerOrder $order): ?array
    {
        $seller = PublicListings::seller($business);
        $district = (string) $order->buyer_district;
        $from = self::name($district, $seller['upazila']);
        $to = self::name($district, $order->buyer_upazila);

        if ($seller['district'] !== $district || $from === null || $to === null) {
            return null;
        }

        $fromUnion = self::unionIn($district, $from, trim($business->address.', '.$seller['store']?->address_line, ', '));
        $toUnion = self::unionIn($district, $to, (string) $order->buyer_address);
        $tier = match (true) {
            $from !== $to => 'district',
            $fromUnion !== null && $fromUnion === $toUnion => 'union',
            default => 'upazila',
        };
        $kg = 0;

        foreach ($order->takenLines() as $line) {
            $own = $line->listing?->weight_kg;
            $kg += $own !== null ? Num::mulDiv(Num::parse((string) $own, 3), Num::parse((string) $line->qty, Num::QTY), 1000)
                : ParcelWeight::ofItem($business, $line->item, Num::parse((string) $line->qty_base, Num::QTY));
        }

        return ['district' => $district, 'from_upazila' => $from, 'from_union' => $fromUnion, 'to_upazila' => $to, 'to_union' => $toUnion, 'tier' => $tier, 'milli_kg' => $kg, 'fee_paisa' => self::fee($tier, $kg)];
    }

    /** Whole taka by zone, and more for every started kg above the free ones. */
    public static function fee(string $tier, int $milliKg): int
    {
        $over = max(0, $milliKg - (int) AgentSettings::get('free_kg') * 1000);

        return ((int) AgentSettings::get('fee_'.$tier) + intdiv($over + 999, 1000) * (int) AgentSettings::get('per_kg')) * 100;
    }

    /** Can this agent fetch there and bring it here? @param array<string, mixed> $route */
    public static function serves(DeliveryAgent $agent, array $route): bool
    {
        return self::zone($agent, $route['district'], $route['from_upazila'], $route['from_union']) !== null
            && self::zone($agent, $route['district'], $route['to_upazila'], $route['to_union']) !== null;
    }

    /** The unions the agent keeps to at the buyer's end when the address does not say which union it is: the seller must look. @return list<string> */
    public static function onlyUnions(DeliveryAgent $agent, array $route): array
    {
        return $route['to_union'] !== null ? [] : array_values((array) self::zone($agent, $route['district'], $route['to_upazila'], null)?->unions);
    }

    /** The Bangla name on the district's list of a name typed any way, or null. */
    public static function name(string $district, ?string $typed): ?string
    {
        foreach (Upazilas::of($district) as $names) {
            if (Locations::sameUpazila($names, $typed)) {
                return $names[0];
            }
        }

        // A former name (batch 50).
        return Upazilas::valid($district, $typed) ? Upazilas::current($district, $typed) : null;
    }

    /**
     * The union of this upazila whose name stands in an address; the longest name wins. Many unions have the name of
     * their upazila or district, which stands at the end of most addresses: such a one counts only as "আমতলী ইউনিয়ন".
     */
    public static function unionIn(string $district, string $upazila, string $address): ?string
    {
        $address = mb_strtolower($address);
        $row = $address === '' ? null : Upazila::findByDistrictKey($district, $upazila);

        if ($row === null) {
            return null;
        }

        $address = Union::nameKey($address);
        $place = Locations::district($district);
        $wider = array_map(fn (?string $n) => trim((string) preg_replace('/\s*(সদর|sadar)$/u', '', Union::nameKey($n))), [$row->name_bn, $row->name_en, $place['bn'] ?? null, $place['en'] ?? null]);
        $stands = function (?string $name) use ($address, $wider): bool {
            $name = Union::nameKey($name);

            return $name !== '' && preg_match('/(?<![\p{L}\p{M}])'.preg_quote($name, '/').(in_array($name, $wider, true) ? '\s*(ইউনিয়ন|ইউপি|union|up\b)' : '').'/u', $address) === 1;
        };

        return Union::query()->where('upazila_id', $row->getKey())->active()->get(['name_bn', 'name_en', 'former_names'])
            ->filter(fn (Union $u) => collect([$u->name_bn, $u->name_en, ...($u->former_names ?? [])])->contains($stands))
            ->sortByDesc(fn (Union $u) => mb_strlen((string) $u->name_bn))->first()?->name_bn;
    }

    private static function zone(DeliveryAgent $agent, string $district, string $upazila, ?string $union): ?AgentZone
    {
        return $agent->zones->first(fn (AgentZone $z) => $z->district === $district && Upazilas::current($district, $z->upazila) === $upazila
            && ($union === null || (array) $z->unions === [] || in_array(self::plain($union), array_map(fn ($typed) => self::plain(Unions::current($district, $upazila, self::plain((string) $typed))), (array) $z->unions), true)));
    }

    /** "কুল্লা ইউনিয়ন" and "কুল্লা" are one. */
    private static function plain(string $union): string
    {
        return trim(mb_strtolower((string) preg_replace('/\s*(ইউনিয়ন|ইউনিয়ন|পৌরসভা|union|pourashava)\s*$/iu', '', $union)));
    }
}
