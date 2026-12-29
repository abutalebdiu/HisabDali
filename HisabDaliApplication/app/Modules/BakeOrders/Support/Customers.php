<?php

namespace App\Modules\BakeOrders\Support;

use App\Models\Business;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use App\Support\Display;

/** M67.03, M67.04 The customer on the telephone: one from the list, or a new name with a mobile. Somebody with this mobile is that customer; a name alone that is there already has to be chosen, two people may have one name. Inside a transaction that holds the business. Added by hand (batch 40). */
final class Customers
{
    /** $data: party_id, or party_name and party_mobile. @param array<string, mixed> $data @throws BakeOrderException party, same_name */
    public static function pick(Business $b, array $data, string $source): Party
    {
        $mine = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            $party = $mine()->find($data['party_id']) ?? throw new BakeOrderException('party', [], 'party_id');
            CategoryVouchers::giveRole((string) $party->getKey(), 'customer');

            return $party;
        }

        $name = trim((string) ($data['party_name'] ?? ''));
        $mobile = ($data['party_mobile'] ?? null) ?: null;
        $name === '' && throw new BakeOrderException('party', [], 'party_id');
        $party = $mobile === null ? null : $mine()->where('mobile', $mobile)->first();
        $mobile === null && $mine()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists() && throw new BakeOrderException('same_name', ['name' => $name], 'party_name');

        if ($party === null) {
            $party = new Party(['name' => $name, 'mobile' => $mobile]);
            $party->forceFill(['business_id' => $b->getKey()])->save();
            Audit::record('core.party.party.created', $party, summary: (string) __('bake_orders.audit.party', ['name' => $name], 'bn'), meta: ['source' => $source], business: $b);
        }

        CategoryVouchers::giveRole((string) $party->getKey(), 'customer');

        return $party;
    }

    /** Customers to choose from. @return array<string, string> */
    public static function options(?string $keep = null): array
    {
        return Party::query()->pickable($keep)->orderBy('name')->limit(1000)->get(['id', 'name', 'mobile'])->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all();
    }
}
