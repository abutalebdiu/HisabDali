<?php

namespace App\Modules\Trips\Support;

use App\Models\Business;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use Illuminate\Support\Str;

/** M39.04 The customer of a load, or who a cost is owed to: chosen from the parties, found by the mobile, or made new. Added by hand (batch 24). */
final class TripPeople
{
    /**
     * @param  array{party_id?: ?string, name?: ?string, mobile?: ?string}  $who
     * @param  string  $role  customer or supplier; given when the party lacks it
     * @param  string  $field  where a refusal is shown; the name box is <field>_name
     *
     * @throws TripException party, party_needed, party_name
     */
    public static function find(Business $business, array $who, string $role, string $field = 'party_id'): Party
    {
        $id = (string) $business->getKey();

        if (! blank($who['party_id'] ?? null)) {
            $party = Str::isUuid($who['party_id']) ? Party::query()->withoutGlobalScope('business')->where('business_id', $id)->where('status', Party::ACTIVE)->find($who['party_id']) : null;
            $party ?? throw new TripException('party', [], $field);
        } else {
            $name = trim((string) ($who['name'] ?? ''));
            $mobile = blank($who['mobile'] ?? null) ? null : (string) $who['mobile'];

            if ($name === '' && $mobile === null) {
                throw new TripException('party_needed', [], $field);
            }

            $party = $mobile === null ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $id)->where('mobile', $mobile)->where('status', Party::ACTIVE)->first();

            if ($party === null) {
                if (mb_strlen($name) < 2) {
                    throw new TripException('party_name', [], $field);
                }

                $party = new Party(['name' => $name, 'mobile' => $mobile]);
                $party->forceFill(['business_id' => $id])->save();
                Audit::record('core.party.party.created', $party, summary: __('trips.audit.party', ['name' => $name], 'bn'), meta: ['roles' => [$role]], business: $business);
            }
        }

        CategoryVouchers::giveRole((string) $party->getKey(), $role);

        return $party;
    }

    /** Parties to choose from; customers (or suppliers) first. No number is shown. @return array<string, string> */
    public static function options(string $businessId, string $role = 'customer'): array
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('status', Party::ACTIVE)
            ->withExists(['roles as first_ones' => fn ($q) => $q->where('role_key', $role)])->orderByDesc('first_ones')->orderBy('name')
            ->get(['id', 'name'])->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => (string) $p->name])->all();
    }
}
