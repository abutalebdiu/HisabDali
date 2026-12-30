<?php

namespace App\Modules\Ledger\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Modules\MessMoney\Support\MonthGate;
use App\Modules\Parties\Models\Party;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M13.11 The posting service: the one way every module writes the ledger
 * (SRS R1 Part 2b M13.11, BR-POST-01 to 09). Users never see it; they see
 * their sale or expense.
 *
 *     use App\Modules\Ledger\Support\Posting;
 *
 *     $entry = Posting::post(
 *         business: $business,
 *         date: '2026-12-09',
 *         lines: [
 *             '1010' => ['debit' => 400000],                         // ৳4,000.00 cash in
 *             '1100' => ['debit' => 200000, 'party_id' => $karim],   // ৳2,000.00 due
 *             '4010' => ['credit' => 600000],                        // crop sales
 *         ],
 *         source: $sale,                         // a model, or ['type' => 'sale', 'id' => '…']
 *         dimensions: ['operation_id' => $cycleId],  // default for every line
 *         memo: 'বিক্রি: আমন ধান ৫ মণ',
 *         rule: 'sale.v1',
 *     );
 *
 *     Posting::reverse($entry, 'ভুল দাম লেখা হয়েছিল');
 *
 * Lines are keyed by account code ("1010") or account id, and say
 * ['debit' => paisa] or ['credit' => paisa] with optional party_id,
 * asset_id, operation_id, branch_id, fund_id (M48.05, batch 30) and description. A plain int is a
 * short form: positive = debit, negative = credit ('1010' => 400000). To
 * use one account twice (two workers on 5140), pass a list instead:
 * [['account' => '5140', 'debit' => 50000, 'party_id' => …], …].
 * Amounts are whole paisa (int, or a string of digits); never floats.
 *
 * What it does, inside one DB transaction (a savepoint when the caller
 * already has one, so a later failure of the caller rolls it all back):
 * locks the business row (BooksLock) and reads status and lock date
 * (BR-M13.11-05); drops zero lines (FR-M13.11-05; returns null when none
 * is left); resolves codes to this business's accounts (FR-M13.11-07);
 * checks every line has one side, parties where the account needs one
 * (BR-LED-02) and that every id belongs to the business (FR-M13.11-09);
 * checks Σ debit = Σ credit, never adding a line itself (FR-M13.11-06);
 * dates the entry by channel against the lock date (BR-M13.11-04); and
 * writes one original entry per (business, source, event). Posting the
 * same source and event again with the same lines returns the first
 * entry; with other lines it fails with "conflict" (FR-M13.11-04).
 *
 * Closing a year (M13.20, batch 21): closing: true marks every line of the
 * entry with is_closing, and the reversal of such an entry marks its own.
 * Reports of income and expense leave these lines out, balances keep them.
 * A closing line on an account that needs a party may stand without one,
 * since the whole account is closed at once. Only the YearClose module uses it.
 *
 * Every refusal is a PostingException with a reason (see that class).
 *
 * Not built yet (stand-ins written down in the batch report): the posting
 * rule registry and its module check (FR-M13.11-12, M31.01), sync_changes
 * rows (M25), party_balances (M07.01), the default branch (M02 branches),
 * asset from operation (M41), the owner's NTF-38 notice and the nightly
 * integrity check.
 */
final class Posting
{
    public const ONLINE = 'online';

    public const SYNC = 'sync';

    public const SYSTEM = 'system';

    /** Dimension columns a line may carry (MOD M13 rule: columns, never JSON). */
    public const DIMENSIONS = ['party_id', 'asset_id', 'operation_id', 'branch_id', 'fund_id'];

