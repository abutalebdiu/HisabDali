<?php

namespace App\Modules\CoreReports\Support;

use App\Models\Account;
use App\Modules\Parties\Models\Party;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\ProfitLoss\Support\ProfitSettings;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * M23.02 RPT-09 Expense report (SRS R1 Part 5a FR-M23.02-06, -07,
 * BR-M23.02-03, -06; Part 6a §6.4.6). Added by hand. Read only.
 *
 * The expense side of ProfitService (FR-M13.06-01): the lines of accounts
 * of type expense in the period, each line on its own entry_date,
 * amount = Σ (debit − credit). Scope "running" keeps the section "চাষ ও
 * চালানোর খরচ" of FR-M13.06-05; "all" keeps all five expense sections, so
 * its total is the expense of RPT-01. A section is decided by the same
 * settings ProfitService uses (ProfitSettings sections by code, and the
 * account subtypes cogs and contra_expense).
 *
 * Groupings use ProfitService's line keys (BR-M33.02-01): a crop cycle
 * (operation), a plot, machine or store (asset: the first of plot, machine,
 * store keys), a party (the line's party, else its voucher's), a month,
 * or one row per posting entry (voucher). Lines with no key form the last
 * row. A reversal entry is its own row in the voucher view, so a reversed
 * expense shows as two rows that cancel.
 */
final class ExpenseReport
{
    /** Report filters (Part 5a M23.02 §2, RPT-09). */
    public static function filters(Request $r): array
    {
        $f = (array) $r->query('filter', []);
        $uuid = fn ($v) => is_string($v) && preg_match('/^[0-9a-f-]{36}$/i', $v) ? $v : null;
        $orNone = fn ($v) => $v === 'none' ? 'none' : $uuid($v);
        $accounts = array_values(array_filter(array_map($uuid, (array) ($f['account_ids'] ?? []))));

        return [
            'scope' => CoreReportsSettings::pick($r->query('scope'), 'expense_scopes', 'expense_default_scope'),
            'group_by' => CoreReportsSettings::pick($r->query('group_by'), 'expense_group_by', 'expense_default_group'),
            'account_ids' => $accounts,
            'operation_id' => $orNone($f['operation_id'] ?? null),
            'asset_id' => $orNone($f['asset_id'] ?? null),
            'party_id' => $orNone($f['party_id'] ?? null),
        ];
    }

    /** Section of an expense account (FR-M13.06-05), the way ProfitService::sections() sorts it. */
    public static function sectionOf(string $code, ?string $subtype): string
    {
        $map = (array) ProfitSettings::get('sections');

        return match (true) {
            in_array($code, (array) ($map['cogs'] ?? []), true) || $subtype === 'cogs' => 'cogs',
            in_array($code, (array) ($map['moved_to_stock'] ?? []), true) || ($subtype === 'contra_expense' && $code !== '5960') => 'moved_to_stock',
            in_array($code, (array) ($map['share_loss_count'] ?? []), true) => 'share_loss_count',
            default => 'running',
        };
    }

    /** Expense accounts of the business in the scope: id => [code, name, section]. */
    public static function accounts(string $businessId, string $scope): array
    {
        $en = app()->getLocale() === 'en';
        $out = [];

        foreach (Account::withoutGlobalScope('business')->where('business_id', $businessId)->where('account_type', 'expense')->orderBy('code')->get() as $a) {
            $section = self::sectionOf((string) $a->code, $a->subtype);

            if ($scope === 'all' || $section === 'running') {
                $out[(string) $a->id] = ['code' => (string) $a->code, 'name' => (string) ($en ? ($a->name_en ?: $a->name_bn) : $a->name_bn), 'section' => $section];
            }
        }

        return $out;
    }

    /**
     * Rows of the grouping with their amounts, and the total over the whole filter.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, sections: array<string, int>}
     */
    public static function build(string $businessId, string $from, string $to, array $f): array
    {
        $accounts = self::accounts($businessId, $f['scope']);
        $ids = $f['account_ids'] !== [] ? array_values(array_intersect(array_keys($accounts), $f['account_ids'])) : array_keys($accounts);

        if ($ids === []) {
            return ['rows' => [], 'total' => 0, 'sections' => []];
        }

        $expr = self::keyExpr($f['group_by']);
        $rows = self::base($businessId, $from, $to, $ids, $f)
            ->selectRaw("{$expr} AS k, COALESCE(SUM(ll.debit), 0) - COALESCE(SUM(ll.credit), 0) AS amount, COUNT(*) AS n, MIN(ll.entry_date) AS first_date")
            ->groupByRaw($expr)
            ->get();

        // Section totals of the filter (the blocks of scope "all", BR-M23.02-03).
        $sections = [];
        foreach (self::base($businessId, $from, $to, $ids, $f)->groupBy('ll.account_id')
            ->selectRaw('ll.account_id, COALESCE(SUM(ll.debit), 0) - COALESCE(SUM(ll.credit), 0) AS amount')->get() as $s) {
            $sec = $accounts[(string) $s->account_id]['section'] ?? 'running';
            $sections[$sec] = ($sections[$sec] ?? 0) + (int) $s->amount;
        }

        $out = [];
        foreach ($rows as $r) {
            $amount = (int) $r->amount;

            // A heading, cycle, party or month that nets to zero is left out, as ProfitService does;
            // the voucher view keeps both rows of a reversed pair (BR-M23.02-06, 5130).
            if ($amount === 0 && $f['group_by'] !== 'voucher') {
                continue;
            }

            $out[] = ['key' => $r->k === null ? null : (string) $r->k, 'amount' => $amount, 'lines' => (int) $r->n, 'first_date' => substr((string) $r->first_date, 0, 10)];
        }

        $out = self::label($businessId, $f['group_by'], $out, $accounts);

        return ['rows' => $out, 'total' => array_sum(array_column($out, 'amount')), 'sections' => $sections];
    }

