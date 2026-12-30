<?php

namespace App\Modules\TailorMeasures\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M62.02 The customer of a tailor: picked, or typed with a name and, on wish,
 * a mobile. Always a party, so the tables of the tailor keep no mobile. A
 * number or a name that is there already is never put on somebody else's
 * account without a question. Added by hand (batch 37).
 */
final class Customers
{
    /** @param array<string, mixed> $data party_id, or name and mobile, same_person @param string $role that he gets; another module may ask for its own (batch 38) @throws TailorException customer, name, same_person, same_name */
    public static function of(Business $business, array $data, string $role = 'customer'): Party
    {
        $parties = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            $party = (Str::isUuid($data['party_id']) ? $parties()->find($data['party_id']) : null) ?? throw new TailorException('tailor_measures.customer', [], 'party_id');
        } else {
            $name = mb_substr(trim((string) ($data['name'] ?? '')), 0, 100);
            $mobile = filled($data['mobile'] ?? null) ? (string) $data['mobile'] : null;
            \App\Modules\Ledger\Support\BooksLock::take((string) $business->getKey()); // batch 51: the business first, then the new customer, whoever writes
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['tailor.customer:'.$business->getKey()]);
            $party = $mobile === null ? null : $parties()->where('mobile', $mobile)->first();

            if ($party !== null && $name !== '' && ! ($data['same_person'] ?? false) && Item::normalizeName((string) $party->name) !== Item::normalizeName($name)) {
                throw new TailorException('tailor_measures.same_person', ['name' => $party->name], 'same_person');
            }

            if ($party === null) {
                if (mb_strlen($name) < 2) {
                    throw new TailorException('tailor_measures.name', [], 'name');
                }
                if ($mobile === null && $parties()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
                    throw new TailorException('tailor_measures.same_name', ['name' => $name], 'name');
                }

                $party = new Party(['name' => $name, 'mobile' => $mobile]);
                $party->forceFill(['business_id' => $business->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: __('tailor_measures.audit.party', ['name' => $party->name], 'bn'), meta: ['roles' => [$role]], business: $business);
            }
        }

        PartyRoles::open($party, $role);

        return $party;
    }

    /** One of this business, or 404. */
    public static function find(Business $business, string $id): Party
    {
        return (Str::isUuid($id) ? Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id) : null) ?? abort(404);
    }
}