    /**
     * Post one balanced entry. Returns the entry (wasRecentlyCreated false
     * when it was already posted), or null when every line was zero.
     *
     * @param  array<string|int, mixed>  $lines
     * @param  Model|array{type: string, id: string|int}  $source
     * @param  array{party_id?: ?string, asset_id?: ?string, operation_id?: ?string, branch_id?: ?string}  $dimensions
     */
    public static function post(
        Business|string $business,
        string|DateTimeInterface $date,
        array $lines,
        Model|array $source,
        array $dimensions = [],
        ?string $memo = null,
        string $event = 'posted',
        string $channel = self::ONLINE,
        ?string $rule = null,
        ?string $voucherId = null,
        ?string $userId = null,
        bool $closing = false,
    ): ?JournalEntry {
        [$sourceType, $sourceId] = self::sourceOf($source);
        $rule ??= ($sourceType === JournalEntry::MANUAL ? 'manual' : 'generic').'.v1';
        $date = $date instanceof DateTimeInterface ? Carbon::instance($date)->toDateString() : (string) $date;

        self::checkHeader($channel, $rule, $event, $memo, $date);
        $businessId = $business instanceof Business ? $business->getKey() : $business;

        return DB::transaction(function () use ($businessId, $date, $lines, $sourceType, $sourceId, $dimensions, $memo, $event, $channel, $rule, $voucherId, $userId, $closing) {
            $business = self::lockBusiness($businessId, $channel);
            $normal = self::resolve($business, self::normalise($lines, $dimensions), $closing);

            if ($normal === []) {
                return null;
            }

            self::checkLines($normal);
            [$entryDate, $late] = self::dateFor($business, $date, $channel);

            $existing = self::find($business, ['type' => $sourceType, 'id' => $sourceId], $event);

            if ($existing) {
                return self::same($existing, $normal);
            }

            // Batch 51 (M54.05): a finished month of a mess keeps its costs.
            if (! $closing && ($to = MonthGate::day($business, array_column($normal, 'account_id'), $entryDate, $channel)) !== $entryDate) {
                [$entryDate, $late] = [$to, true];
            }

            try {
                return DB::transaction(fn () => self::write($business, [
                    'entry_date' => $entryDate,
                    'entry_kind' => JournalEntry::ORIGINAL,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'event_key' => $event,
                    'voucher_id' => $voucherId,
                    'total' => array_sum(array_column($normal, 'debit')),
                    'posting_rule' => $rule,
                    'description' => $memo,
                    'posted_late' => $late,
                    'written_on' => $late ? $date : null,
                    'posted_by' => $userId ?? Auth::id(),
                ], $normal));
            } catch (UniqueConstraintViolationException) {
                // Another request posted the same source first (concurrency): same lines → same entry.
                $existing = self::find($business, ['type' => $sourceType, 'id' => $sourceId], $event);

                return $existing ? self::same($existing, $normal) : throw new PostingException(PostingException::CONFLICT);
            }
        });
    }

    /**
     * Reverse an original entry: a new entry with every line's debit and
     * credit swapped and the same dimensions (FR-M13.11-13, -15). Dated on
     * the original date, or the day after the lock date when that date is
     * locked (BR-POST-04). A reversal is never reversed (BR-POST-05).
     */
    public static function reverse(JournalEntry|string $entry, string $reason, string $channel = self::ONLINE, ?string $userId = null): JournalEntry
    {
        $reason = trim($reason);
        [$min, $max] = LedgerSettings::range('reason');

        if (mb_strlen($reason) < $min || mb_strlen($reason) > $max) {
            throw new PostingException(PostingException::REASON_REQUIRED, ['min' => $min, 'max' => $max]);
        }

        $entryId = $entry instanceof JournalEntry ? $entry->getKey() : $entry;

        return DB::transaction(function () use ($entryId, $reason, $channel, $userId) {
            $original = JournalEntry::withoutGlobalScope('business')->with('lines')->find($entryId)
                ?? throw new PostingException(PostingException::FOREIGN_REFERENCE, [], 'entry not found');

            $business = self::lockBusiness($original->business_id, $channel);

            if ($original->isReversal()) {
                throw new PostingException(PostingException::REVERSAL_OF_REVERSAL);
            }
            if (! $original->isOriginal()) {
                throw new PostingException(PostingException::NOT_ORIGINAL);
            }
            if ($original->reversal()->exists()) {
                throw new PostingException(PostingException::ALREADY_REVERSED);
            }

            $lock = self::lockDate($business);
            $date = $original->entry_date->toDateString();
            $moved = $lock !== null && $date <= $lock;
            $to = $moved ? Carbon::parse($lock)->addDay()->toDateString() : $date;
            // Batch 51 (M54.05): nor does a cost leave a finished month of a mess.
            $gate = MonthGate::day($business, $original->lines->where('is_closing', false)->pluck('account_id')->all(), $to, $channel);
            [$to, $moved] = [$gate, $moved || $gate !== $to];

            $lines = $original->lines->map(fn (JournalLine $l) => [
                'account_id' => $l->account_id,
                'debit' => $l->credit,
                'credit' => $l->debit,
                'party_id' => $l->party_id,
                'asset_id' => $l->asset_id,
                'operation_id' => $l->operation_id,
                'branch_id' => $l->branch_id,
                'fund_id' => $l->fund_id,
                'description' => $l->description,
                'is_closing' => $l->is_closing,
            ])->all();

            try {
                return DB::transaction(fn () => self::write($business, [
                    'entry_date' => $to,
                    'entry_kind' => JournalEntry::REVERSAL,
                    'source_type' => $original->source_type,
                    'source_id' => $original->source_id,
                    'event_key' => $original->event_key,
                    'voucher_id' => $original->voucher_id,
                    'reverses_entry_id' => $original->getKey(),
                    'reason' => $reason,
                    'total' => $original->total,
                    // The stored rule, never today's (FR-M13.11-15).
                    'posting_rule' => $original->posting_rule,
                    'description' => $original->description,
                    'posted_late' => $moved,
                    'written_on' => $moved ? $date : null,
                    'posted_by' => $userId ?? Auth::id(),
                ], $lines));
            } catch (UniqueConstraintViolationException) {
                // Two reversals at the same moment: one wins (UNIQUE reverses_entry_id).
                throw new PostingException(PostingException::ALREADY_REVERSED);
            }
        });
    }