    /**
     * BR-M23.06-05 check: the total equals RPT-01's figure for the same
     * period (scope all: its expense; running: its running section). Only
     * filters ProfitService itself takes can be checked (none, or one crop
     * cycle); otherwise null.
     */
    public static function check(string $businessId, string $from, string $to, array $f): ?int
    {
        if ($f['account_ids'] !== [] || $f['asset_id'] !== null || $f['party_id'] !== null || $f['operation_id'] === 'none') {
            return null;
        }

        // Batch 30 (M44.04): the loss on tickets is left out for who may not see what they cost, so nothing to compare with.
        if (self::leavesOut($businessId, $from, $to, $f['scope'])) {
            return null;
        }

        $filter = $f['operation_id'] ? ['operation_id' => $f['operation_id']] : [];
        $sections = ProfitService::sections($businessId, $from, $to, $filter);

        if ($f['scope'] === 'running') {
            return (int) ($sections['running']['total'] ?? 0);
        }

        return array_sum(array_map(fn ($s) => (int) ($sections[$s]['total'] ?? 0), ['cogs', 'running', 'moved_to_stock', 'share_loss_count']));
    }

    /** Is there a loss on air tickets in these days that this reader is not shown (batch 30)? */
    public static function leavesOut(string $businessId, string $from, string $to, string $scope): bool
    {
        return \App\Modules\AirTickets\Support\TicketVeil::isOn() && in_array(\App\Modules\AirTickets\Support\TicketMoney::LOSS, array_column(self::accounts($businessId, $scope), 'code'), true) && DB::table('ledger_lines as ll')->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->where('ll.business_id', $businessId)->whereBetween('ll.entry_date', [$from, $to])->where('a.code', \App\Modules\AirTickets\Support\TicketMoney::LOSS)->whereIn('e.posting_rule', \App\Modules\AirTickets\Support\TicketVeil::RULES)->exists();
    }

    // ------------------------------------------------------------------ query parts

    private static function base(string $businessId, string $from, string $to, array $accountIds, array $f): Builder
    {
        $q = DB::table('ledger_lines as ll')
            ->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')
            ->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->leftJoin('operations as o', 'o.id', '=', 'll.operation_id')
            ->leftJoin('assets as la', 'la.id', '=', 'll.asset_id')
            ->where('ll.business_id', $businessId)
            ->whereIn('ll.account_id', $accountIds)
            ->where('ll.is_closing', false) // the closing of a year is no expense (M13.20)
            ->whereBetween('ll.entry_date', [$from, $to])
            ->tap(fn (Builder $b) => \App\Modules\AirTickets\Support\TicketVeil::without($b)); // batch 30 (M44.04)

        foreach (['operation_id' => 'operation', 'asset_id' => 'asset', 'party_id' => 'party'] as $field => $group) {
            if ($f[$field] === 'none') {
                $q->whereRaw(self::keyExpr($group).' IS NULL');
            } elseif ($f[$field] !== null) {
                $q->whereRaw(self::keyExpr($group).' = ?', [$f[$field]]);
            }
        }

        return $q;
    }

    /** SQL of a line's key for a grouping. */
    public static function keyExpr(string $groupBy): string
    {
        return match ($groupBy) {
            'account' => 'll.account_id',
            'operation' => ProfitService::keyExpr('operation'),
            'asset' => 'COALESCE('.ProfitService::keyExpr('plot').', '.ProfitService::keyExpr('machine').', '.ProfitService::keyExpr('store').')',
            // Batch 19 (M79.05): a salary has no name here for who may not see salaries.
            'party' => \App\Modules\Payroll\Support\SalaryVeil::partySql('COALESCE(ll.party_id, v.party_id)', 'e.posting_rule'),
            'month' => DB::getDriverName() === 'pgsql' ? "to_char(ll.entry_date, 'YYYY-MM')" : "strftime('%Y-%m', ll.entry_date)",
            'voucher' => 'll.entry_id',
            default => 'NULL',
        };
    }

