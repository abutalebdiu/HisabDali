<?php

namespace App\Modules\ConCosts\Support;

use App\Models\Voucher;
use App\Modules\ConCosts\Models\ConCostRow;
use App\Modules\ConProfit\Support\Profit;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M45.02 All costs of the sites from the books, whatever page wrote them: the
 * form of costs, the general expense form, purchases, wages, goods out of the
 * stock. The kinds are those of ConProfit. An entry and its reversal are both
 * left out of the list when both fall in the days shown, so that the lines
 * always add up to the sum. Whose wages they were is only for who may see the
 * labour of the sites. Reads only. Added by hand (batch 28).
 */
final class CostBook
{
    public const WAGES = '5140';

    /** Wages of the attendance (M07) have no voucher: whose they are stands on the line (batch 29). */
    private const PARTY = 'coalesce(v.party_id, ll.party_id)';

    /** @param list<string> $operationIds @return array<string, array<string, int>> operation id => kind => paisa, with "cost" the sum */
    public static function sums(string $businessId, array $operationIds, ?string $from = null, ?string $to = null): array
    {
        $out = array_fill_keys($operationIds, array_fill_keys([...Profit::COSTS, 'cost'], 0));

        foreach (self::base($businessId, $operationIds, $from, $to)->groupBy('ll.operation_id', 'a.code')->selectRaw('ll.operation_id, a.code, sum(ll.debit) - sum(ll.credit) as net')->get() as $row) {
            $out[$row->operation_id][self::kind((string) $row->code)] += (int) $row->net;
            $out[$row->operation_id]['cost'] += (int) $row->net;
        }

        return $out;
    }

    /** materials, wages, hire, tax, lost, other. */
    public static function kind(string $code): string
    {
        return Profit::KINDS[$code] ?? 'other';
    }

    /** @param array{from: ?string, to: ?string, kind: ?string, party: ?string} $filter @return LengthAwarePaginator<int, array<string, mixed>> */
    public static function page(ConProject $project, array $filter, int $each): LengthAwarePaginator
    {
        $page = self::entries($project, $filter)->paginate($each)->withQueryString();

        return $page->setCollection(self::shape($page->getCollection()));
    }

    /** @param array{from: ?string, to: ?string, kind: ?string, party: ?string} $filter @return Collection<int, array<string, mixed>> */
    public static function all(ConProject $project, array $filter, int $most): Collection
    {
        return self::shape(self::entries($project, $filter)->limit($most)->get());
    }

    /**
     * Sums of one project by month, party or heading.
     *
     * @param  array{from: ?string, to: ?string, kind: ?string, party: ?string}  $filter
     * @return list<array{key: string, name: string, paisa: int}>
     */
    public static function by(ConProject $project, string $by, array $filter): array
    {
        $en = app()->getLocale() === 'en';
        $query = self::filtered($project, $filter);
        [$key, $name, $bind] = match ($by) {
            'month' => ["to_char(ll.entry_date, 'YYYY-MM')", "''", []],
            'party' => [self::partySql(), 'max(case when '.self::partySql().' is null then null else p.name end)', []],
            default => ['a.code', 'max('.($en ? 'a.name_en' : 'a.name_bn').')', []],
        };
        $rows = $query->leftJoin('parties as p', fn ($j) => $j->whereRaw('p.id = '.self::PARTY))->groupByRaw('1')->selectRaw($key.' as k, '.$name.' as name, sum(ll.debit) - sum(ll.credit) as net', $bind)->havingRaw('sum(ll.debit) - sum(ll.credit) <> 0')
            ->orderByRaw($by === 'month' ? '1 desc' : '3 desc')->get();

        return $rows->map(fn (object $r) => ['key' => (string) $r->k, 'name' => match ($by) {
            'month' => Fmt::month((string) $r->k), 'party' => (string) ($r->name ?? __('con_costs.no_party')), default => (string) $r->name
        }, 'paisa' => (int) $r->net])->all();
    }

