<?php

namespace App\Modules\ClubYear\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\BankRecon\Models\BankRecon;
use App\Modules\BankRecon\Support\ReconBooks;
use App\Modules\BankRecon\Support\Recons;
use App\Modules\Cheques\Models\Cheque;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\DataExports\Support\XlsxWriter;
use App\Modules\Depreciation\Support\Register;
use App\Modules\Funds\Support\Funds;
use App\Modules\Ledger\Support\Money;
use App\Modules\Payroll\Support\SalaryVeil;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\YearClose\Support\LateEntries;
use App\Modules\YearClose\Support\YearBooks;
use App\Modules\YearClose\Support\Years;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * M51.05 The file for whoever audits a year: one Excel file with a sheet for
 * each list, read in one look at the books so that every sum agrees with the
 * others; the first sheet says what is inside and whether it agrees. It is no
 * audit and says so. Names stand in it only when they were asked for and the
 * reader may see them; what somebody earns stays hidden from whoever may not
 * see pay. Reads only, large lists piece by piece. Added by hand (batch 32).
 */
final class AuditBook
{
    /** Rows read at a time; a test makes it small. */
    public static int $chunk = 2000;

    /** Vouchers that no shop gives a paper for: money moved, given to the club (its own receipt) or put right. */
    private const NO_PAPER = ['fund_move', 'club_gift', 'account_transfer', 'income', 'collection'];

    /** @var array<string, bool> posting rule => is its person hidden from the reader */
    private array $hidden = [];

    /** @var array<string, bool> voucher type => may the reader see it */
    private array $seen = [];

    /** @var list<array{0: string, 1: int}> */
    private array $inside = [];

    /** @var array<string, int> sums that have to agree */
    private array $sums = [];

    /** @param array{name: string, starts_on: string, ends_on: string} $year */
    private function __construct(private readonly Business $business, private readonly array $year, private readonly bool $names, private readonly string $id) {}

    /** @param array{name: string, starts_on: string, ends_on: string} $year @return array{path: string, checks: list<array{key: string, ok: bool, a: int, b: int}>, rows: int} the file, to be deleted when it was sent */
    public static function write(Business $business, array $year, bool $names): array
    {
        $book = new self($business, $year, $names, (string) $business->getKey());
        $checks = [];
        $fill = function (XlsxWriter $x) use ($book, &$checks) {
            $figures = YearFigures::read($book->business, $book->year);
            $book->trial($x);
            $parts = YearSections::of($figures);

            foreach (['income', 'expense', 'receipts', 'sheet', 'funds', 'grants'] as $key) {
                isset($parts[$key]) && $book->put($x, $parts[$key]);
            }

            $book->entries($x);
            $book->undone($x);
            $book->late($x);
            $book->gifts($x);
            $book->assets($x, $figures['until']);
            $book->banks($x, $figures['until']);
            $book->cheques($x, $figures['until']);
            $book->papers($x);
            $checks = $book->checks($figures);
            $book->first($x, $figures, $checks);
        };
        $path = ProfitService::snapshot(fn () => YearExcel::file($fill));

        return ['path' => $path, 'checks' => $checks, 'rows' => array_sum(array_column($book->inside, 1))];
    }

    /** What the page says before anybody downloads: things to look after first. @param array{name: string, starts_on: string, ends_on: string} $year @return array{papers: int, cheques: int, late: int, undone: int, banks: list<array{name: string, until: ?string, state: string}>, closed: bool} */
    public static function look(Business $business, array $year): array
    {
        $book = new self($business, $year, false, (string) $business->getKey());
        $until = min($year['ends_on'], YearBooks::today());

        return ['papers' => $book->withoutPaper()->count(), 'cheques' => $book->openCheques($until)->count(), 'late' => LateEntries::counts($book->id, $year)['all'], 'undone' => $book->reversals()->count(),
            'banks' => array_map(fn (array $b) => ['name' => $b['name'], 'until' => $b['recon']?->ends_on?->toDateString(), 'state' => $book->reconState($b['recon'], $until)], $book->bankRows($until)), 'closed' => Years::closed($book->id, $year['starts_on']) !== null];
    }

