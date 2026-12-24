<?php

namespace App\Modules\HomeMoney\Support;

use App\Models\Account;
use App\Models\JournalLine;
use App\Models\Voucher;
use App\Modules\Budgets\Support\Months;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M52.05 One account in one month, with what was in it after each entry.
 * An entry that was taken back and its reversal cancel out and are left out
 * when both are on the same day, as almost always. Reads the ledger only.
 * Added by hand (batch 32).
 */
final class AccountMonth
{
    /** @param list<array{day: string, what: string, words: ?string, in: int, out: int, left: int, url: ?string}> $rows oldest first */
    private function __construct(public readonly int $opening, public readonly int $in, public readonly int $out, public readonly int $closing, public readonly array $rows) {}

    public static function of(Account $account, string $month): self
    {
        $base = fn () => DB::table('ledger_lines as l')->where('l.business_id', $account->business_id)->where('l.account_id', $account->getKey());
        $opening = (int) $base()->where('l.entry_date', '<', Months::first($month))->selectRaw('COALESCE(SUM(l.debit) - SUM(l.credit), 0) AS s')->value('s');

        $lines = JournalLine::withoutGlobalScope('business')->where('ledger_lines.business_id', $account->business_id)->where('ledger_lines.account_id', $account->getKey())
            ->whereBetween('ledger_lines.entry_date', [Months::first($month), Months::last($month)])->join('ledger_entries as e', 'e.id', '=', 'ledger_lines.entry_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->where('r.entry_date', '=', DB::raw('e.entry_date'))
                ->where(fn ($w) => $w->whereColumn('r.reverses_entry_id', 'e.id')->orWhereColumn('r.id', 'e.reverses_entry_id')))
            ->orderBy('ledger_lines.entry_date')->orderBy('e.posted_at')->orderBy('e.id')->orderBy('ledger_lines.line_no')
            ->get(['ledger_lines.id', 'ledger_lines.entry_id', 'ledger_lines.entry_date', 'ledger_lines.debit', 'ledger_lines.credit', 'e.voucher_id as of_voucher', 'e.entry_kind as of_kind']);

        $told = [];
        foreach (EntryList::rows(Voucher::withoutGlobalScope('business')->whereIn('id', $lines->pluck('of_voucher')->filter()->unique()->all())->get()) as $row) {
            $told[(string) $row['voucher']->getKey()] = $row;
        }

        $left = $opening;
        $in = $out = 0;
        $rows = [];

        foreach ($lines as $line) {
            $row = $told[(string) $line->of_voucher] ?? null;
            $left += $line->debit - $line->credit;
            $in += $line->debit;
            $out += $line->credit;
            $move = $row !== null && $row['voucher']->voucher_type === 'account_transfer';
            $rows[] = [
                'day' => CarbonImmutable::parse($line->entry_date)->toDateString(),
                'what' => ($line->of_kind === 'reversal' ? __('home_money.undone').': ' : '').($row === null ? __('home_accounts.start.row') : ($move ? $row['place'] : $row['title'])),
                'words' => $row['words'] ?? null, 'in' => (int) $line->debit, 'out' => (int) $line->credit, 'left' => $left, 'url' => $row['url'] ?? null,
            ];
        }

        return new self($opening, $in, $out, $left, $rows);
    }

    /** For the paper and the file. @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>} */
    public function table(): array
    {
        $c = fn (string $key, bool $money = false) => ['key' => $key, 'label' => (string) __('home_accounts.cols.'.$key), 'money' => $money, 'align' => $money ? 'right' : 'left'];

        return [
            'columns' => [$c('day'), $c('what'), $c('words'), $c('in', true), $c('out', true), $c('left', true)],
            'rows' => array_map(fn (array $r) => ['day' => Display::date(CarbonImmutable::parse($r['day'])), 'what' => $r['what'], 'words' => (string) $r['words'],
                'in' => $r['in'] > 0 ? Money::show($r['in']) : '', 'out' => $r['out'] > 0 ? Money::show($r['out']) : '', 'left' => Money::signed($r['left'])], $this->rows),
        ];
    }
}