    /** People and firms with a cost on this project, for the filter. @return array<string, string> */
    public static function parties(ConProject $project): array
    {
        return self::base((string) $project->business_id, [(string) $project->operation_id])->join('parties as p', fn ($j) => $j->whereRaw('p.id = '.self::PARTY))->when(! self::seesPeople(), fn (Builder $q) => $q->where('a.code', '!=', self::WAGES))
            ->distinct()->orderBy('p.name')->pluck('p.name', 'p.id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all();
    }

    /**
     * How long each machine worked: by machine and by what its time is counted in.
     *
     * @return list<array{machine: string, own: bool, per: ?string, qty: float, paisa: int, times: int}>
     */
    public static function machines(ConProject $project, ?string $from = null, ?string $to = null): array
    {
        return ConCostRow::query()->withoutGlobalScope('business')->standing()->where('project_id', $project->getKey())->when($from, fn ($q) => $q->where('day', '>=', $from))->when($to, fn ($q) => $q->where('day', '<=', $to))->with(['asset', 'voucher:id,total_paisa'])->orderBy('day')->get()
            ->groupBy(fn (ConCostRow $r) => ($r->asset_id ?? mb_strtolower((string) $r->machine)).'|'.$r->per)
            ->map(fn (Collection $g) => ['machine' => $g[0]->asset?->label() ?? $g[0]->machineLabel(), 'own' => $g[0]->asset_id !== null, 'per' => $g[0]->per, 'qty' => (float) $g->sum('qty'), 'paisa' => (int) $g->sum(fn (ConCostRow $r) => (int) $r->voucher?->total_paisa), 'times' => $g->count()])
            ->sortBy('machine', SORT_NATURAL)->values()->all();
    }

    /** May this member see whose wages they were? */
    public static function seesPeople(): bool
    {
        return Access::allows('service.contractor.labour.view');
    }

    // ------------------------------------------------------------------ steps

    /** @param list<string> $operationIds */
    private static function base(string $businessId, array $operationIds, ?string $from = null, ?string $to = null): Builder
    {
        return DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('ll.business_id', $businessId)->whereIn('ll.operation_id', $operationIds)->where('a.account_type', 'expense')->where('ll.is_closing', false)
            ->when($from, fn (Builder $q) => $q->where('ll.entry_date', '>=', $from))->when($to, fn (Builder $q) => $q->where('ll.entry_date', '<=', $to));
    }

    /** @param array{from: ?string, to: ?string, kind: ?string, party: ?string} $filter */
    private static function filtered(ConProject $project, array $filter): Builder
    {
        $query = self::base((string) $project->business_id, [(string) $project->operation_id], $filter['from'] ?? null, $filter['to'] ?? null);
        $kind = $filter['kind'] ?? null;

        if ($kind === 'other') {
            $query->whereNotIn('a.code', array_keys(Profit::KINDS));
        } elseif ($kind !== null) {
            $query->whereIn('a.code', array_keys(Profit::KINDS, $kind, true));
        }

        // A filter by person must not say what the list keeps quiet about.
        return $query->when($filter['party'] ?? null, fn (Builder $q, $id) => $q->whereRaw(self::PARTY.' = ?::uuid', [$id])->when(! self::seesPeople(), fn (Builder $w) => $w->where('a.code', '!=', self::WAGES)));
    }

    /** @param array{from: ?string, to: ?string, kind: ?string, party: ?string} $filter */
    private static function entries(ConProject $project, array $filter): Builder
    {
        [$from, $to] = [$filter['from'] ?? '0001-01-01', $filter['to'] ?? '9999-12-31'];

        return self::filtered($project, $filter)->leftJoin('parties as p', fn ($j) => $j->whereRaw('p.id = '.self::PARTY))
            ->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from('ledger_entries as o')->whereColumn('o.business_id', 'e.business_id')->whereBetween('o.entry_date', [$from, $to])->where(fn (Builder $w) => $w->whereColumn('o.reverses_entry_id', 'e.id')->orWhereColumn('o.id', 'e.reverses_entry_id')))
            ->groupByRaw('1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14')
            ->selectRaw("ll.entry_date as day, e.id as entry_id, e.posted_at, e.reverses_entry_id is not null as back, v.id as voucher_id, v.voucher_type, v.number, v.notes, v.meta->>'con_material_paper_id' as paper, p.name as party, a.code, a.name_bn, a.name_en, case when e.voucher_id is null then e.description end as memo, sum(ll.debit) - sum(ll.credit) as net, max(ll.account_id::text) as account_id")
            ->orderByDesc('ll.entry_date')->orderByDesc('e.posted_at')->orderBy('a.code');
    }