    // --------------------------------------------------------------- sheets

    /** Before the closing entry of the year, so that income and expenses are still to be seen. */
    private function trial(XlsxWriter $x): void
    {
        $en = app()->getLocale() === 'en';
        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->id)->where('l.entry_date', '<=', $this->year['ends_on'])
            ->where(fn ($q) => $q->where('l.is_closing', false)->orWhere('l.entry_date', '<', $this->year['starts_on']))->groupBy('a.code', 'a.name_bn', 'a.name_en', 'a.is_payment_account', 'a.account_type')->orderBy('a.code')
            ->selectRaw('a.code, a.name_bn, a.name_en, a.is_payment_account as money, a.account_type as side, sum(case when l.entry_date < ? then l.debit - l.credit else 0 end) as opening, sum(case when l.entry_date >= ? then l.debit else 0 end) as dr, sum(case when l.entry_date >= ? then l.credit else 0 end) as cr', array_fill(0, 3, $this->year['starts_on']))->get();
        $this->open($x, 'trial', ['code', 'head', 'opening_dr', 'opening_cr', 'dr', 'cr', 'closing_dr', 'closing_cr']);
        $all = array_fill(0, 6, 0);
        $this->sums += ['money' => 0, 'result' => 0];

        foreach ($rows as $r) {
            $end = (int) $r->opening + (int) $r->dr - (int) $r->cr;
            $sums = [max(0, (int) $r->opening), max(0, -(int) $r->opening), (int) $r->dr, (int) $r->cr, max(0, $end), max(0, -$end)];
            array_filter($sums) === [] || $this->row($x, [(string) $r->code, $en ? ($r->name_en ?: $r->name_bn) : $r->name_bn, ...array_map(self::m(...), $sums)]);
            $all = array_map(fn (int $a, int $b) => $a + $b, $all, $sums);
            $r->money && $this->sums['money'] += $end;
            in_array($r->side, ['income', 'expense'], true) && $this->sums['result'] += (int) $r->cr - (int) $r->dr;
        }

