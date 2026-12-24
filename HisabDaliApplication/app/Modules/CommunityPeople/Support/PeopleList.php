<?php

namespace App\Modules\CommunityPeople\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M48.01 The lists of members and donors: page, search, paper and Excel. The nameless giver is on none. Added by hand (batch 29). */
final class PeopleList
{
    /** Parties on a list: those of now, or those of before. */
    public static function query(Business $business, string $kind, bool $former = false): Builder
    {
        $until = 'community_people.'.$kind.'_until';

        return Party::query()->withoutGlobalScope('business')->select('parties.*')->where('parties.business_id', $business->getKey())
            ->join('party_roles', fn ($j) => $j->on('party_roles.party_id', '=', 'parties.id')->where('party_roles.role_key', $kind))
            ->leftJoin('community_people', 'community_people.party_id', '=', 'parties.id')
            ->whereRaw('coalesce(community_people.nameless, false) = false')
            ->when(! $former, fn (Builder $q) => $q->whereNull('party_roles.archived_at')->whereNull($until)->where('parties.status', Party::ACTIVE))
            ->when($former, fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNotNull('party_roles.archived_at')->orWhereNotNull($until)->orWhere('parties.status', '!=', Party::ACTIVE)))
            ->when($kind === People::MEMBER, fn (Builder $q) => $q->orderByRaw('community_people.number asc nulls last'))
            ->orderBy('parties.name')->orderBy('parties.id');
    }

    /** By name, village, number of a member, and by the last digits of the mobile for whoever may see it. */
    public static function search(Builder $query, string $kind, string $words, bool $mobiles): Builder
    {
        if ($words === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($words), '%_\\').'%';
        $digits = (string) preg_replace('/[\s\-+]+/', '', (string) BanglaInput::digits($words));

        return $query->where(function (Builder $q) use ($like, $digits, $kind, $mobiles) {
            $q->whereRaw('lower(parties.name) like ?', [$like])->orWhereRaw('lower(parties.village) like ?', [$like]);

            if (ctype_digit($digits)) {
                $kind === People::MEMBER && strlen($digits) <= 6 && $q->orWhere('community_people.number', (int) $digits);
                $mobiles && strlen($digits) >= 3 && strlen($digits) <= 13 && $q->orWhere('parties.mobile', 'like', '%'.preg_replace('/^(?:88)?0(?=1\d{9}$)/', '', $digits));
            }
        });
    }

    /** What is written beside each party. @param iterable<Party> $parties @return Collection<string, CommunityPerson> */
    public static function beside(iterable $parties): Collection
    {
        return CommunityPerson::query()->withoutGlobalScope('business')->whereIn('party_id', collect($parties)->map(fn (Party $p) => $p->getKey())->all())->get()->keyBy(fn (CommunityPerson $c) => (string) $c->party_id);
    }

    /** "01711000461" as people write it. */
    public static function mobile(?string $mobile): string
    {
        return $mobile === null ? '' : Display::digits((string) preg_replace('/^\+88/', '', $mobile));
    }

    /** Columns of the paper and the file. @return list<string> */
    public static function columns(string $kind, bool $mobiles): array
    {
        return array_values(array_filter([$kind === People::MEMBER ? 'number' : 'no', 'name', 'village', $mobiles ? 'mobile' : null, 'since', $kind === People::DONOR ? 'show_name' : null]));
    }

    /** Rows of the paper and the file, ready to show. @return list<array<string, string>> */
    public static function rows(Business $business, string $kind, bool $mobiles): array
    {
        $parties = self::query($business, $kind)->get();
        $beside = self::beside($parties);

        return $parties->values()->map(function (Party $p, int $i) use ($beside, $kind, $mobiles) {
            $c = $beside->get((string) $p->getKey());

            return [
                'no' => Display::number($i + 1), 'number' => Display::number($c?->number), 'name' => (string) $p->name, 'village' => (string) ($p->village ?: $p->address), 'mobile' => $mobiles ? self::mobile($p->mobile) : '',
                'since' => Display::date($c?->{$kind.'_since'}), 'show_name' => __($c?->show_name ? 'ui.yes' : 'ui.no'),
            ];
        })->all();
    }

    /** Written down when a list leaves the page: how many people, with mobiles or not. */
    public static function left(Business $business, string $kind, string $how, bool $mobiles, int $people): void
    {
        Audit::record(People::auditStart((string) $business->getKey()).'.'.$kind.'.'.$how, $business, summary: __('community_people.audit.'.$how.'.'.($mobiles ? 'mobiles' : 'plain'), ['list' => __('community_people.titles.'.$kind, [], 'bn'), 'n' => Display::number($people)], 'bn'), meta: ['people' => $people, 'mobiles' => $mobiles], business: $business);
    }

    public static function excel(Business $business, User $user, string $kind, bool $mobiles): Response
    {
        $rows = self::rows($business, $kind, $mobiles);
        self::left($business, $kind, 'exported', $mobiles, count($rows));

        return ReportExport::excel([
            'business' => $business, 'user' => $user, 'title' => (string) __('community_people.titles.'.$kind), 'period' => ReportPeriod::make('today', default: 'today'),
            'columns' => array_map(fn (string $key) => ['key' => $key, 'label' => (string) __('community_people.columns.'.$key)], self::columns($kind, $mobiles)),
            'rows' => $rows, 'totals' => null, 'filters' => [],
        ], $kind === People::MEMBER ? 'members.xlsx' : 'donors.xlsx');
    }
}
