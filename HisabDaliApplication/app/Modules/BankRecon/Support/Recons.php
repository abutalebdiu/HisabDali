<?php

namespace App\Modules\BankRecon\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalLine;
use App\Models\Voucher;
use App\Modules\BankRecon\Models\BankRecon;
use App\Modules\BankRecon\Models\BankReconLine;
use App\Modules\BankRecon\Models\BankReconMatch;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Imports\Support\SheetReader;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M13.16 The only place that writes bank reconciliations. Matching posts
 * nothing; an entry for a bank charge or interest is written only by
 * writeEntries(), when a person asked for it, through CategoryVouchers like
 * any other expense or income. A finished statement is locked until it is
 * opened again with a reason. Every step locks the statement's row first.
 * Added by hand (batch 15).
 */
final class Recons
{
    // -------------------------------------------------------- the statement

    /** Accounts that have a statement, id => label. @return array<string, string> */
    public static function accountOptions(Business $business): array
    {
        return MoneyAccounts::query($business)->whereIn('subtype', (array) ReconSettings::get('account_subtypes'))->get()
            ->mapWithKeys(fn (Account $a) => [(string) $a->id => $a->optionLabel()])->all();
    }

    /** What the next statement of an account starts with. @return array{starts_on: ?string, opening_paisa: ?int} */
    public static function next(Business $business, ?string $accountId): array
    {
        $last = $accountId === null ? null : BankRecon::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('account_id', $accountId)->orderByDesc('ends_on')->first();

        return ['starts_on' => $last?->ends_on->addDay()->toDateString(), 'opening_paisa' => $last?->closing_paisa];
    }

    /** @param array{account_id: string, starts_on: string, ends_on: string, opening_paisa: int, closing_paisa: int, note: ?string} $data */
    public static function create(Business $business, array $data, ?string $userId): BankRecon
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            self::fits($business, $data);
            $recon = new BankRecon;
            $recon->forceFill($data + ['business_id' => $business->getKey(), 'created_by' => $userId])->save();
            self::audit($recon, 'created');