    /** The original entry of a source and event, if it was posted. */
    public static function find(Business|string $business, Model|array $source, string $event = 'posted'): ?JournalEntry
    {
        [$type, $id] = self::sourceOf($source);

        return JournalEntry::withoutGlobalScope('business')
            ->where('business_id', $business instanceof Business ? $business->getKey() : $business)
            ->where('source_type', $type)->where('source_id', $id)->where('event_key', $event)
            ->where('entry_kind', JournalEntry::ORIGINAL)
            ->with('lines')
            ->first();
    }

    /**
     * Refuse a day in a closed period for a paper that writes no entry itself
     * (goods moved from store to store), the way post() refuses one that does:
     * only online, a phone's paper is taken (batch 21).
     *
     * @throws PostingException
     */
    public static function assertOpen(Business|string $business, string $date, string $channel = self::ONLINE): void
    {
        self::dateFor(self::lockBusiness($business instanceof Business ? $business->getKey() : $business, $channel), $date, $channel);
    }

    /** @return array{0: string, 1: string} source type and id */
    public static function sourceOf(Model|array $source): array
    {
        if ($source instanceof Model) {
            $type = $source->getMorphClass();
            $id = (string) $source->getKey();
        } else {
            $type = (string) ($source['type'] ?? '');
            $id = (string) ($source['id'] ?? '');
        }

        if ($type === '' || $id === '' || strlen($type) > 120 || strlen($id) > 64) {
            throw new PostingException(PostingException::BAD_SOURCE, [], 'source needs a type and an id');
        }

        return [$type, $id];
    }

    // ------------------------------------------------------------------ steps

    private static function checkHeader(string $channel, string $rule, string $event, ?string $memo, string $date): void
    {
        if (! in_array($channel, [self::ONLINE, self::SYNC, self::SYSTEM], true)) {
            throw new PostingException(PostingException::BAD_SOURCE, [], "unknown channel {$channel}");
        }
        if (! preg_match('/^[a-z_]+(\.[a-z_]+)*\.v[0-9]+$/', $rule) || strlen($rule) > 40) {
            throw new PostingException(PostingException::BAD_SOURCE, [], "bad posting rule {$rule}");
        }
        if (! preg_match('/^[a-z][a-z0-9_]{0,39}$/', $event)) {
            throw new PostingException(PostingException::BAD_SOURCE, [], "bad event key {$event}");
        }
        if ($memo !== null && mb_strlen($memo) > 250) {
            throw new PostingException(PostingException::BAD_LINE, [], 'memo longer than 250');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < '2000-01-01') {
            throw new PostingException(PostingException::BAD_LINE, [], "bad date {$date}");
        }
        if ($date > Carbon::now('Asia/Dhaka')->toDateString()) {
            // BR-DATE-01: never after today in Dhaka.
            throw new PostingException(PostingException::FUTURE_DATE);
        }
    }