    /** Add labels and order the rows (BR-M23.06-09; no-key rows last). */
    private static function label(string $businessId, string $groupBy, array $rows, array $accounts): array
    {
        $keys = array_values(array_filter(array_column($rows, 'key')));

        switch ($groupBy) {
            case 'account':
                foreach ($rows as &$r) {
                    $a = $accounts[$r['key']] ?? ['code' => '', 'name' => '—', 'section' => 'running'];
                    $r += ['label' => trim($a['code'].' '.$a['name']), 'code' => $a['code'], 'section' => $a['section']];
                }
                unset($r);
                usort($rows, fn ($a, $b) => strcmp($a['code'], $b['code']));

                return $rows;

            case 'operation':
            case 'asset':
                $names = ProfitService::labels($groupBy === 'operation' ? 'operation' : 'plot', $keys);
                foreach ($rows as &$r) {
                    $l = $r['key'] ? ($names[$r['key']] ?? null) : null;
                    $r['label'] = $l ? trim(($l['code'] ? $l['code'].' · ' : '').$l['label']) : null;
                }
                unset($r);
                break;

            case 'party':
                $names = $keys === [] ? collect() : Party::withoutGlobalScope('business')->whereIn('id', $keys)->pluck('name', 'id');
                foreach ($rows as &$r) {
                    $r['label'] = $r['key'] ? (string) ($names[$r['key']] ?? '—') : null;
                }
                unset($r);
                break;

            case 'month':
                foreach ($rows as &$r) {
                    $r['label'] = $r['key'] ? Fmt::month($r['key']) : null;
                }
                unset($r);
                usort($rows, fn ($a, $b) => strcmp((string) $a['key'], (string) $b['key']));

                return $rows;

            case 'voucher':
                return self::voucherRows($businessId, $rows, $accounts);
        }

        usort($rows, function ($a, $b) {
            if (($a['key'] === null) !== ($b['key'] === null)) {
                return $a['key'] === null ? 1 : -1;
            }

            return [$b['amount'], (string) $a['label']] <=> [$a['amount'], (string) $b['label']];
        });

        return $rows;
    }

    /** FR-M23.02-07: each posting entry with its date, number, party and the headings joined. */
    private static function voucherRows(string $businessId, array $rows, array $accounts): array
    {
        $entryIds = array_values(array_filter(array_column($rows, 'key')));

        if ($entryIds === []) {
            return [];
        }

        $entries = DB::table('ledger_entries as e')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->whereIn('e.id', $entryIds)
            ->get(['e.id', 'e.entry_date', 'e.entry_kind', 'e.posted_at', 'e.description', 'e.posting_rule', 'e.voucher_id', 'v.number', 'v.party_id'])
            ->keyBy('id');
        $heads = DB::table('ledger_lines')->whereIn('entry_id', $entryIds)->whereIn('account_id', array_keys($accounts))
            ->select('entry_id', 'account_id', 'party_id')->distinct()->get()->groupBy('entry_id');
        $partyIds = $entries->pluck('party_id')->merge($heads->flatten()->pluck('party_id'))->filter()->unique()->values()->all();
        $parties = $partyIds === [] ? collect() : Party::withoutGlobalScope('business')->whereIn('id', $partyIds)->pluck('name', 'id');

        foreach ($rows as &$r) {
            $e = $entries->get($r['key']);
            $lines = $heads->get($r['key'], collect());
            $party = $lines->pluck('party_id')->filter()->first() ?? $e?->party_id;
            // Batch 19 (M79.05): a salary sheet is of many people.
            \App\Modules\Payroll\Support\SalaryVeil::isSalary($e?->posting_rule) && $party = null;
            \App\Modules\Payroll\Support\SalaryVeil::hides($e?->posting_rule) && $party = null;
            $names = $lines->pluck('account_id')->unique()->map(fn ($id) => $accounts[(string) $id]['name'] ?? '—')->sort()->values()->all();

            $r += [
                'date' => substr((string) $e?->entry_date, 0, 10),
                'posted_at' => (string) $e?->posted_at,
                'number' => $e?->number ?: (string) (\App\Modules\Operations\Support\OthersWork::clean(\App\Modules\Home\Support\HomeWords::show($e?->description)) ?? '—'), // batch 32: words of a home are kept hidden
                'voucher_id' => $e?->voucher_id ? (string) $e->voucher_id : null,
                'reversal' => $e?->entry_kind === 'reversal',
                'label' => implode(', ', $names),
                'party' => $party ? (string) ($parties[$party] ?? '—') : null,
            ];
        }
        unset($r);

        usort($rows, fn ($a, $b) => [$a['date'], $a['number'], $a['posted_at']] <=> [$b['date'], $b['number'], $b['posted_at']]);

        return $rows;
    }

