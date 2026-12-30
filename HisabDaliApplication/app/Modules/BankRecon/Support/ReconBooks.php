<?php

namespace App\Modules\BankRecon\Support;

use App\Models\JournalLine;
use App\Models\Voucher;
use App\Modules\BankRecon\Models\BankRecon;
use App\Modules\BankRecon\Models\BankReconLine;
use App\Modules\Cashbook\Support\CashBook;
use App\Modules\Cheques\Models\Cheque;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M13.16 The two sides of one statement: its lines and the ledger lines of
 * its account, and what is left when the same money is taken off both. Only
 * reads. An entry reversed on or before the last day and its reversal cancel
 * each other out and are left out, unless the entry was matched before: then
 * the reversal must be explained. Added by hand (batch 15).
 */
final class ReconBooks
{
    /**
     * Statement lines not matched yet: of this statement and of the ones before it.
     *
     * @return Collection<int, BankReconLine>
     */
    public static function openLines(BankRecon $recon): Collection
    {
        return BankReconLine::query()->withoutGlobalScope('business')->whereIn('bank_recon_id', self::statementIds($recon))->whereNull('bank_recon_match_id')
            ->orderBy('happened_on')->orderBy('line_no')->get();
    }

    /**
     * Entries of the account nobody matched, as rows for the page: from a while before the first statement to a few days
     * after the last day. "outside" marks one older than the first statement or later than the last day: it can be matched,
     * but it is not part of the difference.
     *
     * @return Collection<string, array{id: string, date: string, amount: int, text: string, number: ?string, voucher_id: ?string, party: ?string, outside: bool}>
     */
    public static function openEntries(BankRecon $recon): Collection
    {
        $first = self::firstDay($recon);
        $from = Carbon::parse($first)->subDays((int) ReconSettings::get('look_back_days'))->toDateString();
        $end = $recon->ends_on->toDateString();
        $to = Carbon::parse($end)->addDays((int) ReconSettings::get('match_days'))->toDateString();

        return self::rows($recon, self::unmatched($recon)->whereBetween('l.entry_date', [$from, $to]))
            ->map(fn (array $r) => $r + ['outside' => $r['date'] < $first || $r['date'] > $end]);
    }

    /**
     * How the statement and the books come together:
     *
     *   statement's last balance = books' balance − only in our books + only at the bank + entries of later days already at the bank + what is not explained
     *
     * What is not explained comes from before the first statement (or from days no statement covers).
     *
     * @return array{opening: int, lines: int, closing: int, sum_off: int, books: int, only_books: int, only_bank: int, later: int, off: int, n: array{lines: int, matched: int, only_books: int, only_bank: int, doubles: int}}
     */
    public static function figures(BankRecon $recon): array
    {
        $businessId = (string) $recon->business_id;
        $end = $recon->ends_on->toDateString();
        $own = BankReconLine::query()->withoutGlobalScope('business')->where('bank_recon_id', $recon->getKey())
            ->selectRaw('count(*) as n, count(bank_recon_match_id) as matched, coalesce(sum(amount_paisa), 0) as paisa, count(*) filter (where is_double) as doubles')->first();
        $books = CashBook::openingBefore($businessId, [(string) $recon->account_id], Carbon::parse($end)->addDay()->toDateString());
        $entries = self::unmatched($recon, outsideToo: true)->whereBetween('l.entry_date', [self::firstDay($recon), $end])
            ->selectRaw('count(*) as n, coalesce(sum(l.debit - l.credit), 0) as paisa')->first();
        $bank = BankReconLine::query()->withoutGlobalScope('business')->whereIn('bank_recon_id', self::statementIds($recon))->whereNull('bank_recon_match_id')
            ->selectRaw('count(*) as n, coalesce(sum(amount_paisa), 0) as paisa')->first();
        $later = (int) DB::table('bank_recon_match_entries as e')->join('ledger_lines as l', 'l.id', '=', 'e.ledger_line_id')
            ->join('bank_recon_matches as m', 'm.id', '=', 'e.bank_recon_match_id')->whereIn('m.bank_recon_id', self::statementIds($recon))
            ->where('l.entry_date', '>', $end)->selectRaw('coalesce(sum(l.debit - l.credit), 0) as paisa')->value('paisa');
        $closing = (int) $recon->closing_paisa;

        return [
            'opening' => (int) $recon->opening_paisa,
            'lines' => (int) $own->paisa,
            'closing' => $closing,
            'sum_off' => $closing - (int) $recon->opening_paisa - (int) $own->paisa,
            'books' => $books,
            'only_books' => (int) $entries->paisa,
            'only_bank' => (int) $bank->paisa,
            'later' => $later,
            'off' => $closing - $books + (int) $entries->paisa - (int) $bank->paisa - $later,
            'n' => ['lines' => (int) $own->n, 'matched' => (int) $own->matched, 'only_books' => (int) $entries->n, 'only_bank' => (int) $bank->n, 'doubles' => (int) $own->doubles],
        ];
    }