            return $recon->refresh();
        });
    }

    /** The account stays; other days only when every line still fits them. */
    public static function update(Business $business, BankRecon $recon, array $data): BankRecon
    {
        return self::change($recon, function (BankRecon $row) use ($business, $data) {
            $data['account_id'] = (string) $row->account_id;
            self::fits($business, $data, (string) $row->getKey());

            if ($row->lines()->where(fn ($q) => $q->where('happened_on', '<', $data['starts_on'])->orWhere('happened_on', '>', $data['ends_on']))->exists()) {
                throw new ReconException('lines_outside', field: 'starts_on');
            }

            $row->forceFill($data)->save();
            self::audit($row, 'updated');
        });
    }

    /** An open statement and its matches; entries written from it stay in the books. */
    public static function delete(BankRecon $recon): void
    {
        self::change($recon, function (BankRecon $row) {
            self::audit($row, 'deleted');
            $row->delete();
        }, refresh: false);
    }

    // ------------------------------------------------------------ its lines

    /** The bank's file is read at once and not kept; its rows wait on the statement until the columns are chosen. */
    public static function stage(BankRecon $recon, UploadedFile $file): BankRecon
    {
        $rows = SheetReader::raw($file->getRealPath(), $file->getClientOriginalExtension(), (int) ReconSettings::get('max_rows'));
        $guess = StatementReader::guess($rows);

        return self::change($recon, fn (BankRecon $row) => $row->forceFill([
            'staged' => ['rows' => array_map(null, array_keys($rows), array_values($rows)), 'header' => $guess['row'], 'map' => (object) $guess['map']],
            'file_name' => mb_substr($file->getClientOriginalName(), 0, 200), 'left_out' => null,
        ])->save());
    }

    /** @return array<int, list<string>> row number in the file => cells */
    public static function staged(BankRecon $recon): array
    {
        return array_column((array) ($recon->staged['rows'] ?? []), 1, 0);
    }

    public static function unstage(BankRecon $recon): BankRecon
    {
        return self::change($recon, fn (BankRecon $row) => $row->forceFill(['staged' => null, 'file_name' => null])->save());
    }

    /**
     * The waiting rows as lines, with the columns the person chose.
     *
     * @param  array<string, int>  $map
     * @return array{added: int, doubles: int, left: int}
     */
    public static function read(BankRecon $recon, int $header, array $map): array
    {
        $done = ['added' => 0, 'doubles' => 0, 'left' => 0];

        self::change($recon, function (BankRecon $row) use ($header, $map, &$done) {
            if ($row->staged === null) {
                throw new ReconException('no_file');
            }

            $read = StatementReader::lines(self::staged($row), $header, $map, $row->starts_on->toDateString(), $row->ends_on->toDateString());

            if ($read['lines'] === []) {
                throw new ReconException('no_lines', ['count' => Display::number(count($read['left']))], 'map');
            }

            $done = ['added' => count($read['lines']), 'doubles' => self::add($row, $read['lines']), 'left' => count($read['left'])];
            $row->forceFill(['staged' => null, 'left_out' => $read['left'] === [] ? null : array_slice($read['left'], 0, 100)])->save();
            self::audit($row, 'file_read', $done);
        });

        return $done;
    }

    /** One line typed by hand. @param array{date: string, details: ?string, ref: ?string, amount: int} $line amount signed paisa */
    public static function addLine(BankRecon $recon, array $line): bool
    {
        $double = false;
        self::change($recon, function (BankRecon $row) use ($line, &$double) {
            if ($line['date'] < $row->starts_on->toDateString() || $line['date'] > $row->ends_on->toDateString()) {
                throw new ReconException('date_outside', field: 'happened_on');
            }

            $double = self::add($row, [$line + ['balance' => null]]) > 0;
        });

        return $double;
    }

    public static function removeLine(BankRecon $recon, BankReconLine $line): void
    {
        self::change($recon, function (BankRecon $row) use ($line) {
            $line = $row->lines()->whereKey($line->getKey())->lockForUpdate()->firstOrFail();

            if ($line->isMatched()) {
                throw new ReconException('line_matched');
            }

            $line->delete();
        });
    }

    /** It really happened twice. */
    public static function keepDouble(BankRecon $recon, BankReconLine $line): void
    {
        self::change($recon, fn (BankRecon $row) => $row->lines()->whereKey($line->getKey())->firstOrFail()->forceFill(['is_double' => false])->save());
    }

    // ------------------------------------------------------------- matching

    /** @return list<array{bank: list<string>, books: list<string>, sure: bool, why: string}> */
    public static function suggestions(\Illuminate\Support\Collection $lines, \Illuminate\Support\Collection $entries): array
    {
        return Matcher::suggest(
            $lines->map(fn (BankReconLine $l) => ['id' => (string) $l->id, 'date' => $l->happened_on->toDateString(), 'amount' => $l->amount_paisa, 'text' => $l->text()])->values()->all(),
            $entries->map(fn (array $e) => ['id' => $e['id'], 'date' => $e['date'], 'amount' => $e['amount'], 'text' => $e['text']])->values()->all(),
        );
    }

    /**
     * The person agreed: these are the same money. All of them or none.
     *
     * @param  list<array{bank: list<string>, books: list<string>}>  $pairs
     * @return int how many matches were made
     */
    public static function match(BankRecon $recon, array $pairs, string $how, ?string $userId): int
    {
        try {
            self::change($recon, function (BankRecon $row) use ($pairs, $how, $userId) {
                foreach ($pairs as $pair) {
                    self::tie($row, $pair['bank'], $pair['books'], $how, $userId);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw new ReconException('taken');
        }

        return count($pairs);
    }

    /** Taken apart again; an entry written from the line stays in the books. */
    public static function undo(BankRecon $recon, string $matchId): void
    {
        self::change($recon, fn (BankRecon $row) => BankReconMatch::query()->withoutGlobalScope('business')->where('bank_recon_id', $row->getKey())->whereKey($matchId)->firstOrFail()->delete());
    }

    /**
     * Bank charges, interest and the like that are not in the books: one expense (money out) or income (money in) for each
     * line, on the bank's day, matched with its line at once.
     *
     * @param  list<string>  $lineIds  all in or all out
     * @return int how many vouchers
     */
    public static function writeEntries(Business $business, BankRecon $recon, array $lineIds, string $categoryId, ?string $userId): int
    {
        $made = 0;

        self::change($recon, function (BankRecon $row) use ($business, $lineIds, $categoryId, $userId, &$made) {
            $lines = self::lockedLines($row, $lineIds);
            $type = self::entryType($lines);

            if ($type === null) {
                throw new ReconException('both_ways', field: 'category_id');
            }

            if (! array_key_exists($categoryId, CategoryVouchers::categoryOptions($type))) {
                throw new ReconException('category.'.$type, field: 'category_id');
            }

            foreach ($lines as $line) {
                $amount = abs($line->amount_paisa);
                $voucher = CategoryVouchers::record($business, $type, [
                    'voucher_date' => $line->happened_on->toDateString(),
                    'receipt_no' => $line->ref,
                    'notes' => mb_substr((string) __('bank_recons.voucher_note', ['details' => $line->text()], 'bn'), 0, 250),
                    'lines' => [['account_id' => $categoryId, 'amount_paisa' => $amount, 'description' => mb_substr((string) $line->details, 0, 200)]],
                    'payments' => [['account_id' => (string) $row->account_id, 'amount_paisa' => $amount]],
                ], $userId);
                self::tie($row, [(string) $line->id], self::ledgerLines($voucher, (string) $row->account_id), BankReconMatch::MADE, $userId);
                $made++;
            }

            self::audit($row, 'entries_written', ['count' => $made, 'type' => $type]);
        });

        return $made;
    }

    /** expense for lines that all went out, income for lines that all came in, null for both or none. */
    public static function entryType(iterable $lines): ?string
    {
        $signs = collect($lines)->map(fn (BankReconLine $l) => $l->amount_paisa <=> 0)->unique();

        return $signs->count() !== 1 ? null : ($signs->first() < 0 ? 'expense' : 'income');
    }

    /** What the bank's words say the line is: charge, interest or null. */
    public static function hint(BankReconLine $line): ?string
    {
        $text = mb_strtolower((string) $line->details);
        $kind = $line->amount_paisa < 0 ? 'charge' : 'interest';

        foreach ((array) ReconSettings::get('words.'.$kind) as $word) {
            if (preg_match('/(^|[^\p{L}])'.preg_quote($word, '/').'(e?s)?(?![\p{L}\p{M}])/u', $text)) {
                return $kind;
            }
        }

        return null;
    }

    // ------------------------------------------------------- the end of it

    /** What keeps the statement from being finished: file, no_lines, doubles, sum; null = nothing. */
    public static function whyNotFinish(BankRecon $recon, array $figures): ?string
    {
        return match (true) {
            $recon->staged !== null => 'file',
            $figures['n']['lines'] === 0 && $figures['closing'] !== $figures['opening'] => 'no_lines',
            $figures['n']['doubles'] > 0 => 'doubles',
            $figures['sum_off'] !== 0 => 'sum',
            default => null,
        };
    }

    /** Something is left at the bank or not explained: finishing needs words about it. */
    public static function needsNote(array $figures): bool
    {
        return $figures['n']['only_bank'] > 0 || $figures['off'] !== 0;
    }

    public static function finish(BankRecon $recon, ?string $note, ?string $userId): BankRecon
    {
        return self::change($recon, function (BankRecon $row) use ($note, $userId) {
            $figures = ReconBooks::figures($row);
            $why = self::whyNotFinish($row, $figures);

            if ($why !== null) {
                throw new ReconException('finish.'.$why, ['amount' => Money::show($figures['sum_off'])], 'finish_note');
            }

            if (self::needsNote($figures) && blank($note)) {
                throw new ReconException('note_needed', field: 'finish_note');
            }

            // As it stands now: a later entry in the books must not change a finished sheet.
            $sheet = ['figures' => $figures, 'only_books' => ReconBooks::onlyBooks($row)->values()->all(), 'only_bank' => ReconSheet::bankRows(ReconBooks::openLines($row))];
            $row->forceFill(['state' => BankRecon::DONE, 'sheet' => $sheet, 'finish_note' => blank($note) ? null : $note, 'finished_by' => $userId, 'finished_at' => now()])->save();
            self::audit($row, 'finished', array_filter(['off' => $figures['off'], 'note' => $note]));
        });
    }

    /** Only the last finished one of an account: a later one stands on it. */
    public static function reopen(BankRecon $recon, string $reason): BankRecon
    {
        return DB::transaction(function () use ($recon, $reason) {
            $row = self::locked($recon);

            if ($row->isOpen()) {
                throw new ReconException('open_already');
            }

            if (BankRecon::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('account_id', $row->account_id)
                ->where('state', BankRecon::DONE)->where('ends_on', '>', $row->ends_on->toDateString())->exists()) {
                throw new ReconException('later_done');
            }

            $row->forceFill(['state' => BankRecon::OPEN, 'sheet' => null, 'finish_note' => null, 'finished_by' => null, 'finished_at' => null])->save();
            self::audit($row, 'reopened', ['reason' => $reason]);

            return $row->refresh();
        });
    }

    // -------------------------------------------------------------- inside

    /** Under the statement's lock, only while it is open. */
    private static function change(BankRecon $recon, Closure $do, bool $refresh = true): BankRecon
    {
        return DB::transaction(function () use ($recon, $do, $refresh) {
            $row = self::locked($recon);

            if (! $row->isOpen()) {
                throw new ReconException('locked');
            }

            $do($row);

            return $refresh ? $row->refresh() : $row;
        });
    }

    private static function locked(BankRecon $recon): BankRecon
    {
        return BankRecon::query()->withoutGlobalScope('business')->where('business_id', $recon->business_id)->whereKey($recon->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function fits(Business $business, array $data, ?string $exceptId = null): void
    {
        // Two people making the same month at once: one waits for the other.
        Account::query()->withoutGlobalScope('business')->whereKey($data['account_id'])->lockForUpdate()->first();

        $other = BankRecon::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('account_id', $data['account_id'])
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->where('starts_on', '<=', $data['ends_on'])->where('ends_on', '>=', $data['starts_on'])->first();

        if ($other !== null) {
            throw new ReconException('overlaps', ['period' => $other->periodText()], 'starts_on');
        }
    }

    /** @param list<array{date: string, details: ?string, ref: ?string, amount: int, balance: ?int}> $lines @return int how many look like one that is there already */
    private static function add(BankRecon $row, array $lines): int
    {
        $no = (int) BankReconLine::query()->withoutGlobalScope('business')->where('bank_recon_id', $row->getKey())->max('line_no');
        $dates = array_column($lines, 'date');
        $have = [];

        BankReconLine::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->whereBetween('happened_on', [min($dates), max($dates)])
            ->whereIn('bank_recon_id', BankRecon::query()->withoutGlobalScope('business')->where('account_id', $row->account_id)->select('id'))->get()
            ->each(function (BankReconLine $l) use (&$have) {
                $have[self::sign($l->happened_on->toDateString(), $l->amount_paisa, $l->details, $l->ref)][] = $l->balance_paisa;
            });

        $rows = [];
        $doubles = 0;

        foreach ($lines as $line) {
            $sign = self::sign($line['date'], $line['amount'], $line['details'], $line['ref']);
            // The bank's running balance tells two equal lines apart.
            $double = collect($have[$sign] ?? [])->contains(fn ($balance) => $balance === null || $line['balance'] === null || (int) $balance === $line['balance']);
            $have[$sign][] = $line['balance'];
            $doubles += $double ? 1 : 0;
            $rows[] = [
                'id' => (string) Str::uuid7(), 'business_id' => $row->business_id, 'bank_recon_id' => $row->getKey(), 'line_no' => ++$no,
                'happened_on' => $line['date'], 'details' => $line['details'], 'ref' => $line['ref'], 'amount_paisa' => $line['amount'], 'balance_paisa' => $line['balance'],
                'is_double' => $double, 'created_at' => now(), 'updated_at' => now(),
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('bank_recon_lines')->insert($chunk);
        }

        return $doubles;
    }

    private static function sign(string $date, int $amount, ?string $details, ?string $ref): string
    {
        return implode('|', [$date, $amount, preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($details.' '.$ref))]);
    }

    private static function tie(BankRecon $row, array $lineIds, array $ledgerIds, string $how, ?string $userId): void
    {
        $lines = self::lockedLines($row, $lineIds);
        $ledgerIds = array_values(array_unique($ledgerIds));
        $entries = ReconBooks::free($row, $ledgerIds);

        if ($ledgerIds === [] || $entries->count() !== count($ledgerIds)) {
            throw new ReconException($ledgerIds === [] ? 'pick_both' : 'taken');
        }

        if ((int) $lines->sum('amount_paisa') !== $entries->sum()) {
            throw new ReconException('not_equal', ['bank' => ReconBooks::amountText((int) $lines->sum('amount_paisa')), 'books' => ReconBooks::amountText($entries->sum())]);
        }

        $match = new BankReconMatch;
        $match->forceFill(['business_id' => $row->business_id, 'account_id' => $row->account_id, 'bank_recon_id' => $row->getKey(), 'how' => $how, 'created_by' => $userId])->save();
        DB::table('bank_recon_match_entries')->insert(array_map(fn (string $id) => [
            'id' => (string) Str::uuid7(), 'business_id' => $row->business_id, 'bank_recon_match_id' => $match->getKey(), 'ledger_line_id' => $id,
        ], $ledgerIds));
        BankReconLine::query()->withoutGlobalScope('business')->whereKey($lines->modelKeys())->update(['bank_recon_match_id' => $match->getKey(), 'is_double' => false]);
    }

    /** Lines not matched yet, of this statement or an earlier one of the account. */
    private static function lockedLines(BankRecon $row, array $ids): \Illuminate\Database\Eloquent\Collection
    {
        $ids = array_values(array_unique($ids));
        $lines = BankReconLine::query()->withoutGlobalScope('business')->whereIn('bank_recon_id', ReconBooks::statementIds($row))->whereKey($ids)->whereNull('bank_recon_match_id')
            ->orderBy('happened_on')->orderBy('line_no')->lockForUpdate()->get();

        if ($ids === [] || $lines->count() !== count($ids)) {
            throw new ReconException($ids === [] ? 'pick_both' : 'taken');
        }

        return $lines;
    }

    /** @return list<string> */
    private static function ledgerLines(Voucher $voucher, string $accountId): array
    {
        return JournalLine::query()->withoutGlobalScope('business')->where('entry_id', $voucher->journal_entry_id)->where('account_id', $accountId)->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    private static function audit(BankRecon $recon, string $action, array $meta = []): void
    {
        $recon->loadMissing('account');
        Audit::record('core.ledger.bank_recon.'.$action, $recon,
            summary: __('bank_recons.audit.'.$action, ['account' => $recon->account?->label(), 'period' => $recon->auditLabel()], 'bn'),
            meta: $meta, business: (string) $recon->business_id);
    }
}