    /** @param Collection<int, object> $rows @return Collection<int, array<string, mixed>> */
    private static function shape(Collection $rows): Collection
    {
        $ids = $rows->pluck('voucher_id')->filter()->unique()->values()->all();
        $words = $ids === [] ? collect() : DB::table('voucher_lines')->whereIn('voucher_id', $ids)->where('line_kind', 'account')->whereNotNull('description')->groupBy('voucher_id', 'account_id')
            ->selectRaw("voucher_id, account_id, string_agg(description, ', ' order by line_no) as said")->get()->mapWithKeys(fn (object $r) => [$r->voucher_id.'|'.$r->account_id => $r->said]);
        $hires = ConCostRow::query()->withoutGlobalScope('business')->whereIn('voucher_id', $ids)->with('asset')->get()->keyBy(fn (ConCostRow $r) => (string) $r->voucher_id);
        $people = self::seesPeople();
        $goods = Access::allows('service.contractor.material.view');

        return $rows->map(function (object $r) use ($words, $hires, $people, $goods) {
            $quiet = $r->code === self::WAGES && ! $people;

            return [
                'day' => substr((string) $r->day, 0, 10), 'back' => (bool) $r->back, 'paisa' => (int) $r->net, 'kind' => self::kind((string) $r->code), 'heading' => (string) (app()->getLocale() === 'en' ? $r->name_en : $r->name_bn),
                'what' => $r->voucher_type === null ? '' : Vouchers::label((string) $r->voucher_type), 'number' => $quiet ? '' : (string) $r->number, 'party' => $quiet ? '' : (string) $r->party,
                'said' => $quiet ? '' : (string) ($words[$r->voucher_id.'|'.$r->account_id] ?? $r->notes ?? $r->memo ?? ''), 'time' => $quiet ? null : ($hires[(string) $r->voucher_id] ?? null)?->timeText(),
                'url' => $quiet || $r->voucher_id === null ? null : match (true) {
                    $r->paper !== null => $goods ? route('panel.con_materials.papers.show', $r->paper) : null,
                    $r->voucher_type === 'expense' => route('panel.con_costs.show', $r->voucher_id),
                    default => VoucherAccess::canView((string) $r->voucher_type) ? route('panel.vouchers.show', $r->voucher_id) : null,
                },
            ];
        });
    }

    /** The person of a line, empty for wages when the member may not see whose. */
    private static function partySql(): string
    {
        return self::seesPeople() ? self::PARTY.'::text' : "case when a.code = '".self::WAGES."' then null else ".self::PARTY.'::text end';
    }

    /** The project of an expense voucher that this member may see. */
    public static function projectOf(Voucher $voucher, \Illuminate\Database\Eloquent\Builder $seen): ?ConProject
    {
        $operations = DB::table('ledger_lines')->where('business_id', $voucher->business_id)->where('entry_id', $voucher->journal_entry_id)->whereNotNull('operation_id')->distinct()->pluck('operation_id')->push($voucher->operation_id)->filter()->unique()->all();

        return $seen->whereIn('con_projects.operation_id', $operations)->with(['party', 'operation'])->first();
    }
}