    /** Entries of the statement's days that are not at the bank. @return Collection<string, array<string, mixed>> */
    public static function onlyBooks(BankRecon $recon): Collection
    {
        return self::rows($recon, self::unmatched($recon, outsideToo: true)->whereBetween('l.entry_date', [self::firstDay($recon), $recon->ends_on->toDateString()]));
    }

    /**
     * Rows of the given ledger lines, for the matched list. @param list<string> $ids @return Collection<string, array<string, mixed>>
     */
    public static function entries(BankRecon $recon, array $ids): Collection
    {
        return $ids === [] ? collect() : self::rows($recon, self::base($recon)->whereIn('l.id', $ids));
    }

    /** Which of these ledger lines may be matched now: of this account and in no match. @param list<string> $ids @return Collection<string, int> id => signed paisa */
    public static function free(BankRecon $recon, array $ids): Collection
    {
        return self::base($recon)->whereIn('l.id', $ids)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bank_recon_match_entries as e')->whereColumn('e.ledger_line_id', 'l.id'))
            ->selectRaw('l.id, l.debit - l.credit as paisa')->pluck('paisa', 'id')->map(fn ($p) => (int) $p);
    }

    /**
     * Cheques still open in the register that look like one of these bank lines: the same amount and direction, first the
     * ones whose number the bank wrote. Nothing is cleared here.
     *
     * @param  Collection<int, BankReconLine>  $lines
     * @return array<string, Cheque> line id => cheque
     */
    public static function cheques(BankRecon $recon, Collection $lines): array
    {
        if ($lines->isEmpty()) {
            return [];
        }

        $open = Cheque::query()->withoutGlobalScope('business')->where('business_id', $recon->business_id)->whereIn('status', ['pending', 'deposited'])
            ->whereIn('amount_paisa', $lines->map(fn ($l) => abs($l->amount_paisa))->unique()->values()->all())
            ->where(fn ($q) => $q->whereNull('money_account_id')->orWhere('money_account_id', $recon->account_id))->orderBy('cheque_date')->get();
        $out = [];

        foreach ([true, false] as $byNumber) {
            foreach ($lines as $line) {
                foreach (isset($out[$line->id]) ? [] : $open as $i => $cheque) {
                    $fits = $cheque->amount_paisa === abs($line->amount_paisa) && $cheque->isReceived() === ($line->amount_paisa > 0)
                        && $cheque->cheque_date->lte($line->happened_on)
                        && (! $byNumber || array_intersect_key(Matcher::refs($line->text()), Matcher::refs((string) $cheque->cheque_no)) !== []);

                    if ($fits) {
                        $out[$line->id] = $cheque;
                        $open->forget($i);

                        break;
                    }
                }
            }
        }

        return $out;
    }