    /**
     * The lock of the business row (BR-M13.11-05), then its status (BR-M13.11-07). Batch 47: the lock of BooksLock and
     * not FOR SHARE: two people who both shared the row and then wanted a number of a voucher waited for each other.
     */
    private static function lockBusiness(string $businessId, string $channel): Business
    {
        $business = Business::query()->whereKey($businessId)->lock(BooksLock::MODE)->first()
            ?? throw new PostingException(PostingException::FOREIGN_REFERENCE, [], 'business not found');

        if ($business->status === 'closed' || ($business->status === 'suspended')) {
            throw new PostingException(PostingException::BUSINESS_SUSPENDED);
        }

        return $business;
    }

    private static function lockDate(Business $business): ?string
    {
        $raw = $business->getAttribute('lock_date');

        return $raw ? Carbon::parse($raw)->toDateString() : null;
    }

    /** @return array{0: string, 1: bool} entry date and posted_late (BR-M13.11-04) */
    private static function dateFor(Business $business, string $date, string $channel): array
    {
        $lock = self::lockDate($business);

        if ($lock === null || $date > $lock) {
            return [$date, false];
        }

        if ($channel === self::ONLINE) {
            throw new PostingException(PostingException::PERIOD_LOCKED, ['date' => $lock]);
        }

        return [Carbon::parse($lock)->addDay()->toDateString(), true];
    }