    // ------------------------------------------------------------------ presentation

    public static function columns(string $groupBy, string $scope): array
    {
        $c = fn (string $key, string $align = 'left') => ['key' => $key, 'label' => __('core_reports.expense.cols.'.$key), 'money' => false, 'align' => $align];

        return match ($groupBy) {
            'voucher' => [$c('date'), $c('number'), $c('party'), $c('headings'), $c('amount', 'right')],
            'account' => array_values(array_filter([$c('name'), $scope === 'all' ? $c('section') : null, $c('lines', 'right'), $c('amount', 'right')])),
            default => [$c('name'), $c('lines', 'right'), $c('amount', 'right')],
        };
    }

    public static function present(array $rows, array $f, array $query, string $from, string $to): array
    {
        $none = [
            'operation' => __('core_reports.no_cycle'),
            'asset' => __('core_reports.no_asset'),
            'party' => __('core_reports.no_party'),
        ];
        $out = [];
        $f['group_by'] === 'voucher' && \App\Modules\Vouchers\Support\VoucherAccess::know(array_column($rows, 'voucher_id'));

        foreach ($rows as $r) {
            if ($f['group_by'] === 'voucher') {
                $out[] = [
                    'date' => Fmt::date($r['date']),
                    'number' => $r['number'].($r['reversal'] ? ' ('.__('core_reports.reversal_row').')' : ''),
                    'party' => $r['party'] ?? '—',
                    'headings' => $r['label'],
                    'amount' => Fmt::money($r['amount']),
                    'url' => \App\Modules\Vouchers\Support\VoucherAccess::url($r['voucher_id'], $r['key']),
                ];

                continue;
            }

            $row = [
                'name' => $r['label'] ?? ($none[$f['group_by']] ?? '—'),
                'lines' => Fmt::count($r['lines']),
                'amount' => Fmt::money($r['amount']),
            ];

            if ($f['group_by'] === 'account') {
                $row['section'] = __('core_reports.expense.sections.'.$r['section']);
                // An account opens its statement (RPT-07) for the same period.
                $row['url'] = route('panel.reports.account_statement', ['account_id' => $r['key'], 'period' => 'custom', 'from' => $from, 'to' => $to]);
            } else {
                $field = ['operation' => 'operation_id', 'asset' => 'asset_id', 'party' => 'party_id'][$f['group_by']] ?? null;
                $filter = $field ? array_merge((array) ($query['filter'] ?? []), [$field => $r['key'] ?? 'none']) : ($query['filter'] ?? null);
                $period = $f['group_by'] === 'month' && $r['key']
                    ? ['period' => 'custom', 'from' => max($r['key'].'-01', $from), 'to' => min(\Carbon\Carbon::parse($r['key'].'-01')->endOfMonth()->toDateString(), $to)]
                    : [];
                $row['url'] = route('panel.reports.expense', array_filter(array_merge($query, $period, ['group_by' => 'voucher', 'filter' => $filter]), fn ($v) => $v !== null));
            }

            $out[] = $row;
        }

        return $out;
    }

    public static function filterWords(array $f): array
    {
        $words = [
            __('core_reports.filters.scope') => __('core_reports.expense.scopes.'.$f['scope']),
            __('core_reports.filters.group_by') => __('core_reports.expense.group_by.'.$f['group_by']),
        ];

        if ($f['account_ids'] !== []) {
            $words[__('core_reports.filters.accounts')] = Account::withoutGlobalScope('business')->whereIn('id', $f['account_ids'])
                ->orderBy('code')->get()->map(fn (Account $a) => $a->optionLabel())->implode(', ');
        }
        if ($f['operation_id']) {
            $l = $f['operation_id'] === 'none' ? null : (ProfitService::labels('operation', [$f['operation_id']])[$f['operation_id']] ?? null);
            $words[__('core_reports.filters.operation')] = $f['operation_id'] === 'none' ? __('core_reports.no_cycle') : ($l ? trim(($l['code'] ?? '').' '.$l['label']) : '—');
        }
        if ($f['asset_id']) {
            $l = $f['asset_id'] === 'none' ? null : (ProfitService::labels('plot', [$f['asset_id']])[$f['asset_id']] ?? null);
            $words[__('core_reports.filters.asset')] = $f['asset_id'] === 'none' ? __('core_reports.no_asset') : ($l['label'] ?? '—');
        }
        if ($f['party_id']) {
            $words[__('core_reports.filters.party')] = $f['party_id'] === 'none' ? __('core_reports.no_party')
                : (string) Party::withoutGlobalScope('business')->whereKey($f['party_id'])->value('name');
        }

        return $words;
    }
}
