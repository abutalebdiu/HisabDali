<?php

namespace App\Modules\FamilyRemits\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Family\Support\FamilyBook;
use App\Modules\FamilyRemits\Models\FamilyRemit;
use App\Modules\Home\Support\HomeWords;
use App\Modules\HomeReports\Support\HomeFigures;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M53.04 Reading money from abroad: what came (always the ledger's lines on
 * 4070), what of it was ticked on outgoing entries and on what, what is still
 * in hand; one of them or all of a time. Only posted vouchers count, on both
 * sides. For who sees everything of the family. Added by hand (batch 33).
 */
final class RemitBook
{
    /** What an entry went to when it was no cost: account => word in lang family_remits.kinds. */
    private const KINDS = [HomeFigures::SAVINGS => 'saving', HomeFigures::BORROWED => 'loan', HomeFigures::LENT => 'lent'];

    /** What is owed for a bill or a thing. */
    private const OWED = '2010';

    /** Every one that stands in the books, the oldest first. @return list<array{id: string, day: string, came: int, used: int, left: int}> */
    public static function all(Business $business): array
    {
        $rows = DB::table('family_remits as r')->join('vouchers as v', 'v.id', '=', 'r.voucher_id')->where('r.business_id', $business->getKey())->where('v.status', Voucher::POSTED)->orderBy('v.voucher_date')->orderBy('v.created_at')->orderBy('r.id')->get(['r.id', 'r.voucher_id', 'v.voucher_date']);
        $came = self::cameOf($rows->pluck('voucher_id')->all());
        $used = self::usesOf($business)->groupBy('u.remit_id')->selectRaw('u.remit_id, sum(u.paisa) as paisa')->pluck('paisa', 'remit_id');

        return $rows->map(function ($r) use ($came, $used) {
            [$in, $gone] = [$came[(string) $r->voucher_id] ?? 0, (int) ($used[$r->id] ?? 0)];

            return ['id' => (string) $r->id, 'day' => substr((string) $r->voucher_date, 0, 10), 'came' => $in, 'used' => $gone, 'left' => $in - $gone];
        })->all();
    }

    /** What is left of all of it. */
    public static function left(Business $business): int
    {
        return array_sum(array_column(self::all($business), 'left'));
    }

    /** Paisa on 4070 by voucher. @param list<string> $voucherIds @return array<string, int> */
    public static function cameOf(array $voucherIds): array
    {
        return self::lines($voucherIds)->where('a.code', Remits::HEAD)->groupBy('e.voucher_id')->selectRaw('e.voucher_id, sum(l.credit - l.debit) as paisa')->pluck('paisa', 'voucher_id')->map(fn ($p) => (int) $p)->all();
    }

    /** Paisa that left the places of money, by voucher; an entry that only moves money or brings some in is not there. @param list<string> $voucherIds @return array<string, int> */
    public static function outOf(array $voucherIds): array
    {
        return self::lines($voucherIds)->where('a.is_payment_account', true)->groupBy('e.voucher_id')->havingRaw('sum(l.credit - l.debit) > 0')->selectRaw('e.voucher_id, sum(l.credit - l.debit) as paisa')->pluck('paisa', 'voucher_id')->map(fn ($p) => (int) $p)->all();
    }

    /**
     * One of them: where it went, by heading and entry by entry.
     *
     * @return array{came: int, incentive: int, used: int, put_away: int, left: int, heads: list<array{name: string, kind: string, paisa: int}>, uses: list<array{voucher_id: string, day: CarbonImmutable, heads: string, words: ?string, paisa: int, whole: int}>}
     */
    public static function one(Business $business, FamilyRemit $remit): array
    {
        return self::spent($business, [(string) $remit->getKey()]) + [
            'came' => $came = self::cameOf([(string) $remit->voucher_id])[(string) $remit->voucher_id] ?? 0,
            'incentive' => min($came, (int) ($remit->said('incentive_paisa') ?? 0)),
        ] + self::rest($business, [(string) $remit->getKey()], $came);
    }

