<?php

namespace App\Modules\CoopSavings\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** M49.02 Members with what they save, what has not come yet and the fine proposed: for the sheet, the paper and the list of dues. It only reads. Added by hand (batch 30). */
final class SheetList
{
    /** Members on one page: the form of a page must stay under the number of fields a server takes. */
    public const PAGE = 100;

    /** Members of now by number, searched by name or number, of one group ("none" = in no group). */
    public static function query(Business $business, ?string $group, string $words): Builder
    {
        $number = Savings::numberOf($words);

        return Members::query($business)
            ->when($group === 'none', fn (Builder $q) => $q->whereNull('coop_members.group_id'))
            ->when($group !== null && $group !== 'none', fn (Builder $q) => $q->where('coop_members.group_id', $group))
            ->when($words !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereRaw('lower(parties.name) like ?', ['%'.addcslashes(mb_strtolower($words), '%_\\').'%'])->when($number !== null, fn (Builder $n) => $n->orWhere('community_people.number', $number))));
    }

    /** One page of the sheet. @return LengthAwarePaginator<int, object> */
    public static function page(Business $business, string $day, ?string $group, string $words): LengthAwarePaginator
    {
        $page = self::query($business, $group, $words)->paginate(self::PAGE)->withQueryString();

        return $page->setCollection(self::rows($business, $page->getCollection(), $day));
    }

    /**
     * What stands in the sheet for each member.
     *
     * @param  Collection<int, Party>  $people
     * @return Collection<int, object{id: string, name: string, number: ?int, group: ?string, party: Party, state: ?array<string, mixed>, second: ?array<string, mixed>, ask: int, ask_second: int, fine: array{paisa: int, until: ?string, times: int}, balance: int}>
     */
    public static function rows(Business $business, Collection $people, string $day): Collection
    {
        $ids = $people->map(fn (Party $p) => (string) $p->getKey())->values()->all();
        $states = Savings::states($business, $ids, $day);
        $balances = Savings::balances($business, $ids);
        $rule = Fines::rule($business);

        return $people->map(function (Party $p) use ($states, $balances, $rule, $day) {
            $id = (string) $p->getKey();
            [$main, $second] = [$states[$id][Savings::MAIN] ?? null, $states[$id][Savings::SECOND] ?? null];

            return (object) ['id' => $id, 'name' => (string) $p->name, 'number' => $p->member_number, 'group' => $p->member_group_id === null ? null : (string) $p->member_group_id, 'party' => $p, 'state' => $main, 'second' => $second,
                'ask' => Savings::ask($main, $day), 'ask_second' => Savings::ask($second, $day), 'fine' => Fines::ask($rule, $main, $day), 'balance' => $balances[$id] ?? 0];
        })->values();
    }

    /** Members whose savings have not all come, the oldest first. @return Collection<int, object> */
    public static function dues(Business $business, string $day, ?string $group = null, string $words = ''): Collection
    {
        return self::rows($business, self::query($business, $group, $words)->get(), $day)->filter(fn (object $r) => ($r->state['owed'] ?? 0) + ($r->second['owed'] ?? 0) > 0)
            ->each(fn (object $r) => $r->since = min(array_filter([$r->state['unpaid'][0]['day'] ?? null, $r->second['unpaid'][0]['day'] ?? null])))
            ->each(fn (object $r) => $r->owed = ($r->state['owed'] ?? 0) + ($r->second['owed'] ?? 0))
            ->sortBy(fn (object $r) => [$r->since, $r->number ?? PHP_INT_MAX])->values();
    }

    /** "৳২০০ প্রতি সপ্তাহে" */
    public static function rate(?Schedule $plan): string
    {
        return $plan === null ? (string) __('coop_savings.no_rate') : (string) __('coop_savings.rate.'.DuePlans::freq($plan), ['sum' => self::sum((int) $plan->amount_paisa)]);
    }

    /** Whole taka without ".00", as people say it. */
    public static function sum(int $paisa): string
    {
        return preg_replace('/\.(00|০০)$/u', '', Display::money($paisa / 100));
    }

    public static function date(?string $day): string
    {
        return $day === null ? '' : Display::date(CarbonImmutable::parse($day));
    }
}
