<?php

namespace App\Modules\PressRates\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M46 Who a job or an estimate is for: a customer with an account, or a name
 * (and mobile) that is not one yet. Added by hand (batch 28).
 */
final class PressCustomers
{
    /**
     * @param  array<string, mixed>  $data  party_id, or customer_name and mobile
     * @param  bool  $make  a mobile that nobody has yet makes a customer
     * @param  bool  $needed  without a name it is refused
     * @return array{party_id: ?string, customer_name: ?string, mobile: ?string}
     *
     * @throws PressException customer, name, mobile_other
     */
    public static function of(Business $business, array $data, bool $make, bool $needed): array
    {
        $parties = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($data['customer_name'] ?? '')));
        $mobile = blank($data['mobile'] ?? null) ? null : (string) $data['mobile'];

        if (filled($data['party_id'] ?? null)) {
            $party = (Str::isUuid($data['party_id']) ? $parties()->find($data['party_id']) : null) ?? throw new PressException('customer', [], 'party_id');
        } else {
            $party = null;

            if ($mobile !== null) {
                $make && DB::select('select pg_advisory_xact_lock(hashtext(?))', ['press.customer:'.$business->getKey()]);
                $party = $parties()->where('mobile', $mobile)->first();

                if ($party !== null && $name !== '' && self::flat($name) !== self::flat((string) $party->name)) {
                    throw new PressException('mobile_other', ['name' => (string) $party->name], 'customer_name');
                }
            }

            if ($party === null && $name === '' && ($needed || $mobile !== null)) {
                throw new PressException('name', [], 'customer_name');
            }

            if ($party === null && $make && $mobile !== null) {
                $party = new Party(['name' => mb_substr($name, 0, 100), 'mobile' => $mobile]);
                $party->forceFill(['business_id' => $business->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: __('press_jobs.audit.party', ['name' => $party->name], 'bn'), meta: ['roles' => ['customer']], business: $business);
            }
        }

        if ($party === null) {
            return ['party_id' => null, 'customer_name' => $name === '' ? null : mb_substr($name, 0, 100), 'mobile' => $mobile];
        }

        $make && PartyRoles::open($party, 'customer');

        return ['party_id' => (string) $party->getKey(), 'customer_name' => (string) $party->name, 'mobile' => $party->mobile];
    }

    private static function flat(string $name): string
    {
        return mb_strtolower((string) preg_replace('/[\s.]+/u', '', $name));
    }
}