    /**
     * All that came in a time, and what it went to (also later), by sender, month, way and heading.
     *
     * @return array{rows: list<array{remit: FamilyRemit, day: string, came: int, used: int, left: int}>, came: int, incentive: int, used: int, left: int, put_away: int, senders: array<string, array{name: ?string, paisa: int}>, months: array<string, int>, ways: array<string, int>, heads: list<array{name: string, kind: string, paisa: int}>, uses: list<array<string, mixed>>}
     */
    public static function report(Business $business, string $from, string $until, ?string $sender = null): array
    {
        $models = Remits::query($business)->get()->keyBy(fn (FamilyRemit $r) => (string) $r->getKey());
        $rows = [];

        foreach (array_reverse(self::all($business)) as $r) {
            $remit = $models[$r['id']] ?? null;

            if ($remit !== null && $r['day'] >= $from && $r['day'] <= $until && ($sender === null || $remit->senderKey() === $sender)) {
                $rows[] = ['remit' => $remit] + array_intersect_key($r, ['day' => 1, 'came' => 1, 'used' => 1, 'left' => 1]);
            }
        }

        [$senders, $months, $ways, $extra] = [[], [], [], 0];

        foreach ($rows as $r) {
            $key = $r['remit']->senderKey();
            $senders[$key] = ['name' => $r['remit']->sender(), 'paisa' => ($senders[$key]['paisa'] ?? 0) + $r['came']];
            $months[$m = substr($r['day'], 0, 7)] = ($months[$m] ?? 0) + $r['came'];
            $ways[$w = (string) $r['remit']->way()] = ($ways[$w] ?? 0) + $r['came'];
            $extra += min($r['came'], (int) ($r['remit']->said('incentive_paisa') ?? 0));
        }

        ksort($months);
        arsort($ways);
        uasort($senders, fn ($a, $b) => $b['paisa'] <=> $a['paisa']);
        $sum = fn (string $k) => array_sum(array_column($rows, $k));

        return ['rows' => $rows, 'came' => $sum('came'), 'incentive' => $extra, 'used' => $sum('used'), 'left' => $sum('left'), 'senders' => $senders, 'months' => $months, 'ways' => $ways]
            + self::spent($business, array_map(fn (array $r) => (string) $r['remit']->getKey(), $rows));
    }

    /**
     * Outgoing entries of a time with a part nobody ticked yet, the newest first.
     *
     * @return list<array{id: string, day: CarbonImmutable, heads: string, words: ?string, paisa: int, open: int}>
     */
    public static function outgoing(Business $business, string $from, string $until): array
    {
        $rows = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $business->getKey())->where('v.status', Voucher::POSTED)->where('a.is_payment_account', true)->whereBetween('v.voucher_date', [$from, $until])
            ->groupBy('v.id', 'v.voucher_date', 'v.notes', 'v.created_at')->havingRaw('sum(l.credit - l.debit) > 0')->orderByDesc('v.voucher_date')->orderByDesc('v.created_at')->limit(300)
            ->selectRaw('v.id, v.voucher_date, v.notes, sum(l.credit - l.debit) as paisa')->get();
        $used = self::usesOf($business)->whereIn('u.voucher_id', $rows->pluck('id'))->groupBy('u.voucher_id')->selectRaw('u.voucher_id, sum(u.paisa) as paisa')->pluck('paisa', 'voucher_id');
        $heads = self::headsOf($rows->pluck('id')->all());

