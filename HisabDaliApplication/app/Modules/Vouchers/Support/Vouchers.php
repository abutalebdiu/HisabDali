<?php

namespace App\Modules\Vouchers\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Funds\Support\Funds;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\StockService;
use App\Support\Audit\Audit;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M13.12 The voucher engine: the one way vouchers and voucher_lines are
 * written (FR-M13.12-01). Every money document (sale, purchase, expense,
 * transfer, owner money, loan ...) is made here:
 *
 *     $voucher = Vouchers::create($business, 'account_transfer', [
 *         'voucher_date' => '2026-12-10',
 *         'notes' => 'এজেন্টের কাছে ক্যাশ আউট',
 *     ], [
 *         ['line_kind' => 'account', 'account_id' => $cash->id, 'amount_paisa' => 200000],
 *         ['line_kind' => 'payment', 'account_id' => $bkash->id, 'amount_paisa' => 200000],
 *         ['line_kind' => 'charge', 'account_id' => $charges->id, 'amount_paisa' => 3700, 'paid_from_account_id' => $bkash->id],
 *     ], $userId);
 *
 *     Vouchers::reverse($voucher, 'ভুল অ্যাকাউন্ট থেকে লেখা হয়েছিল');
 *
 * create() runs in one DB transaction (BR-POST-01):
 *  1. keeps only the known line columns, numbers the lines 1..n;
 *     an item line without amount_paisa gets round₂(qty × rate_paisa);
 *  2. computes subtotal (Σ item + account lines; types with subtotalMode
 *     'debit_side' count item lines and debit-side account lines; a voucher
 *     with only payment lines, like a collection or owner money, takes
 *     subtotal = Σ payment lines), shares the header discount over item and
 *     account lines (BR-M13.12-03; with no header discount, Σ of the lines'
 *     own discount_paisa is the discount), total = subtotal − discount,
 *     paid = Σ payment lines; refuses discount > subtotal and paid > total;
 *  3. checks every account, item and party id belongs to the business;
 *  4. runs the type's check(), then numbers the voucher (VoucherNumbers);
 *  5. saves the voucher and its lines;
 *  6. moves stock with the type's stockMoves() through StockService::move
 *     (source = the voucher) and puts the rows in $voucher->movements, so
 *     ledgerLines() can read their costs;
 *  7. posts the type's ledgerLines() through Posting::post (source = the
 *     voucher, voucherId, dimensions operation_id, asset_id and fund_id of the
 *     header; a line on an account that needs a party and names none gets
 *     the voucher's party_id) and stores journal_entry_id;
 *  8. writes the audit event <type auditPrefix>.created.
 *
 * reverse() asks the keepers (they lock their own papers), locks the voucher and
 * then the business, before any stock, as create() does (BooksLock); refuses one already reversed or one with a
 * posted voucher pointing to it (return, payment, correction), reverses the
 * stock (dated today) and the entry (dated by BR-POST-04), and marks it
 * reversed. The other voucher of an inter-business pair is reversed in the
 * same transaction (FR-M13.09-10).
 *
 * Errors: VoucherException (rules of the engine and the types),
 * PostingException (period locked, business suspended ...), StockException
 * (not enough stock ...). message() turns any of them into the person's text.
 *
 * Not built (stand-ins in the batch report): voucher_reversal_requests and
 * owner approval (a business with reversal_needs_owner_approval lets only
 * the owner reverse), document_sequences, sync_changes, preview(), the
 * origin hook, the server_computed refusal (web forms never send totals).
 */
final class Vouchers
{
    /** Header keys a caller may give. */
    public const HEADER = [
        'voucher_date', 'party_id', 'operation_id', 'asset_id', 'fund_id', 'ref_voucher_id', 'discount_paisa', 'notes', 'meta',
        'flags', 'counterpart_business_id', 'pair_id', 'number', 'client_uuid', 'id',
    ];

