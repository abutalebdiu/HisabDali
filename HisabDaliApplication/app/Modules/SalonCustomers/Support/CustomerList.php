<?php

namespace App\Modules\SalonCustomers\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * M42.06 The customers of a salon: everybody with a bill, a visit, a
 * package, a card or a note, with the last visit, how often and what the
 * bills came to. Added by hand (batch 26).
 */
final class CustomerList
{
    public const SORTS = ['last', 'visits', 'paisa', 'name'];

    /** Rows are parties with visits, last_day and paisa (null = never here). @return Builder<Party> */
    public static function query(Business $business, string $search = '', ?int $away = null, string $sort = 'last'): Builder
    {
        $id = $business->getKey();
        $query = Party::query()->withoutGlobalScope('business')->where('parties.business_id', $id)->where('parties.status', Party::ACTIVE)
            ->leftJoinSub(Seen::sums($business), 'seen', 'seen.party_id', '=', 'parties.id')
            ->select('parties.*', 'seen.visits', 'seen.last_day', 'seen.paisa')
            ->where(function (Builder $q) use ($id) {
                $q->whereNotNull('seen.party_id');

                foreach (['appointments', 'salon_packages', 'salon_cards', 'salon_customers'] as $table) {
                    $q->orWhereExists(fn ($e) => $e->selectRaw('1')->from($table)->where($table.'.business_id', $id)->whereColumn($table.'.party_id', 'parties.id'));
                }
            })
            ->search($search)
            ->when($away !== null, fn (Builder $q) => $q->where('seen.last_day', '<=', CarbonImmutable::now('Asia/Dhaka')->subDays($away)->toDateString()));

        match ($sort) {
            'name' => $query->orderBy('parties.name'),
            'visits', 'paisa' => $query->orderByRaw('seen.'.$sort.' DESC NULLS LAST'),
            default => $query->orderByRaw('seen.last_day DESC NULLS LAST'),
        };

        return $query->orderBy('parties.name')->orderBy('parties.id');
    }
}
