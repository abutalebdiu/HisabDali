<?php

namespace App\Modules\CoopMembers\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\CoopMembers\Models\CoopMember;
use App\Modules\CoopMembers\Models\CoopShareMove;
use App\Modules\CoopMembers\Support\Types\CoopJoinType;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** M49.01 Reading for paper, Excel and the member's page: the list, the register of shares, and what was written of one member. Added by hand (batch 30). */
final class MemberList
{
    /** Columns of the list. @return list<string> */
    public static function columns(bool $mobiles): array
    {
        return array_values(array_filter(['number', 'name', 'guardian', 'village', $mobiles ? 'mobile' : null, 'group', 'since', 'shares']));
    }

    /** Members of now, ready to show. @return list<array<string, string>> */
    public static function rows(Business $business, bool $mobiles): array
    {
        $parties = Members::active($business);
        $beside = PeopleList::beside($parties);
        $rows = CoopMember::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with('group')->get()->keyBy(fn (CoopMember $m) => (string) $m->party_id);
        $shares = Shares::all($business);

        return $parties->map(fn (Party $p) => [
            'number' => Display::number($p->member_number), 'name' => (string) $p->name, 'guardian' => (string) ($rows[(string) $p->getKey()]->guardian ?? ''), 'village' => (string) ($p->village ?: $p->address), 'mobile' => $mobiles ? PeopleList::mobile($p->mobile) : '',
            'group' => (string) ($rows[(string) $p->getKey()]?->group?->name ?? ''), 'since' => Display::date($beside->get((string) $p->getKey())?->member_since), 'shares' => Display::number($shares[(string) $p->getKey()]['count'] ?? 0),
        ])->all();
    }

    public static function excel(Business $business, User $user, bool $mobiles): Response
    {
        $rows = self::rows($business, $mobiles);
        self::left($business, 'list_exported', count($rows), $mobiles);

        return self::file($business, $user, (string) __('coop_members.title'), self::columns($mobiles), $rows, 'members.xlsx');
    }

    /** The register of shares: everybody who holds one, members of before too. @return array{rows: list<array<string, mixed>>, count: int, paisa: int, value: int} */
    public static function register(Business $business): array
    {
        $shares = array_filter(Shares::all($business), fn (array $s) => $s['count'] !== 0 || $s['paisa'] !== 0);
        $total = array_sum(array_column($shares, 'count'));
        $numbers = DB::table('community_people')->where('business_id', $business->getKey())->whereIn('party_id', array_keys($shares))->pluck('number', 'party_id');
        $rows = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_keys($shares))->get()
            ->map(fn (Party $p) => $shares[(string) $p->getKey()] + ['party' => $p, 'number' => $numbers[(string) $p->getKey()] ?? null, 'part' => $total > 0 ? intdiv($shares[(string) $p->getKey()]['count'] * 1000, $total) / 10 : 0])
            ->sortBy([fn ($a, $b) => ($a['number'] ?? PHP_INT_MAX) <=> ($b['number'] ?? PHP_INT_MAX), fn ($a, $b) => $a['party']->name <=> $b['party']->name])->values()->all();

        return ['rows' => $rows, 'count' => $total, 'paisa' => array_sum(array_column($shares, 'paisa')), 'value' => array_sum(array_column($shares, 'value'))];
    }

    public const REGISTER = ['number', 'name', 'shares', 'part', 'value', 'paid', 'due'];

    /** The register as words. @param array<string, mixed> $row @return array<string, string> */
    public static function line(array $row): array
    {
        return ['number' => Display::number($row['number']), 'name' => (string) $row['party']->name, 'shares' => Display::number($row['count']), 'part' => Display::number($row['part']).'%', 'value' => Money::show($row['value']), 'paid' => Money::show($row['paisa']), 'due' => Money::show($row['due'])];
    }

    /** @param list<string> $columns @param list<array<string, string>> $rows */
    public static function file(Business $business, User $user, string $title, array $columns, array $rows, string $name): Response
    {
        return ReportExport::excel([
            'business' => $business, 'user' => $user, 'title' => $title, 'period' => ReportPeriod::make('today', default: 'today'),
            'columns' => array_map(fn (string $key) => ['key' => $key, 'label' => (string) __('coop_members.columns.'.$key)], $columns), 'rows' => $rows, 'totals' => null, 'filters' => [],
        ], $name);
    }

    /** Written down when a list leaves the page: how many people, never who. */
    public static function left(Business $business, string $how, int $people, bool $mobiles = false): void
    {
        Audit::record('community.association.member.'.$how, $business, summary: __('coop_members.audit.'.$how, ['n' => Display::number($people)], 'bn'), meta: ['people' => $people, 'mobiles' => $mobiles], business: $business);
    }

    /**
     * Fees and shares of one member, newest first, those taken back too.
     *
     * @return Collection<int, array{voucher: Voucher, words: string, sum: int, count: int, stands: bool}>
     */
    public static function entries(Party $party): Collection
    {
        $id = (string) $party->getKey();
        $rows = CoopShareMove::query()->withoutGlobalScope('business')->where('party_id', $id)->with('other')->get()->keyBy(fn (CoopShareMove $m) => (string) $m->voucher_id);

        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $party->business_id)->whereIn('voucher_type', ShareKeeper::TYPES)
            ->where(fn ($q) => $q->where('party_id', $id)->orWhereIn('id', $rows->keys()))->with('lines.account')->orderByDesc('voucher_date')->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (Voucher $v) => ['voucher' => $v, 'words' => self::words($v, $rows->get((string) $v->getKey())), 'sum' => (int) $v->total_paisa, 'count' => (int) ($rows->get((string) $v->getKey())->count ?? 0), 'stands' => $v->isPosted()]);
    }

    /** "ভর্তি ফি, শেয়ার কেনা" of a voucher for a member. */
    public static function words(Voucher $voucher, ?CoopShareMove $row, ?string $locale = null): string
    {
        $w = fn (string $key, array $with = []) => (string) __('coop_members.moves.'.$key, $with, $locale);

        if ($row !== null && in_array($row->kind, [CoopShareMove::HAND_OUT, CoopShareMove::HAND_IN], true)) {
            return $w($row->kind, ['name' => (string) $row->other?->name]);
        }

        if ($voucher->voucher_type === 'coop_share_back' || CoopJoinType::kind($voucher) === 'old') {
            return $w($voucher->voucher_type === 'coop_share_back' ? 'back' : 'old');
        }

        return implode(', ', array_filter([self::sums($voucher)['fee'] > 0 ? $w('fee') : null, $row === null ? null : $w($row->count > 0 ? 'buy' : 'pay')]));
    }

    /** What of a coop_join is fee and what is for shares. @return array{fee: int, shares: int} */
    public static function sums(Voucher $voucher): array
    {
        $lines = $voucher->loadMissing('lines.account')->lines->where('line_kind', VoucherLine::ACCOUNT);
        $of = fn (string $code) => (int) $lines->filter(fn (VoucherLine $l) => $l->account?->code === $code)->sum('amount_paisa');

        return ['fee' => $of(CoopBooks::FEES), 'shares' => $of(CoopBooks::SHARES)];
    }
}
