<?php

namespace App\Modules\Documents\Support;

use App\Models\Asset;
use App\Models\Membership;
use App\Modules\Parties\Models\Party;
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
        if ($holds('agri.farm.plot.view') || $holds('core.asset.asset.view')) {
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

        return $types;
    }

    /** @param  Closure(string): bool  $holds */
    public static function limit(Builder $query, Closure $holds, string $businessId): Builder
    {
        $types = self::types($holds);
        $query->whereIn('documentable_type', $types === [] ? ['-'] : $types);

        $land = $holds('agri.farm.plot.view');
        $other = $holds('core.asset.asset.view');

        if (! in_array('asset', $types, true) || ($land && $other)) {
            return $query;
        }

        // Only plots, or only other assets.
        return $query->where(function (Builder $q) use ($land, $businessId) {
            $q->where('documentable_type', '!=', 'asset')
                ->orWhereIn('documentable_id', Asset::query()->withoutGlobalScope('business')->select('id')->where('business_id', $businessId)
                    ->when($land, fn ($a) => $a->where('asset_type', 'land'), fn ($a) => $a->where('asset_type', '!=', 'land')));
        });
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