        return $rows->map(fn ($r) => ['id' => (string) $r->id, 'day' => CarbonImmutable::parse($r->voucher_date), 'heads' => self::names($heads[(string) $r->id] ?? []), 'words' => HomeWords::show($r->notes), 'paisa' => (int) $r->paisa, 'open' => (int) $r->paisa - (int) ($used[$r->id] ?? 0)])
            ->filter(fn (array $r) => $r['open'] > 0)->values()->all();
    }

    /** Is this entry ticked, and how much of it? */
    public static function ticked(Business $business, string $voucherId): int
    {
        return (int) self::usesOf($business)->where('u.voucher_id', $voucherId)->sum('u.paisa');
    }

    // ------------------------------------------------------------- paper

    /** "Where it was spent": of one, for who sent it. Words of the entries only when asked for. */
    public static function paper(Business $business, User $user, FamilyRemit $remit, bool $words, string $format): Response
    {
        $made = self::one($business, $remit);
        $rows = array_map(fn (array $u) => ['day' => Display::date($u['day']), 'heads' => $u['heads'], 'words' => (string) $u['words'], 'sum' => Money::show($u['paisa'])], array_reverse($made['uses']));
        $day = $remit->voucher->voucher_date->format('Y-m-d');

        return self::doc($business, $user, $remit, $format, [
            'title' => (string) __('family_remits.paper.one'), 'period' => ReportPeriod::make('custom', $day, max($day, now('Asia/Dhaka')->toDateString())),
            'filters' => array_filter([(string) __('family_remits.fields.sender') => $remit->sender(), (string) __('family_remits.came') => Money::show($made['came']), (string) __('family_remits.left') => Money::show($made['left'])]),
            'columns' => [['key' => 'day', 'label' => (string) __('family_remits.fields.day')], ['key' => 'heads', 'label' => (string) __('family_remits.paper.what')], ...($words ? [['key' => 'words', 'label' => (string) __('family_remits.fields.words')]] : []), ['key' => 'sum', 'label' => (string) __('family_remits.paper.sum'), 'money' => true, 'align' => 'right']],
            'rows' => $words ? $rows : array_map(fn (array $r) => array_diff_key($r, ['words' => 1]), $rows), 'totals' => ['day' => (string) __('family_remits.total'), 'sum' => Money::show($made['used'])],
        ], 'from_abroad_'.$day);
    }

    /** The same for all of a time, by heading. */
    public static function reportPaper(Business $business, User $user, string $from, string $until, ?string $sender, string $format): Response
    {
        $made = self::report($business, $from, $until, $sender);
        $rows = array_map(fn (array $h) => ['heads' => $h['name'], 'sum' => Money::show($h['paisa'])], $made['heads']);
        $rows[] = ['heads' => (string) __('family_remits.left'), 'sum' => Money::show($made['left'])];

        return self::doc($business, $user, null, $format, [
            'title' => (string) __('family_remits.paper.all'), 'period' => ReportPeriod::make('custom', $from, $until),
            'filters' => array_filter([(string) __('family_remits.fields.sender') => $sender === null ? null : ($made['senders'][$sender]['name'] ?? null), (string) __('family_remits.came') => Money::show($made['came']), (string) __('family_remits.incentive_in') => $made['incentive'] > 0 ? Money::show($made['incentive']) : null]),
            'columns' => [['key' => 'heads', 'label' => (string) __('family_remits.paper.what')], ['key' => 'sum', 'label' => (string) __('family_remits.paper.sum'), 'money' => true, 'align' => 'right']],
            'rows' => $rows, 'totals' => ['heads' => (string) __('family_remits.total'), 'sum' => Money::show($made['came'])],
        ], 'from_abroad_'.$from);
    }

    /** A few kind lines to copy for who sent it; sums only when ticked. */
    public static function letter(FamilyRemit $remit, array $made, bool $sums): string
    {
        $sum = fn (string $name, int $paisa) => $sums ? $name.' '.Money::show($paisa) : $name;
        $lines = [(string) __('family_remits.letter.dear', ['name' => $remit->sender() ?? (string) __('family_remits.letter.you')]),
            (string) __($sums ? 'family_remits.letter.came_sum' : 'family_remits.letter.came', ['date' => Display::date($remit->voucher->voucher_date), 'sum' => Money::show($made['came'])])];

        if ($made['heads'] !== []) {
            $lines[] = (string) __('family_remits.letter.went', ['what' => implode(', ', array_map(fn (array $h) => $sum($h['name'], $h['paisa']), $made['heads']))]);
        }
        if ($sums && $made['left'] > 0) {
            $lines[] = (string) __('family_remits.letter.left', ['sum' => Money::show($made['left'])]);
        }

        return implode("\n", [...$lines, (string) __('family_remits.letter.end')]);
    }

    // ------------------------------------------------------------- inside

    private static function doc(Business $business, User $user, ?FamilyRemit $remit, string $format, array $doc, string $name): Response
    {
        $doc += ['business' => $business, 'user' => $user, 'money' => true];
        Audit::record('home.family.remit.exported', $remit ?? $business, summary: __('family_remits.audit.exported', ['format' => strtoupper($format)], 'bn'), meta: ['rows' => count($doc['rows']), 'format' => $format], business: $business);

        return $format === 'xlsx' ? ReportExport::excel($doc, $name.'.xlsx') : response()->view('reports::print', $doc);
    }

    /** @param list<string> $remitIds @return array{heads: list<array{name: string, kind: string, paisa: int}>, uses: list<array<string, mixed>>, put_away: int} */
    private static function spent(Business $business, array $remitIds): array
    {
        $rows = self::usesOf($business)->whereIn('u.remit_id', $remitIds)->groupBy('v.id', 'v.voucher_date', 'v.notes', 'v.created_at')->orderByDesc('v.voucher_date')->orderByDesc('v.created_at')->selectRaw('v.id, v.voucher_date, v.notes, sum(u.paisa) as paisa')->get();
        $heads = self::headsOf($rows->pluck('id')->all());
        $whole = self::outOf($rows->pluck('id')->all());
        $sums = $uses = [];

        foreach ($rows as $r) {
            $mine = $heads[(string) $r->id] ?? [];
            // An entry with several headings that is paid in part from this money: every heading in its proportion, to the paisa.
            foreach (FamilyBook::divide((int) $r->paisa, array_map(fn (array $h) => $h['paisa'], $mine)) as $code => $paisa) {
                $sums[$code] = ['name' => $mine[$code]['name'], 'kind' => $mine[$code]['kind'], 'paisa' => ($sums[$code]['paisa'] ?? 0) + $paisa];
            }
            $uses[] = ['voucher_id' => (string) $r->id, 'day' => CarbonImmutable::parse($r->voucher_date), 'heads' => self::names($mine), 'words' => HomeWords::show($r->notes), 'paisa' => (int) $r->paisa, 'whole' => $whole[(string) $r->id] ?? 0];
        }

        usort($sums, fn (array $a, array $b) => $b['paisa'] <=> $a['paisa']);

        return ['heads' => array_values(array_filter($sums, fn (array $s) => $s['paisa'] !== 0)), 'uses' => $uses, 'put_away' => array_sum(array_column(array_filter($sums, fn (array $s) => $s['kind'] === 'saving'), 'paisa'))];
    }

    /** @param list<string> $remitIds @return array{used: int, left: int} */
    private static function rest(Business $business, array $remitIds, int $came): array
    {
        $used = (int) self::usesOf($business)->whereIn('u.remit_id', $remitIds)->sum('u.paisa');

        return ['used' => $used, 'left' => $came - $used];
    }

    /** What entries went to: the other side of the money. @param list<string> $voucherIds @return array<string, array<string, array{name: string, kind: string, paisa: int}>> voucher => account code => */
    private static function headsOf(array $voucherIds): array
    {
        $name = app()->getLocale() === 'en' ? 'a.name_en' : 'a.name_bn';
        $out = [];

        foreach (self::lines($voucherIds)->where('a.is_payment_account', false)->groupBy('e.voucher_id', 'a.id', 'a.code', 'a.account_type')->havingRaw('sum(l.debit - l.credit) > 0')->orderBy('a.code')
            ->selectRaw("e.voucher_id, a.code, a.account_type, coalesce({$name}, a.name_bn) as name, sum(l.debit - l.credit) as paisa")->get() as $r) {
            $kind = self::KINDS[$r->code] ?? ($r->account_type === 'expense' ? 'cost' : 'other');
            $out[(string) $r->voucher_id][(string) $r->code] = ['name' => isset(self::KINDS[$r->code]) ? (string) __('family_remits.kinds.'.$kind) : (string) $r->name, 'kind' => $kind, 'paisa' => (int) $r->paisa];
        }

        return self::billsPaid($out);
    }

    /** A bill paid later (a payment against what was owed) went to what the bill was for. @param array<string, array<string, array{name: string, kind: string, paisa: int}>> $heads @return array<string, array<string, array{name: string, kind: string, paisa: int}>> */
    private static function billsPaid(array $heads): array
    {
        $owed = array_keys(array_filter($heads, fn (array $h) => isset($h[self::OWED])));
        $bills = $owed === [] ? [] : DB::table('vouchers')->whereIn('id', $owed)->whereNotNull('ref_voucher_id')->pluck('ref_voucher_id', 'id')->all();
        $of = $bills === [] ? [] : self::headsOf(array_values($bills));

        foreach ($bills as $id => $bill) {
            $costs = array_filter($of[$bill] ?? [], fn (array $h) => $h['kind'] === 'cost');
            $paisa = $heads[$id][self::OWED]['paisa'];

            if ($costs !== []) {
                unset($heads[$id][self::OWED]);
                foreach (FamilyBook::divide($paisa, array_map(fn (array $h) => $h['paisa'], $costs)) as $code => $part) {
                    $heads[$id][$code] = ['paisa' => $part + ($heads[$id][$code]['paisa'] ?? 0)] + $costs[$code];
                }
            }
        }

        return $heads;
    }

    /** @param array<string, array{name: string}> $heads */
    private static function names(array $heads): string
    {
        return implode(', ', array_column($heads, 'name'));
    }

    /** Uses that count: the money and the entry both stand in the books. */
    private static function usesOf(Business $business): \Illuminate\Database\Query\Builder
    {
        return DB::table('family_remit_uses as u')->join('vouchers as v', 'v.id', '=', 'u.voucher_id')->join('family_remits as r', 'r.id', '=', 'u.remit_id')->join('vouchers as rv', 'rv.id', '=', 'r.voucher_id')
            ->where('u.business_id', $business->getKey())->where('v.status', Voucher::POSTED)->where('rv.status', Voucher::POSTED);
    }

    /** @param list<string> $voucherIds */
    private static function lines(array $voucherIds): \Illuminate\Database\Query\Builder
    {
        return DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->whereIn('e.voucher_id', $voucherIds)->where('l.is_closing', false);
    }
}
