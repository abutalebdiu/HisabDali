<?php

namespace App\Modules\SalonPackages\Support;

use App\Models\Business;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M42.03 The customer of a bill, a package or a card: picked, or typed with
 * a name and a mobile. A number that is written down already belongs to that
 * person; another name with it is asked about, never put on somebody else's
 * account. Added by hand (batch 26).
 */
final class Buyers
{
    /**
     * @param  array<string, mixed>  $data  party_id, or new_name and new_mobile
     *
     * @throws PlanException party, party_name, party_other
     */
    public static function of(Business $business, array $data): ?Party
    {
        $id = (string) $business->getKey();
        $find = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $id)->where('status', Party::ACTIVE);
        [$name, $mobile] = [trim((string) ($data['new_name'] ?? '')), blank($data['new_mobile'] ?? null) ? null : (string) $data['new_mobile']];

        if (filled($data['party_id'] ?? null)) {
            $party = Str::isUuid($data['party_id']) ? $find()->find($data['party_id']) : null;
            $party ?? throw new PlanException('party', [], 'party_id');
        } elseif ($mobile === null) {
            // Only a name is no account: two people can have the same.
            return null;
        } else {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['salon.buyer:'.$id]);

            if (($party = $find()->where('mobile', $mobile)->first()) !== null) {
                if ($name !== '' && self::flat($name) !== self::flat((string) $party->name)) {
                    throw new PlanException('party_other', ['name' => $party->name], 'new_mobile');
                }
            } elseif (mb_strlen($name) < 2) {
                throw new PlanException('party_name', [], 'new_name');
            } else {
                $party = new Party(['name' => mb_substr($name, 0, 100), 'mobile' => $mobile]);
                $party->forceFill(['business_id' => $id])->save();
                Audit::record('core.party.party.created', $party, summary: __('salon_packages.audit.party', ['name' => $party->name], 'bn'), meta: ['roles' => ['customer']], business: $business);
            }
        }

        CategoryVouchers::giveRole((string) $party->getKey(), 'customer');

        return $party;
    }

    /** Customers to pick from, with the last three digits only. @return array<string, string> */
    public static function options(Business $business): array
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)
            ->whereHas('roles', fn ($q) => $q->where('role_key', 'customer'))->orderBy('name')->get(['id', 'name', 'mobile'])
            ->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => self::shown($p)])->all();
    }

    /** "সালমা আক্তার · …৩৪৪" */
    public static function shown(Party $party): string
    {
        return $party->name.(filled($party->mobile) ? ' · …'.Display::number(substr((string) $party->mobile, -3)) : '');
    }

    /** People of the salon by a piece of the name or the number. @return \Illuminate\Support\Collection<int, Party> */
    public static function search(Business $business, string $term, int $limit = 10): \Illuminate\Support\Collection
    {
        $term = trim($term);
        $digits = ltrim(preg_replace('/\D/', '', \App\Support\BanglaInput::digits($term)) ?? '', '0');
        $like = '%'.addcslashes(mb_strtolower($term), '\\%_').'%';

        return mb_strlen($term) < 2 ? collect() : Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)
            ->where(fn ($q) => $q->whereRaw('lower(name) like ?', [$like])->when(strlen($digits) >= 4, fn ($q) => $q->orWhere('mobile', 'like', '%'.$digits.'%')))
            ->orderBy('name')->limit($limit)->get();
    }

    private static function flat(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)) ?? $name);
    }
}