        $this->sums += ['trial_dr' => $all[4], 'trial_cr' => $all[5], 'year_dr' => $all[2], 'year_cr' => $all[3]];
        $x->line(['', ['bold' => $this->w('total')], ...array_map(fn (int $p) => XlsxWriter::money(Money::toTaka($p)), $all)]);
    }

    /** Every line of every entry of the year, piece by piece. */
    private function entries(XlsxWriter $x): void
    {
        $en = app()->getLocale() === 'en';
        $names = Account::query()->withoutGlobalScope('business')->where('business_id', $this->id)->get(['id', 'code', 'name_bn', 'name_en'])->mapWithKeys(fn (Account $a) => [(string) $a->id => [(string) $a->code, (string) ($en ? ($a->name_en ?: $a->name_bn) : $a->name_bn)]])->all();
        $funds = Funds::names($this->business);
        $works = Operation::query()->withoutGlobalScope('business')->where('business_id', $this->id)->pluck('title', 'id')->all();
        $this->open($x, 'entries', array_values(array_filter(['day', 'number', 'entry', 'code', 'head', 'dr', 'cr', 'fund', 'work', $this->names ? 'party' : null, 'words', 'by'])));
        // Whoever asked to stay unnamed on the sheet of gifts is not named here either.
        $unnamed = $this->names ? array_flip(ClubGift::query()->withoutGlobalScope('business')->where('business_id', $this->id)->where('hide_name', true)->pluck('voucher_id')->all()) : [];
        $last = null;
        $dr = $cr = 0;

        do {
            $rows = $this->base()->leftJoin('parties as p', 'p.id', '=', 'l.party_id')->leftJoin('users as u', 'u.id', '=', 'e.posted_by')
                ->when($last !== null, fn (QueryBuilder $q) => $q->whereRaw('(l.entry_date, l.entry_id, l.line_no, l.id) > (?, ?, ?, ?)', [$last->entry_date, $last->entry_id, $last->line_no, $last->id]))
                ->orderBy('l.entry_date')->orderBy('l.entry_id')->orderBy('l.line_no')->orderBy('l.id')->limit(self::$chunk)
                ->get(['l.id', 'l.entry_date', 'l.entry_id', 'l.line_no', 'l.account_id', 'l.debit', 'l.credit', 'l.fund_id', 'l.operation_id', 'l.is_closing', 'p.name as party', 'u.name as by_name', 'e.entry_kind', 'e.description', 'e.posting_rule', 'v.id as voucher_id', 'v.number', 'v.voucher_type', 'v.notes']);

            foreach ($rows as $r) {
                [$code, $head] = $names[(string) $r->account_id] ?? ['', ''];
                $cells = [Fmt::date(substr((string) $r->entry_date, 0, 10)), (string) $r->number, $this->kind($r), $code, $head, self::m((int) $r->debit), self::m((int) $r->credit), $funds[(string) $r->fund_id] ?? '', (string) ($works[(string) $r->operation_id] ?? '')];
                $this->names && $cells[] = $r->party === null ? '' : ($this->hides($r->posting_rule) ? $this->w('hidden') : (isset($unnamed[(string) $r->voucher_id]) ? $this->w('unnamed') : (string) $r->party));
                $this->row($x, [...$cells, $this->words($r), (string) $r->by_name]);
                $r->is_closing || [$dr, $cr] = [$dr + (int) $r->debit, $cr + (int) $r->credit];
            }

            $last = $rows->last();
        } while ($rows->count() === self::$chunk);

        $this->sums += ['entries_dr' => $dr, 'entries_cr' => $cr];
    }

    private function undone(XlsxWriter $x): void
    {
        $this->open($x, 'undone', ['undone_on', 'number', 'entry', 'first_day', 'sum', 'reason', 'by']);

        $this->reversals()->leftJoin('users as u', 'u.id', '=', 'e.posted_by')->orderBy('e.entry_date')->orderBy('e.id')
            ->select(['e.entry_date', 'e.total', 'e.reason', 'e.posting_rule', 'o.entry_date as first_day', 'v.number', 'v.voucher_type', 'v.reversal_reason', 'u.name as by_name'])->get()
            ->each(fn ($r) => $this->row($x, [Fmt::date(substr((string) $r->entry_date, 0, 10)), (string) $r->number, $r->voucher_type ? Vouchers::label((string) $r->voucher_type) : $this->w('kinds.reversal'), $r->first_day === null ? '' : Fmt::date(substr((string) $r->first_day, 0, 10)), self::m((int) $r->total),
                // The reason may name a giver like the words of an entry do.
                $this->hides($r->posting_rule) || ($r->voucher_type !== null && ! $this->sees((string) $r->voucher_type)) ? $this->w('hidden') : (string) ($r->reversal_reason ?: $r->reason), (string) $r->by_name]));
    }

    private function late(XlsxWriter $x): void
    {
        $this->open($x, 'late', ['written_on', 'posted_on', 'number', 'entry', 'sum', 'by', 'looked']);

        foreach (LateEntries::rows($this->id, $this->year) as $r) {
            $this->row($x, [Fmt::date(substr((string) $r->written, 0, 10)), Fmt::date(substr((string) $r->entry_date, 0, 10)), (string) $r->number, $r->voucher_type ? Vouchers::label((string) $r->voucher_type) : $this->w('kinds.original'), self::m((int) $r->total), (string) $r->by_name, (string) __($r->seen_at === null ? 'ui.no' : 'ui.yes')]);
        }
    }

    /** Receipts given out, also those taken back; a name only when names were asked for and the giver did not ask to stay unnamed. */
    private function gifts(XlsxWriter $x): void
    {
        $funds = Funds::names($this->business);
        $this->open($x, 'gifts', array_values(array_filter(['day', 'receipt', 'kind', 'sum', 'fund', 'work', 'grant', $this->names ? 'giver' : null, 'counts'])));
        Gifts::rows($this->business)->join('vouchers as v', 'v.id', '=', 'club_gifts.voucher_id')->whereBetween('v.voucher_date', [$this->year['starts_on'], $this->year['ends_on']])->select('club_gifts.*')->with(['voucher.party', 'voucher.operation', 'grant'])
            ->lazyById(500, 'club_gifts.id', 'id')->each(function (ClubGift $g) use ($x, $funds) {
                $v = $g->voucher;
                $cells = [Fmt::date($v->voucher_date->toDateString()), (string) $v->number, $g->kindLabel(), self::m((int) $v->total_paisa), $funds[(string) $v->fund_id] ?? '', (string) $v->operation?->title, (string) $g->grant?->name];
                $this->names && $cells[] = $g->hide_name ? $this->w('unnamed') : (string) $v->party?->name;
                $this->row($x, [...$cells, $g->counts() ? (string) __('ui.yes') : $this->w('taken_back')]);
            });
    }

    /** What they cost, lost and are worth in the books, where assets are kept (M33). */
    private function assets(XlsxWriter $x, string $until): void
    {
        $register = Register::of($this->business, $this->year['starts_on'], $until);
        $this->open($x, 'assets', ['asset', 'cost', 'lost', 'value']);
        $sums = fn (array $r) => array_map(fn (string $k) => self::m($r[$k]), ['cost', 'lost', 'value']);

        foreach ($register['rows'] as $r) {
            $this->row($x, [$r['asset']->label(), ...$sums($r)]);
        }

        $register['loose'] === null || $this->row($x, [$this->w('no_asset'), ...$sums($register['loose'])]);
    }

    private function banks(XlsxWriter $x, string $until): void
    {
        $this->open($x, 'banks', ['account', 'in_books', 'statement_until', 'statement_says', 'not_explained', 'state']);

        foreach ($this->bankRows($until) as $b) {
            $this->row($x, [$b['name'], self::m($b['books']), $b['recon'] === null ? '' : Fmt::date($b['recon']->ends_on->toDateString()), $b['recon'] === null ? null : self::m((int) $b['recon']->closing_paisa), $b['recon'] === null ? null : self::m(ReconBooks::figures($b['recon'])['off']), $this->w('recon.'.$this->reconState($b['recon'], $until))]);
        }
    }

    private function cheques(XlsxWriter $x, string $until): void
    {
        $this->open($x, 'cheques', array_values(array_filter(['written_on', 'cheque_day', 'cheque_no', 'bank', 'direction', 'sum', $this->names ? 'party' : null])));

        foreach ($this->openCheques($until)->with('party:id,name')->orderBy('entry_date')->orderBy('id')->get() as $c) {
            $this->row($x, [Fmt::date($c->entry_date->toDateString()), Fmt::date($c->cheque_date->toDateString()), (string) $c->cheque_no, (string) $c->bank_name, (string) __('cheques.direction_short.'.$c->direction), self::m((int) $c->amount_paisa), ...($this->names ? [(string) $c->party?->name] : [])]);
        }
    }

    private function papers(XlsxWriter $x): void
    {
        $this->open($x, 'papers', ['day', 'number', 'entry', 'sum', 'words']);

        $this->withoutPaper()->select(['v.id', 'v.voucher_date', 'v.number', 'v.voucher_type', 'v.total_paisa', 'v.notes'])->orderBy('v.voucher_date')->orderBy('v.id')->get()
            ->each(fn ($v) => $this->row($x, [Fmt::date(substr((string) $v->voucher_date, 0, 10)), (string) $v->number, Vouchers::label((string) $v->voucher_type), self::m((int) $v->total_paisa), $this->sees((string) $v->voucher_type) ? (string) $v->notes : '']));
    }

    /** In front of all: what it is, how to read it, what is inside, and whether the sums agree. @param array<string, mixed> $figures @param list<array{key: string, ok: bool, a: int, b: int}> $checks */
    private function first(XlsxWriter $x, array $figures, array $checks): void
    {
        $x->sheet($this->w('sheets.first'), [$this->w('columns.what'), $this->w('columns.words'), '', '']);
        $x->line([$this->w('org'), $this->business->name]);
        $x->line([$this->w('year'), Display::digits($this->year['name']).' ('.$this->w('days', ['from' => Fmt::date($this->year['starts_on']), 'until' => Fmt::date($this->year['ends_on'])]).')']);
        $x->line([$this->w('about_books'), $this->w($figures['closed'] ? 'closed' : 'not_closed')]);
        $figures['until'] === $this->year['ends_on'] || $x->line(['', $this->w('so_far', ['date' => Fmt::date($figures['until'])])]);
        $x->line([$this->w('about_audit'), $this->w('no_audit')]);
        $x->line(['', $this->w('auditor_decides')]);
        $x->line([$this->w('about_names'), $this->w($this->names ? 'with_names' : 'without_names')]);
        $x->line([]);
        $x->line([['bold' => $this->w('how_to_read')], $this->w('read.sums')]);
        $x->line(['', $this->w('read.trial')]);
        $x->line(['', $this->w('read.money')]);
        $x->line([]);
        $x->line([['bold' => $this->w('inside')], ['bold' => $this->w('columns.rows')]]);

        foreach ($this->inside as [$title, $rows]) {
            $x->line([$title, ['number' => (string) $rows]]);
        }

        $x->line([]);
        $x->line([['bold' => $this->w('agree')], ['bold' => $this->w('columns.words')], ['bold' => Display::digits('1')], ['bold' => Display::digits('2')]]);

        foreach ($checks as $c) {
            $x->line([$this->w('checks.'.$c['key']), $this->w($c['ok'] ? 'agrees' : 'differs'), XlsxWriter::money(Money::toTaka($c['a'])), XlsxWriter::money(Money::toTaka($c['b']))]);
        }

        $x->moveCurrentToFront();
    }

    /** @param array<string, mixed> $f @return list<array{key: string, ok: bool, a: int, b: int}> */
    private function checks(array $f): array
    {
        $result = array_sum(array_column($f['heads']['income'], 'paisa')) - array_sum(array_column($f['heads']['expense'], 'paisa'));
        $closing = array_sum(array_column($f['accounts'], 'closing'));
        $moved = array_sum(array_column($f['accounts'], 'opening')) + array_sum(array_column($f['receipts']['in'], 'paisa')) - array_sum(array_column($f['receipts']['out'], 'paisa'));
        $pairs = ['trial' => [$this->sums['trial_dr'], $this->sums['trial_cr']], 'entries' => [$this->sums['entries_dr'], $this->sums['year_dr']], 'entries_cr' => [$this->sums['entries_cr'], $this->sums['year_cr']], 'result' => [$result, $this->sums['result']],
            'receipts' => [$moved, $closing], 'money' => [$closing, $this->sums['money']], 'funds' => [array_sum(array_column($f['funds'], 'closing')), $closing], 'sheet' => [$f['sheet']['debit'], $f['sheet']['credit']]];

        return array_map(fn (string $key, array $p) => ['key' => $key, 'ok' => (int) $p[0] === (int) $p[1], 'a' => (int) $p[0], 'b' => (int) $p[1]], array_keys($pairs), array_values($pairs));
    }

    // -------------------------------------------------------------- queries

    /** Lines of the year with their entry and voucher. */
    private function base(): QueryBuilder
    {
        return DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->where('l.business_id', $this->id)->whereBetween('l.entry_date', [$this->year['starts_on'], $this->year['ends_on']]);
    }

    private function reversals(): QueryBuilder
    {
        return DB::table('ledger_entries as e')->leftJoin('ledger_entries as o', 'o.id', '=', 'e.reverses_entry_id')->leftJoin('vouchers as v', 'v.id', '=', DB::raw('coalesce(e.voucher_id, o.voucher_id)'))
            ->where('e.business_id', $this->id)->where('e.entry_kind', 'reversal')->whereBetween('e.entry_date', [$this->year['starts_on'], $this->year['ends_on']]);
    }

    /** Entries that count, with no picture of a paper: the software only knows pictures, the paper itself may lie in a folder. */
    private function withoutPaper(): QueryBuilder
    {
        return DB::table('vouchers as v')->where('v.business_id', $this->id)->where('v.status', Voucher::POSTED)->where('v.total_paisa', '>', 0)->whereNotIn('v.voucher_type', self::NO_PAPER)->whereBetween('v.voucher_date', [$this->year['starts_on'], $this->year['ends_on']])
            ->whereNotExists(fn (QueryBuilder $q) => $q->selectRaw('1')->from('ai_draft_photos as f')->whereColumn('f.voucher_id', 'v.id'));
    }

    /** Written by the last day and not through, given back or cancelled by then. */
    private function openCheques(string $until): Builder
    {
        return Cheque::query()->withoutGlobalScope('business')->where('business_id', $this->id)->where('entry_date', '<=', $until)->where(fn (Builder $q) => collect(['cleared_on', 'returned_on', 'cancelled_on'])->each(fn (string $day) => $q->where(fn (Builder $d) => $d->whereNull($day)->orWhere($day, '>', $until))));
    }

    /** @return list<array{name: string, books: int, recon: ?BankRecon}> the last statement that begins in the time looked at */
    private function bankRows(string $until): array
    {
        $accounts = Recons::accountOptions($this->business);
        $books = DB::table('ledger_lines')->where('business_id', $this->id)->whereIn('account_id', array_keys($accounts))->where('entry_date', '<=', $until)->groupBy('account_id')->selectRaw('account_id, sum(debit - credit) as paisa')->pluck('paisa', 'account_id');
        $recons = BankRecon::query()->withoutGlobalScope('business')->where('business_id', $this->id)->whereIn('account_id', array_keys($accounts))->where('starts_on', '<=', $until)->orderBy('ends_on')->get()->keyBy('account_id');

        return array_values(array_map(fn (string $id, string $name) => ['name' => $name, 'books' => (int) ($books[$id] ?? 0), 'recon' => $recons->get($id)], array_map(strval(...), array_keys($accounts)), $accounts));
    }

    /** none, open, before (it ends before the last day of the year), done. */
    private function reconState(?BankRecon $recon, string $until): string
    {
        return match (true) {
            $recon === null => 'none',
            $recon->isOpen() => 'open',
            $recon->ends_on->toDateString() < $until => 'before',
            default => 'done',
        };
    }

    // ---------------------------------------------------------------- cells

    /** @param array<string, mixed> $part */
    private function put(XlsxWriter $x, array $part): void
    {
        YearExcel::part($x, $part);
        $this->inside[] = [$part['title'], count($part['rows'])];
    }

    /** @param list<string> $columns */
    private function open(XlsxWriter $x, string $key, array $columns): void
    {
        $x->sheet($title = $this->w('sheets.'.$key), array_map(fn (string $c) => $this->w('columns.'.$c), $columns));
        $this->inside[] = [$title, 0];
    }

    /** @param list<mixed> $cells */
    private function row(XlsxWriter $x, array $cells): void
    {
        $x->row(array_map(YearExcel::cell(...), $cells));
        $this->inside[array_key_last($this->inside)][1]++;
    }

    /** What kind of entry a line belongs to. */
    private function kind(object $r): string
    {
        $what = $r->is_closing ? $this->w('kinds.closing') : ($r->voucher_type ? Vouchers::label((string) $r->voucher_type) : $this->w('kinds.original'));

        return $r->entry_kind === 'reversal' ? $what.' ('.$this->w('kinds.reversal').')' : $what;
    }

    /** The words of an entry; those that may name a giver or a worker only as far as the reader and the file may name them. */
    private function words(object $r): string
    {
        if ($this->hides($r->posting_rule)) {
            return $this->w('hidden');
        }

        return (string) ($r->voucher_type !== null && $this->sees((string) $r->voucher_type) && filled($r->notes) ? $r->notes : $r->description);
    }

    /** May the words of this type of voucher stand in the file? */
    private function sees(string $type): bool
    {
        return $this->seen[$type] ??= ($this->names || ! in_array($type, SalaryVeil::OTHERS, true)) && VoucherAccess::canView($type);
    }

    private function hides(?string $rule): bool
    {
        return $rule !== null && ($this->hidden[$rule] ??= SalaryVeil::hides($rule));
    }

    /** @return array{m: int}|null nothing for a zero, so that the sides are easy to see */
    private static function m(int $paisa): ?array
    {
        return $paisa === 0 ? null : ['m' => $paisa];
    }

    /** @param array<string, string> $values */
    private function w(string $key, array $values = []): string
    {
        return (string) __('club_years.'.$key, $values);
    }
}
