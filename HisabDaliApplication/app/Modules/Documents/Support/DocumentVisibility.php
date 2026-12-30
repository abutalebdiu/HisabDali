<?php

namespace App\Modules\Documents\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Membership;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\Parties\Models\Party;
use App\Modules\RentTerms\Support\Deeds;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * M34 Which documents of a business a person may see in a list: papers
 * follow the view key of the record they belong to (FR-M34.01-05). One
 * place for the documents page, the expiry page and the dashboard card.
 * Added by hand (batch 11; moved out of DocumentController).
 *
 * $holds answers "does this person hold this key?": fn ($key) =>
 * Access::allows($key) for the signed-in person, or ReportAccess::holds()
 * for a card.
 */
final class DocumentVisibility
{
    /** Owner types whose papers the person may see. @param  Closure(string): bool  $holds @return list<string> */
    public static function types(Closure $holds): array
    {
        $types = [];

        if ($holds('core.business.profile.view') || $holds('agri.farm.farm.view')) {
            $types[] = 'business';
        }
        // Batch 30 (M48.07): the land of a mosque has a key of its own; limit() says which assets.
        if ($holds('agri.farm.plot.view') || $holds('core.asset.asset.view') || $holds('community.mosque.asset.view')) {
            $types[] = 'asset';
        }
        if ($holds('core.party.party.view')) {
            $types[] = 'party';
        }
        if ($holds('core.business.member.view')) {
            $types[] = 'staff';
        }
        // Batch 18 (M79.01).
        if ($holds('hr.employee.view')) {
            $types[] = 'employee';
        }
        // Batch 27 (M44.02).
        if ($holds('service.travel.traveller.view')) {
            $types[] = 'traveller';
        }
        // Batch 31 (M49.06).
        if (array_filter(CommunityAccess::MODULES, fn (string $start) => $holds($start.'.meeting.view')) !== []) {
            $types[] = 'meeting';
        }

        return $types;
    }

    /** @param  Closure(string): bool  $holds */
    public static function limit(Builder $query, Closure $holds, string $businessId): Builder
    {
        $types = self::types($holds);

        // Batch 31 (M49.06): roles hold the keys of all four kinds of business, but only the one of a module that is on counts.
        if (in_array('meeting', $types, true)) {
            $on = array_intersect_key(CommunityAccess::MODULES, array_flip(Business::query()->find($businessId)?->enabledModules() ?? []));
            array_filter($on, fn (string $start) => $holds($start.'.meeting.view')) === [] && $types = array_values(array_diff($types, ['meeting']));
        }

        $query->whereIn('documentable_type', $types === [] ? ['-'] : $types);
        in_array('party', $types, true) ? self::limitParties($query, $holds, $businessId) : IdentityDocs::limit($query, $holds);

        $land = $holds('agri.farm.plot.view');
        $other = $holds('core.asset.asset.view');

        // Batch 30 (M48.07): the papers of the land and buildings of a mosque follow the key of its assets.
        [$kinds, $land] = \App\Modules\MosqueAssets\Support\AssetPapers::on($businessId)
            ? [\App\Modules\MosqueAssets\Models\MosqueAsset::PLACES, $holds(\App\Modules\MosqueAssets\Support\AssetPapers::KEY)] : [['land'], $land];

        if (! in_array('asset', $types, true) || ($land && $other)) {
            return $query;
        }

        // Only plots, or only other assets.
        return $query->where(function (Builder $q) use ($land, $other, $kinds, $businessId) {
            $q->where('documentable_type', '!=', 'asset');
            ($land || $other) && $q->orWhereIn('documentable_id', Asset::query()->withoutGlobalScope('business')->select('id')->where('business_id', $businessId)
                ->when($land, fn ($a) => $a->whereIn('asset_type', $kinds), fn ($a) => $a->whereNotIn('asset_type', $kinds)));
        });
    }

    /**
     * Batch 34 (M55.01, M55.02): papers of people who are here only for a role the reader may not see (Party::PRIVATE_ROLES), and the scan of
     * an agreement with a tenant for who may not see agreements, are left out.
     *
     * @param  Closure(string): bool  $holds
     */
    public static function limitParties(Builder $query, Closure $holds, string $businessId): Builder
    {
        $keys = self::partyKeys($holds);
        $business = Business::query()->find($businessId);

        if (Party::hiddenRoles($keys, $business) !== []) {
            $query->where(fn (Builder $q) => $q->where('documentable_type', '!=', 'party')
                ->orWhereIn('documentable_id', Party::query()->withoutGlobalScope('business')->select('parties.id')->where('parties.business_id', $businessId)->shown($keys, $business)));
        }

        // Batch 51: copies of identity papers.
        return IdentityDocs::limit(Deeds::limit($query, $holds), $holds);
    }

    /** The keys of private roles this person holds, for Party::shown(). @param  Closure(string): bool  $holds @return list<string> */
    public static function partyKeys(Closure $holds): array
    {
        return array_values(array_filter(array_unique(array_merge(...array_map(array_values(...), array_values(Party::PRIVATE_ROLES)))), $holds));
    }

    /** Leave out papers of a sold or archived asset, an archived party or a staff member who left: nobody renews them. */
    public static function openOwners(Builder $query, string $businessId): Builder
    {
        $gone = [
            'asset' => Asset::query()->withoutGlobalScope('business')->select('id')->where('business_id', $businessId)->where('status', '!=', Asset::ACTIVE),
            'party' => Party::query()->withoutGlobalScope('business')->select('id')->where('business_id', $businessId)->where('status', Party::ARCHIVED),
            'staff' => Membership::query()->withoutGlobalScope('business')->select('id')->where('business_id', $businessId)->where('status', Membership::REMOVED),
            'employee' => \App\Modules\Hr\Models\Employee::query()->withoutGlobalScope('business')->select('id')->where('business_id', $businessId)->where('state', \App\Modules\Hr\Models\Employee::LEFT),
            'traveller' => \App\Modules\Travellers\Models\Traveller::query()->withoutGlobalScope('business')->select('id')->where('business_id', $businessId)->where('active', false),
        ];

        foreach ($gone as $type => $ids) {
            $query->where(fn (Builder $q) => $q->where('documentable_type', '!=', $type)->orWhereNotIn('documentable_id', $ids));
        }

        return $query;
    }
}