    /**
     * Turn the caller's lines into rows with account (code or id), debit,
     * credit and the dimensions, dropping zero lines.
     *
     * @return list<array<string, mixed>>
     */
    private static function normalise(array $lines, array $dimensions): array
    {
        $defaults = array_intersect_key($dimensions, array_flip(self::DIMENSIONS));
        $rows = [];

        foreach ($lines as $key => $spec) {
            if (array_is_list($lines)) {
                $account = is_array($spec) ? (string) ($spec['account'] ?? '') : '';
            } else {
                $account = (string) $key;
            }

            if (is_int($spec)) {
                $spec = $spec >= 0 ? ['debit' => $spec] : ['credit' => -$spec];
            }

            if ($account === '' || ! is_array($spec)) {
                throw new PostingException(PostingException::BAD_LINE, [], 'each line needs an account and an amount');
            }

            $row = [
                'account' => $account,
                'debit' => self::amount($spec['debit'] ?? 0),
                'credit' => self::amount($spec['credit'] ?? 0),
                'description' => isset($spec['description']) ? (string) $spec['description'] : null,
            ];

            foreach (self::DIMENSIONS as $dim) {
                $value = array_key_exists($dim, $spec) ? $spec[$dim] : ($defaults[$dim] ?? null);
                $row[$dim] = $value === null || $value === '' ? null : (string) $value;
            }

            if ($row['debit'] === 0 && $row['credit'] === 0) {
                continue; // FR-M13.11-05
            }

            if ($row['debit'] > 0 && $row['credit'] > 0) {
                throw new PostingException(PostingException::BAD_LINE, [], "account {$account} has both sides");
            }

            if ($row['description'] !== null && mb_strlen($row['description']) > 200) {
                throw new PostingException(PostingException::BAD_LINE, [], 'line description longer than 200');
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /** Whole paisa from an int or a string of ASCII digits; floats and "৪০০০" are refused. */
    private static function amount(mixed $value): int
    {
        if (is_string($value) && preg_match('/^\d{1,15}$/', $value)) {
            $value = (int) $value;
        }

        if (! is_int($value) || $value < 0 || $value > (int) LedgerSettings::get('max_amount_paisa')) {
            throw new PostingException(PostingException::BAD_AMOUNT, [], 'amounts are whole paisa, 0 to the limit');
        }

        return $value;
    }

    /**
     * Codes and ids to this business's accounts; dimension ids must belong
     * to the business.
     *
     * @return list<array<string, mixed>>
     */
    private static function resolve(Business $business, array $rows, bool $closing = false): array
    {
        if ($rows === []) {
            return [];
        }

        $refs = array_unique(array_column($rows, 'account'));
        $accounts = Account::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())
            ->where(fn ($q) => $q->whereIn('code', $refs)->orWhereIn('id', array_filter($refs, fn ($r) => Str::isUuid($r))))
            ->get();

        $byCode = $accounts->keyBy('code');
        $byId = $accounts->keyBy('id');

        $partyIds = array_values(array_unique(array_filter(array_column($rows, 'party_id'))));
        $parties = $partyIds === [] ? collect() : Party::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->whereIn('id', $partyIds)->pluck('id');

        foreach ($rows as $i => $row) {
            /** @var Account|null $account */
            $account = $byId->get($row['account']) ?? $byCode->get($row['account']);

            if (! $account) {
                // A uuid of another business's account, or a code this business does not have.
                throw new PostingException(Str::isUuid($row['account']) ? PostingException::FOREIGN_REFERENCE : PostingException::ACCOUNT_MISSING, ['account' => $row['account']], "account {$row['account']}");
            }

            if ($account->requires_party && $row['party_id'] === null && ! $closing) {
                throw new PostingException(PostingException::PARTY_REQUIRED, ['account' => $account->code], "account {$account->code} needs a party");
            }

            if ($row['party_id'] !== null && ! $parties->contains($row['party_id'])) {
                throw new PostingException(PostingException::FOREIGN_REFERENCE, [], 'party of another business');
            }

            foreach (['asset_id', 'operation_id', 'branch_id', 'fund_id'] as $dim) {
                // Their tables are not built yet: only the shape is checked.
                if ($row[$dim] !== null && ! Str::isUuid($row[$dim])) {
                    throw new PostingException(PostingException::FOREIGN_REFERENCE, [], "bad {$dim}");
                }
            }

            unset($rows[$i]['account']);
            $rows[$i] = ['account_id' => $account->getKey(), 'is_closing' => $closing] + $rows[$i];
        }

        return array_values($rows);
    }

    private static function checkLines(array $rows): void
    {
        if (count($rows) < 2) {
            throw new PostingException(PostingException::TOO_FEW_LINES);
        }

        if (count($rows) > (int) LedgerSettings::get('max_lines')) {
            throw new PostingException(PostingException::TOO_MANY_LINES);
        }

        $debit = array_sum(array_column($rows, 'debit'));
        $credit = array_sum(array_column($rows, 'credit'));

        if ($debit !== $credit) {
            throw new PostingException(PostingException::UNBALANCED, [], "debit {$debit} credit {$credit}");
        }
    }

    /** The already posted entry when its lines are the same (FR-M13.11-04). */
    private static function same(JournalEntry $existing, array $rows): JournalEntry
    {
        $key = fn (array $r) => implode('|', [$r['account_id'], $r['debit'], $r['credit'], $r['party_id'] ?? '', $r['asset_id'] ?? '', $r['operation_id'] ?? '', $r['branch_id'] ?? '', $r['fund_id'] ?? '']);
        $old = $existing->lines->map(fn (JournalLine $l) => $key($l->only(['account_id', 'debit', 'credit', 'party_id', 'asset_id', 'operation_id', 'branch_id', 'fund_id'])))->all();
        $new = array_map($key, $rows);

        if ($old !== $new) {
            throw new PostingException(PostingException::CONFLICT, [], "source {$existing->source_type} {$existing->source_id} already posted with other lines");
        }

        return $existing;
    }

    /** Insert the entry and its lines. The only place that writes the ledger tables. */
    private static function write(Business $business, array $entry, array $rows): JournalEntry
    {
        $model = new JournalEntry;
        $model->forceFill($entry + ['business_id' => $business->getKey(), 'posted_at' => now()])->save();

        foreach (array_values($rows) as $i => $row) {
            $line = new JournalLine;
            $line->forceFill([
                'entry_id' => $model->getKey(),
                'business_id' => $business->getKey(),
                'entry_date' => $entry['entry_date'],
                'line_no' => $i + 1,
                'account_id' => $row['account_id'],
                'debit' => $row['debit'],
                'credit' => $row['credit'],
                'party_id' => $row['party_id'] ?? null,
                'asset_id' => $row['asset_id'] ?? null,
                'operation_id' => $row['operation_id'] ?? null,
                'branch_id' => $row['branch_id'] ?? null,
                'fund_id' => $row['fund_id'] ?? null,
                'description' => $row['description'] ?? null,
                'is_closing' => (bool) ($row['is_closing'] ?? false),
            ])->save();
        }

        return $model->load('lines');
    }
}