    /**
     * Make, post and return one voucher.
     *
     * @param  array<string, mixed>  $header  voucher_date (required), party_id, operation_id, asset_id, ref_voucher_id,
     *                                        discount_paisa, notes, meta, flags; counterpart_business_id and pair_id (inter-business);
     *                                        number (a phone's number), client_uuid / id (phone ids)
     * @param  list<array<string, mixed>>  $lines  each with line_kind and the voucher_lines columns (amount_paisa …)
     * @param  string|null  $channel  Posting channel; default online, or system for origin 'system'
     */
    public static function create(Business $business, string $type, array $header, array $lines, ?string $userId = null, string $origin = 'web', ?string $channel = null): Voucher
    {
        $handler = self::type($type);
        $userId ??= Auth::id();
        $channel ??= $origin === 'system' ? Posting::SYSTEM : Posting::ONLINE;

        if (! in_array($origin, Voucher::ORIGINS, true)) {
            $origin = 'app';
        }

        $header = array_intersect_key($header, array_flip(self::HEADER));
        $date = self::date($header['voucher_date'] ?? null);

        if (! empty($header['client_uuid']) && ($found = Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower((string) $header['client_uuid']))->first())) {
            return $found; // the same create sent again (FR-ID-03)
        }

        return DB::transaction(function () use ($business, $handler, $type, $header, $lines, $date, $userId, $origin, $channel) {
            $voucher = new Voucher;
            $voucher->forceFill([
                'business_id' => $business->getKey(),
                'voucher_type' => $type,
                'voucher_date' => $date,
                'status' => Voucher::POSTED,
                'party_id' => self::blankToNull($header['party_id'] ?? null),
                'operation_id' => self::blankToNull($header['operation_id'] ?? null),
                'asset_id' => self::blankToNull($header['asset_id'] ?? null),
                // Batch 30 (M48.05): the fund a mosque keeps apart; null = the general fund, and always null elsewhere.
                'fund_id' => Funds::forVoucher($business, $type, $header),
                'ref_voucher_id' => self::blankToNull($header['ref_voucher_id'] ?? null),
                'counterpart_business_id' => self::blankToNull($header['counterpart_business_id'] ?? null),
                'pair_id' => self::blankToNull($header['pair_id'] ?? null),
                'notes' => self::blankToNull($header['notes'] ?? null),
                'meta' => (array) ($header['meta'] ?? []),
                'flags' => array_values((array) ($header['flags'] ?? [])),
                'origin' => $origin,
                'created_by' => $userId,
            ]);

            if (! empty($header['id']) && Str::isUuid((string) $header['id'])) {
                $voucher->id = strtolower((string) $header['id']);
            }
            if (! empty($header['client_uuid']) && Str::isUuid((string) $header['client_uuid'])) {
                $voucher->client_uuid = strtolower((string) $header['client_uuid']);
            }

            $built = self::buildLines($business, $lines);
            self::totals($voucher, $built, $handler, $header);
            self::checkReferences($business, $voucher, $built);

            $handler->check($voucher, $built);

            BooksLock::take((string) $business->getKey()); // also for a number a phone brings (batch 47)
            $prefix = method_exists($handler, 'numberPrefix') ? $handler->numberPrefix($voucher) : $handler->prefix();
            $voucher->number = self::number($business, $prefix, $date, $header['number'] ?? null);
            $voucher->save();

            foreach ($built as $line) {
                $line->voucher_id = $voucher->getKey();
                $line->business_id = $business->getKey();
                $line->save();
            }

            $saved = $built->values();
            $voucher->setRelation('lines', $saved);

            // Stock first, so the ledger lines can use the costs of the movements.
            $moves = $handler->stockMoves($voucher, $saved);
            $rows = $moves === [] ? [] : StockService::move($business, $moves, $voucher, $date,
                reason: $voucher->notes, operationId: $voucher->operation_id, channel: $channel, userId: $userId);
            $voucher->setRelation('movements', collect($rows));

            $ledger = $handler->ledgerLines($voucher, $saved);

            if ($ledger !== []) {
                $entry = Posting::post(
                    business: $business,
                    date: $date,
                    lines: self::withParty($business, $ledger, $voucher->party_id),
                    source: $voucher,
                    dimensions: array_filter(['operation_id' => $voucher->operation_id, 'asset_id' => $voucher->asset_id, 'fund_id' => $voucher->fund_id]),
                    memo: method_exists($handler, 'memo') ? $handler->memo($voucher) : null,
                    channel: $channel,
                    rule: method_exists($handler, 'postingRule') ? $handler->postingRule($voucher) : $type.'.v1',
                    voucherId: $voucher->getKey(),
                    userId: $userId,
                );

                if ($entry) {
                    $voucher->journal_entry_id = $entry->getKey();
                    if ($entry->posted_late) {
                        $voucher->flags = array_values(array_unique([...(array) $voucher->flags, 'posted_late']));
                    }
                    $voucher->save();
                    $voucher->setRelation('journalEntry', $entry);
                }
            }

            // Batch 38: who has to know of every new voucher (VoucherWatcher); one that refuses stops all of it.
            foreach ((array) VoucherSettings::get('watchers') as $watcher) {
                $watcher::created($voucher, $origin, $channel);
            }

            // Batch 30: no fund but the general one goes below zero.
            Funds::guard($voucher);

            // Batch 26: a type whose sum is somebody's private matter (zakat, tax, pay) has auditsSum() say no.
            // Batch 32: so is every sum of a person's or a family's own book.
            $sum = (! method_exists($handler, 'auditsSum') || $handler->auditsSum()) && ! \App\Modules\Home\Support\Home::isPrivate($business);

            Audit::record(self::auditPrefix($handler).'.created', $voucher,
                summary: __($sum ? 'vouchers.audit.created' : 'vouchers.audit.created_quiet', ['type' => __('vouchers.types.'.$type, [], 'bn'), 'number' => $voucher->number, 'total' => self::taka($voucher->total_paisa)], 'bn'),
                meta: ['voucher_type' => $type, 'ledger_entry_id' => $voucher->journal_entry_id, ...($sum ? ['total_paisa' => $voucher->total_paisa] : []), 'origin' => $origin],
                business: $business);

            return $voucher->refresh()->setRelation('lines', $saved)->setRelation('movements', collect($rows));
        }, BooksLock::ATTEMPTS);
    }

    /**
     * Reverse a posted voucher (FR-M13.12-12, -13): its stock and its entry,
     * then status reversed. Also reverses the other voucher of an
     * inter-business pair.
     */
    public static function reverse(Voucher $voucher, string $reason, ?string $userId = null, string $channel = Posting::ONLINE): Voucher
    {
        $reason = trim($reason);
        [$min, $max] = VoucherSettings::range('reason');
        $userId ??= Auth::id();

        if (mb_strlen($reason) < $min || mb_strlen($reason) > $max) {
            throw new VoucherException('reason_required', __('vouchers.errors.reason', ['min' => $min, 'max' => $max]), ['field' => 'reason']);
        }

        // Batch 39 (M65): beside what an agent of mobile banking did there is no place for a number of a customer, from no page.
        if (in_array($voucher->voucher_type, ['mfs_entry', 'mfs_commission', 'recharge_load'], true) && \App\Modules\MfsFloats\Support\PlainWord::hasNumber($reason)) {
            throw new VoucherException('number_in_words', __('mfs_floats.errors.number_in_words'), ['field' => 'reason']);
        }

        return DB::transaction(function () use ($voucher, $reason, $userId, $channel) {
            // Batch 21: whoever keeps a plan next to its vouchers is asked first and told afterwards (VoucherKeeper).
            foreach ((array) VoucherSettings::get('keepers') as $keeper) {
                $keeper::beforeReverse($voucher);
            }

            // Batch 47: both halves of a pair before either is written, in one order whichever of the two was pressed.
            if ($voucher->pair_id !== null) {
                $pair = Voucher::withoutGlobalScope('business')->where('pair_id', $voucher->pair_id)->orderBy('id')->get(['id', 'business_id']);
                BooksLock::papers($pair->map(fn (Voucher $v) => (string) $v->id)->all(), $pair->map(fn (Voucher $v) => (string) $v->business_id)->all());
            }

            $done = self::reverseOne($voucher->getKey(), $reason, $userId, $channel);

            if ($done->pair_id !== null) {
                $other = Voucher::withoutGlobalScope('business')->where('pair_id', $done->pair_id)->whereKeyNot($done->getKey())->first();

                if ($other && $other->isPosted()) {
                    self::reverseOne($other->getKey(), $reason, $userId, $channel);
                }
            }

            foreach ((array) VoucherSettings::get('keepers') as $keeper) {
                $keeper::afterReverse($done);
            }

            return $done;
        }, BooksLock::ATTEMPTS);
    }

    /**
     * "ঠিক করুন" (FR-M13.12-14): reverse the old voucher and create the new one
     * of the same type in one transaction; the new one points to the old.
     *
     * @param  array<string, mixed>  $header
     * @param  list<array<string, mixed>>  $lines
     */
    public static function correct(Voucher $old, string $reason, array $header, array $lines, ?string $userId = null, string $origin = 'web'): Voucher
    {
        // Batch 30: the fund of a mosque is asked when both halves are done.
        return DB::transaction(fn () => Funds::correcting((string) $old->business_id, function () use ($old, $reason, $header, $lines, $userId, $origin) {
            $business = Business::query()->findOrFail($old->business_id);
            self::reverse($old, $reason, $userId);

            $new = self::create($business, $old->voucher_type, ['ref_voucher_id' => $old->getKey()] + $header + Funds::keep($old), $lines, $userId, $origin);

            // Batch 32 (M53.02): whose cost it is in a family stays with the corrected entry.
            \App\Modules\Family\Support\FamilyCosts::follow($old, $new);
            // Batch 33 (M54.03): so does who did the shopping of a mess.
            \App\Modules\MessMoney\Support\MessCosts::follow($old, $new);
            // Batch 34 (M55.06): the repair or the part of a tax it was paid for.
            \App\Modules\RentRepairs\Support\Costs::follow($old, $new);
            \App\Modules\RentTaxes\Support\Taxes::follow($old, $new);
            // Batch 36 (M60.03): the target of a company its commission was for.
            \App\Modules\CompanyDues\Support\Bonuses::follow($old, $new);
            // Batch 40 (M68.04): hired things and the bill of a team at an event.
            \App\Modules\EventCosts\Support\Costs::follow($old, $new);
            // Batch 42 (M72.02): the button, the round and the tons of a cost of a brick kiln.
            \App\Modules\BrickCosts\Support\Costs::follow($old, $new);
            // Batch 42 (M61.05, M70.04): so does the button of a cost of a mill, a cold storage or a factory.
            \App\Modules\IncomeExpense\Support\CategoryVouchers::keepMark('mill_cost', $old, $new);
            \App\Modules\IncomeExpense\Support\CategoryVouchers::keepMark('factory_cost', $old, $new);
            \App\Modules\IncomeExpense\Support\CategoryVouchers::keepMark('school_cost', $old, $new); // batch 43 (M73.05)
            \App\Modules\IncomeExpense\Support\CategoryVouchers::keepMark('coaching_cost', $old, $new); // batch 44 (M74.05)
            \App\Modules\IncomeExpense\Support\CategoryVouchers::keepMark('fish_cost', $old, $new); // batch 47 (M85.03)
            \App\Modules\FishDaily\Support\BeforeFish::follow($old, $new);
            // Batch 47 (M84.03): the parts of a job that were bought at another shop.
            \App\Modules\GarageBills\Support\OutsideParts::follow($old, $new);
            \App\Modules\FishPonds\Support\Leases::follow($old, $new); // batch 47 (M85.01)
            \App\Modules\ServiceOffices\Support\OfficeBooks::follow($old, $new); // batch 51 (M81.16): the bill of a service it is the expense of

            Audit::record('core.ledger.voucher.corrected', $new,
                summary: __('vouchers.audit.corrected', ['number' => $old->number, 'new' => $new->number], 'bn'),
                meta: ['old_id' => $old->getKey(), 'new_id' => $new->getKey(), 'reason' => $reason], business: $business);

            return $new;
        }), BooksLock::ATTEMPTS);
    }

    /** The handler of a voucher type: config('hisabdali.vouchers.types')[$key] ?? VoucherSettings::DEFAULTS['types'][$key]. */
    public static function type(string $key): VoucherType
    {
        $class = VoucherSettings::typeClass($key);

        if ($class === null || ! class_exists($class)) {
            throw new VoucherException('unknown_type', __('vouchers.errors.unknown_type', ['type' => $key]));
        }

        $handler = app($class);

        if (! $handler instanceof VoucherType) {
            throw new VoucherException('unknown_type', __('vouchers.errors.unknown_type', ['type' => $key]));
        }

        return $handler;
    }

    /** Is a type registered and its class written? */
    public static function hasType(string $key): bool
    {
        $class = VoucherSettings::typeClass($key);

        return $class !== null && class_exists($class);
    }

    /** The person's text for a refusal of the engine, the posting service or the stock service; null for other errors. */
    public static function message(\Throwable $e): ?string
    {
        return match (true) {
            $e instanceof VoucherException => $e->getMessage(),
            $e instanceof PostingException => $e->message(),
            $e instanceof StockException => $e->userMessage(),
            // Batch 48: two people at the same moment, and the other one was served.
            BooksLock::isBusy($e) => __('vouchers.errors.busy'),
            default => null,
        };
    }

    /** Label of a type in the page language. */
    public static function label(string $type): string
    {
        $key = 'vouchers.types.'.$type;
        $label = __($key);

        return $label === $key ? $type : $label;
    }

    /**
     * Money a voucher holds on one account (Σ debit − Σ credit of the posted
     * ledger up to a date), for warnings such as "below zero" (MSG-M13.12-07).
     */
    public static function balance(string $accountId, ?string $asOf = null): int
    {
        $account = Account::withoutGlobalScope('business')->find($accountId);

        return $account ? (int) $account->balance($asOf) : 0;
    }

    // ------------------------------------------------------------------ steps

    private static function reverseOne(string $voucherId, string $reason, ?string $userId, string $channel): Voucher
    {
        // Batch 48: the paper and the business at once, never one of them while waiting for the other.
        $of = Voucher::withoutGlobalScope('business')->whereKey($voucherId)->value('business_id');
        $of === null || BooksLock::papers([$voucherId], [(string) $of]);

        /** @var Voucher|null $voucher */
        $voucher = Voucher::withoutGlobalScope('business')->whereKey($voucherId)->lockForUpdate()->first();

        if (! $voucher) {
            throw new VoucherException('not_found', __('vouchers.errors.not_found'));
        }

        // Batch 47: the business before the stock, as create() has it; the other way round two people waited for each other.
        BooksLock::take((string) $voucher->business_id);

        if (! $voucher->isPosted()) {
            throw new VoucherException('already_reversed', __('vouchers.errors.already_reversed', ['number' => $voucher->number]));
        }

        $dependent = Voucher::withoutGlobalScope('business')
            ->where('business_id', $voucher->business_id)
            ->where('ref_voucher_id', $voucher->getKey())
            ->where('status', Voucher::POSTED)
            ->orderBy('number')->first();

        if ($dependent) {
            throw new VoucherException('has_dependents', __('vouchers.errors.has_dependents', ['number' => $voucher->number, 'other' => $dependent->number]), ['other_id' => $dependent->getKey()]);
        }

        $business = Business::query()->findOrFail($voucher->business_id);
        $today = Carbon::now('Asia/Dhaka')->toDateString();

        StockService::reverse($business, $voucher, $today, $reason, channel: $channel, userId: $userId);

        $reversal = null;

        if ($voucher->journal_entry_id && ($entry = JournalEntry::withoutGlobalScope('business')->find($voucher->journal_entry_id))) {
            $reversal = Posting::reverse($entry, $reason, $channel, $userId);
        }

        $voucher->forceFill([
            'status' => Voucher::REVERSED,
            'reversal_reason' => $reason,
            'reversed_at' => now(),
            'reversed_by' => $userId,
        ])->save();

        $handler = self::hasType($voucher->voucher_type) ? self::type($voucher->voucher_type) : null;

        Audit::record(($handler ? self::auditPrefix($handler) : 'core.ledger.voucher').'.reversed', $voucher,
            summary: __('vouchers.audit.reversed', ['number' => $voucher->number, 'reason' => $reason], 'bn'),
            meta: ['reason' => $reason, 'reversal_entry_id' => $reversal?->getKey(), 'reversal_date' => $reversal?->entry_date?->toDateString()],
            business: $business);

        return $voucher->setRelation('reversalEntry', $reversal);
    }

    /** @return Collection<int, VoucherLine> */
    private static function buildLines(Business $business, array $lines): Collection
    {
        if ($lines === []) {
            throw new VoucherException('lines_required', __('vouchers.errors.lines_required'));
        }

        if (count($lines) > (int) VoucherSettings::get('max_lines')) {
            throw new VoucherException('too_many_lines', __('vouchers.errors.too_many_lines', ['max' => VoucherSettings::get('max_lines')]));
        }

        $out = collect();

        foreach (array_values($lines) as $i => $raw) {
            $raw = array_intersect_key((array) $raw, array_flip(VoucherLine::INPUT));
            $kind = (string) ($raw['line_kind'] ?? '');

            if (! in_array($kind, VoucherLine::KINDS, true)) {
                throw new VoucherException('line_kind_not_allowed', __('vouchers.errors.line_kind_not_allowed'));
            }

            foreach ($raw as $k => $v) {
                if ($v === '') {
                    $raw[$k] = null;
                }
            }

            if ($kind === VoucherLine::ITEM && ! isset($raw['amount_paisa']) && isset($raw['qty'], $raw['rate_paisa'])) {
                // round₂(qty × rate): qty in thousandths × paisa ÷ 1000 (BR-NUM-01).
                $raw['amount_paisa'] = Num::mulDiv(Num::parse((string) $raw['qty'], Num::QTY), (int) $raw['rate_paisa'], 1000);
            }

            $amount = $raw['amount_paisa'] ?? null;

            if (is_string($amount) && preg_match('/^\d{1,15}$/', $amount)) {
                $amount = (int) $amount;
            }

            if (! is_int($amount) || $amount < 0) {
                throw new VoucherException('bad_amount', __('vouchers.errors.amount_required'));
            }

            if (in_array($kind, [VoucherLine::ACCOUNT, VoucherLine::PAYMENT, VoucherLine::CHARGE], true) && empty($raw['account_id'])
                && ! ($kind === VoucherLine::CHARGE && ! empty($raw['add_to_cost']))) {
                throw new VoucherException('account_required', __('vouchers.errors.account_required'));
            }

            if ($kind === VoucherLine::CHARGE && empty($raw['paid_from_account_id'])) {
                throw new VoucherException('paid_from_required', __('vouchers.errors.paid_from_required'));
            }

            if ($kind === VoucherLine::ITEM && empty($raw['item_id'])) {
                throw new VoucherException('item_required', __('vouchers.errors.item_required'));
            }

            if (isset($raw['side']) && ! in_array($raw['side'], ['debit', 'credit'], true)) {
                throw new VoucherException('bad_side', __('vouchers.errors.bad_side'));
            }

            $line = new VoucherLine;
            $line->forceFill(array_merge($raw, [
                'line_no' => $i + 1,
                'line_kind' => $kind,
                'amount_paisa' => $amount,
                'discount_paisa' => (int) ($raw['discount_paisa'] ?? 0),
                'business_id' => $business->getKey(),
                'meta' => (array) ($raw['meta'] ?? []),
                'add_to_cost' => (bool) ($raw['add_to_cost'] ?? false),
            ]));
            $out->push($line);
        }

        return $out;
    }

    /** Subtotal, discount share, total, paid (FR-M13.12-05, -07, -08). */
    private static function totals(Voucher $voucher, Collection $lines, VoucherType $handler, array $header): void
    {
        $mode = method_exists($handler, 'subtotalMode') ? $handler->subtotalMode() : 'all_lines';
        $base = $lines->filter(fn (VoucherLine $l) => in_array($l->line_kind, [VoucherLine::ITEM, VoucherLine::ACCOUNT], true));

        if ($mode === 'debit_side') {
            $base = $base->filter(fn (VoucherLine $l) => $l->line_kind === VoucherLine::ITEM || $l->side === 'debit');
        }

        // Batch 32: a voucher whose sum is what it gives back (home_saving_back: principal and profit).
        if ($mode === 'credit_side') {
            $base = $base->filter(fn (VoucherLine $l) => $l->line_kind === VoucherLine::ITEM || $l->side === 'credit');
        }

        // Batch 37: goods made out of goods (mill_run): the same worth goes in and comes out, counted once.
        if ($mode === 'in_side') {
            $base = $base->filter(fn (VoucherLine $l) => data_get($l->meta, 'side') === 'in');
        }

        $paid = (int) $lines->where('line_kind', VoucherLine::PAYMENT)->sum('amount_paisa');
        $onlyPayments = $lines->every(fn (VoucherLine $l) => in_array($l->line_kind, [VoucherLine::PAYMENT, VoucherLine::CHARGE], true));
        $subtotal = $onlyPayments ? $paid : (int) $base->sum('amount_paisa');

        // Batch 26: a type whose money lines are not payment lines says itself what is paid (bus_day).
        if (method_exists($handler, 'paidOf')) {
            $paid = $handler->paidOf($voucher, $lines);
        }

        $discount = $header['discount_paisa'] ?? null;
        $discount = $discount === null || $discount === '' ? null : (int) $discount;

        if ($discount === null) {
            $discount = (int) $base->sum('discount_paisa');
        } else {
            self::shareDiscount($base, $discount, $subtotal);
        }

        if ($discount < 0 || $discount > $subtotal) {
            throw new VoucherException('discount_above_subtotal', __('vouchers.errors.discount_above_subtotal', ['discount' => self::taka($discount), 'subtotal' => self::taka($subtotal)]), ['field' => 'discount']);
        }

        $total = $subtotal - $discount;

        if ($paid > $total) {
            throw new VoucherException('paid_above_total', __('vouchers.errors.paid_above_total', ['paid' => self::taka($paid), 'total' => self::taka($total)]), ['field' => 'paid']);
        }

        $voucher->forceFill([
            'subtotal_paisa' => $subtotal,
            'discount_paisa' => $discount,
            'total_paisa' => $total,
            'paid_paisa' => $paid,
        ]);
    }

    /** BR-M13.12-03: shares in proportion, half-up; the largest line (the later one on a tie) takes the rest. */
    private static function shareDiscount(Collection $base, int $discount, int $subtotal): void
    {
        $base->each(fn (VoucherLine $l) => $l->discount_paisa = 0);

        if ($discount <= 0 || $subtotal <= 0 || $base->isEmpty() || $discount > $subtotal) {
            return;
        }

        $largest = null;

        foreach ($base as $line) {
            if ($largest === null || $line->amount_paisa >= $largest->amount_paisa) {
                $largest = $line;
            }
        }

        $given = 0;

        foreach ($base as $line) {
            if ($line === $largest) {
                continue;
            }

            $share = Num::mulDiv($discount, (int) $line->amount_paisa, $subtotal);
            $line->discount_paisa = $share;
            $given += $share;
        }

        $largest->discount_paisa = $discount - $given;
    }

    /** Every id on the voucher belongs to the business (FR-M13.11-09). */
    private static function checkReferences(Business $business, Voucher $voucher, Collection $lines): void
    {
        $id = $business->getKey();

        $accounts = $lines->pluck('account_id')->merge($lines->pluck('paid_from_account_id'))->filter()->unique()->values();
        if ($accounts->isNotEmpty() && Account::withoutGlobalScope('business')->where('business_id', $id)->whereIn('id', $accounts)->count() !== $accounts->count()) {
            throw new VoucherException('foreign_reference', __('vouchers.errors.foreign_reference'));
        }

        $parties = $lines->pluck('party_id')->push($voucher->party_id)->filter()->unique()->values();
        if ($parties->isNotEmpty() && Party::withoutGlobalScope('business')->where('business_id', $id)->whereIn('id', $parties)->count() !== $parties->count()) {
            throw new VoucherException('foreign_reference', __('vouchers.errors.foreign_reference'));
        }

        $items = $lines->pluck('item_id')->filter()->unique()->values();
        if ($items->isNotEmpty() && Item::withoutGlobalScope('business')->where('business_id', $id)->whereIn('id', $items)->count() !== $items->count()) {
            throw new VoucherException('foreign_reference', __('vouchers.errors.foreign_reference'));
        }

        if ($voucher->ref_voucher_id !== null && ! Voucher::withoutGlobalScope('business')->where('business_id', $id)->whereKey($voucher->ref_voucher_id)->exists()) {
            throw new VoucherException('foreign_reference', __('vouchers.errors.foreign_reference'));
        }

        foreach (['operation_id' => 'operations', 'asset_id' => 'assets'] as $column => $table) {
            $ids = $lines->pluck($column)->push($voucher->{$column})->filter()->unique()->values();
            if ($ids->isNotEmpty() && DB::table($table)->where('business_id', $id)->whereIn('id', $ids)->count() !== $ids->count()) {
                throw new VoucherException('foreign_reference', __('vouchers.errors.foreign_reference'));
            }
        }
    }

    private static function number(Business $business, string $prefix, string $date, mixed $given): string
    {
        if (is_string($given) && $given !== '') {
            if (! VoucherNumbers::valid($given, $prefix, $date)) {
                throw new VoucherException('number_format', __('vouchers.errors.number_format'));
            }
            if (Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('number', $given)->exists()) {
                throw new VoucherException('number_taken', __('vouchers.errors.number_taken', ['number' => $given]));
            }

            return $given;
        }

        return VoucherNumbers::next($business->getKey(), $prefix, $date);
    }

    /** Put the voucher's party on ledger lines whose account needs a party and that name none. */
    private static function withParty(Business $business, array $ledger, ?string $partyId): array
    {
        if ($partyId === null) {
            return $ledger;
        }

        $isList = array_is_list($ledger);
        $refs = [];

        foreach ($ledger as $key => $spec) {
            $refs[] = $isList ? (string) ($spec['account'] ?? '') : (string) $key;
        }

        $needs = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('requires_party', true)
            ->where(fn ($q) => $q->whereIn('code', $refs)->orWhereIn('id', array_filter($refs, fn ($r) => Str::isUuid($r))))
            ->get(['id', 'code']);
        $need = array_flip([...$needs->pluck('id')->all(), ...$needs->pluck('code')->all()]);

        foreach ($ledger as $key => $spec) {
            $ref = $isList ? (string) ($spec['account'] ?? '') : (string) $key;

            if (isset($need[$ref])) {
                if (is_int($spec)) {
                    $spec = $spec >= 0 ? ['debit' => $spec] : ['credit' => -$spec];
                }
                if (is_array($spec) && ! array_key_exists('party_id', $spec)) {
                    $spec['party_id'] = $partyId;
                }
                $ledger[$key] = $spec;
            }
        }

        return $ledger;
    }

    private static function auditPrefix(VoucherType $handler): string
    {
        return method_exists($handler, 'auditPrefix') ? (string) $handler->auditPrefix() : 'core.ledger.'.$handler->key();
    }

    private static function date(mixed $value): string
    {
        $value = is_object($value) && method_exists($value, 'toDateString') ? $value->toDateString() : (string) $value;

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || $value < '2000-01-01') {
            throw new VoucherException('bad_date', __('vouchers.errors.bad_date'), ['field' => 'voucher_date']);
        }

        if ($value > Carbon::now('Asia/Dhaka')->toDateString()) {
            throw new VoucherException('future_date', __('vouchers.errors.future_date'), ['field' => 'voucher_date']);
        }

        return $value;
    }

    private static function blankToNull(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }

    /** ৳ text of paisa for messages, in the page's digits. */
    private static function taka(int $paisa): string
    {
        return Money::show($paisa);
    }
}