    /** This statement and the account's earlier ones. @return list<string> */
    public static function statementIds(BankRecon $recon): array
    {
        return BankRecon::query()->withoutGlobalScope('business')->where('business_id', $recon->business_id)->where('account_id', $recon->account_id)
            ->where('ends_on', '<=', $recon->ends_on->toDateString())->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    /** The first day any statement of the account covers. */
    public static function firstDay(BankRecon $recon): string
    {
        return Carbon::parse(BankRecon::query()->withoutGlobalScope('business')->where('business_id', $recon->business_id)->where('account_id', $recon->account_id)->min('starts_on')
            ?? $recon->starts_on)->toDateString();
    }

    // -------------------------------------------------------------- inside

    private static function base(BankRecon $recon): \Illuminate\Database\Query\Builder
    {
        return DB::table('ledger_lines as l')->join('ledger_entries as j', 'j.id', '=', 'l.entry_id')
            ->where('l.business_id', $recon->business_id)->where('l.account_id', $recon->account_id);
    }

    /** @param bool $outsideToo also what a later statement matched: for the sums of an earlier one */
    private static function unmatched(BankRecon $recon, bool $outsideToo = false): \Illuminate\Database\Query\Builder
    {
        $end = $recon->ends_on->toDateString();
        $ids = $outsideToo ? self::statementIds($recon) : null;
        $matched = fn ($q, string $line) => $q->selectRaw('1')->from('bank_recon_match_entries as e')->join('bank_recon_matches as m', 'm.id', '=', 'e.bank_recon_match_id')
            ->whereColumn('e.ledger_line_id', $line)->when($ids !== null, fn ($w) => $w->whereIn('m.bank_recon_id', $ids));

        return self::base($recon)
            ->whereNotExists(fn ($q) => $matched($q, 'l.id'))
            // Written and reversed by the last day: nothing of it is left in the books.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'j.id')->where('r.entry_date', '<=', $end))
            // A reversal counts only when what it reverses was matched.
            ->where(fn ($w) => $w->whereNull('j.reverses_entry_id')
                ->orWhereExists(fn ($q) => $matched($q, 'o.id')->join('ledger_lines as o', fn ($join) => $join->on('o.entry_id', '=', 'j.reverses_entry_id')->where('o.account_id', $recon->account_id))));
    }

    /** @return Collection<string, array<string, mixed>> by ledger line id, oldest first */
    private static function rows(BankRecon $recon, \Illuminate\Database\Query\Builder $query): Collection
    {
        $lines = $query->orderBy('l.entry_date')->orderBy('j.posted_at')->orderBy('l.line_no')
            ->get(['l.id', 'l.entry_date', 'l.debit', 'l.credit', 'l.party_id', 'l.description as line_text', 'j.description', 'j.voucher_id', 'j.source_type', 'j.source_id', 'j.reverses_entry_id', 'j.posting_rule']);
        $morph = (new Voucher)->getMorphClass();
        $voucherOf = fn ($l) => $l->voucher_id ?: ($l->source_type === $morph ? $l->source_id : null);
        $vouchers = Voucher::query()->withoutGlobalScope('business')->where('business_id', $recon->business_id)
            ->whereIn('id', $lines->map($voucherOf)->filter()->unique()->values()->all())->get(['id', 'number', 'voucher_type', 'party_id', 'notes', 'meta'])->keyBy(fn ($v) => (string) $v->id);
        $cheques = Cheque::query()->withoutGlobalScope('business')->whereIn('id', $vouchers->map(fn ($v) => $v->meta['cheque_id'] ?? null)->filter()->unique()->values()->all())->pluck('cheque_no', 'id');
        $parties = Party::query()->withoutGlobalScope('business')->whereIn('id', $lines->pluck('party_id')->merge($vouchers->pluck('party_id'))->filter()->unique()->values()->all())->pluck('name', 'id');

        return $lines->mapWithKeys(function ($l) use ($voucherOf, $vouchers, $cheques, $parties) {
            $voucher = $vouchers->get((string) $voucherOf($l));
            $party = $parties[$l->party_id ?? ''] ?? $parties[$voucher?->party_id ?? ''] ?? null;
            // Batch 32: words of a home are kept hidden in the database.
            $words = [\App\Modules\Operations\Support\OthersWork::clean($voucher?->notes), \App\Modules\Operations\Support\OthersWork::clean(\App\Modules\Home\Support\HomeWords::show($l->line_text ?: $l->description)), isset($voucher?->meta['receipt_no']) ? (string) $voucher->meta['receipt_no'] : null, $cheques[$voucher?->meta['cheque_id'] ?? ''] ?? null];

            // Batch 30: whose pay, saving or loan it is only for who may see it; the sum stays.
            if (\App\Modules\Payroll\Support\SalaryVeil::hides($l->posting_rule)) {
                [$party, $words] = [null, [__('payroll.hidden_person')]];
            }

            return [(string) $l->id => [
                'id' => (string) $l->id,
                'date' => substr((string) $l->entry_date, 0, 10),
                'amount' => (int) $l->debit - (int) $l->credit,
                'text' => implode(' · ', array_unique(array_filter(array_map(fn ($w) => trim((string) $w), $words)))),
                'number' => $voucher?->number,
                'voucher_id' => $voucher === null ? null : (string) $voucher->id,
                'type' => $voucher?->voucher_type,
                'party' => $party,
                'reversal' => $l->reverses_entry_id !== null,
            ]];
        });
    }

    /** "৳৫০০ জমা" or "৳৫০০ তোলা". */
    public static function amountText(int $paisa): string
    {
        return ($paisa < 0 ? '− ' : '+ ').Money::show($paisa);
    }
}
