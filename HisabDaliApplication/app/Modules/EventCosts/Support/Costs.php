<?php

namespace App\Modules\EventCosts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BakerWages\Support\Makers;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventCosts\Models\EventHire;
use App\Modules\EventTeams\Models\EventTeamJob;
use App\Modules\HomeMoney\Support\HomeMoneyException;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M68.04 The writer of an event's costs. A cost is an ordinary expense
 * voucher (EX) with the operation of the booking, paid at once or owed to a
 * supplier (2010), so it stands on the pages of expenses too. What a voucher
 * cannot hold about hired things is an event_hires row, of which this class
 * is the only writer. Whether a cost stands is always read from its voucher.
 *
 * A cook with his team who gives a bill is a supplier, a business of his own.
 * Own people are only paid at once here: with HR (M79) on a name may be
 * chosen from the staff, without it the sum stands without a name. What
 * workers are owed belongs to HR, and nobody becomes a worker here (the
 * owner's rule of 29 Dec 2026). Added by hand (batch 40).
 */
final class Costs
{
    public const PEOPLE = 'people';

    public const HIRE = 'hire';

    public const BAZAR = 'bazar';

    /** Kind => the heading it is written on; made the first time. */
    public const KINDS = [self::BAZAR => '5957', 'cook' => '5953', self::PEOPLE => '5140', self::HIRE => '5958', 'van' => '5120', 'other' => '5959'];

    /**
     * One cost of an event.
     *
     * @param  array<string, mixed>  $data  kind, day, form_key, rows (bazar: list of [words, qty, paisa]) or words and paisa; paid_paisa (null = all of it) and account_id; party_id or who (a supplier; needed when something is owed);
     *                                      person_id (own people, from HR); note, receipt_no; hire: qty, days, back_on
     *
     * @throws EventCostException amount, words, paid_more, paid_from, people_owed, person, owed_whom, supplier, photo|\App\Modules\Vouchers\Support\VoucherException
     */
    public static function write(Business $business, EventBooking $booking, array $data, string $userId, ?UploadedFile $photo = null): Voucher
    {
        try {
            $path = Receipts::keep($photo, (string) $business->getKey());
        } catch (HomeMoneyException) {
            throw new EventCostException('photo', [], 'photo');
        }

        try {
            return DB::transaction(function () use ($business, $booking, $data, $userId, $path) {
                self::lock($business);
                $sent = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower((string) $data['form_key']))->first();

                if ($sent !== null) {
                    Receipts::drop($path);

                    return $sent;
                }

                $kind = isset(self::KINDS[$data['kind'] ?? '']) ? (string) $data['kind'] : 'other';
                $account = (string) SystemAccounts::ensure($business, self::KINDS[$kind])->getKey();
                $lines = self::lines($data);
                $amount = (int) array_sum(array_column($lines, 'paisa'));
                $amount > 0 || throw new EventCostException('amount', [], 'amount');
                $paid = ($data['paid_paisa'] ?? null) === null ? $amount : (int) $data['paid_paisa'];
                $paid <= $amount || throw new EventCostException('paid_more', [], 'paid_now');
                $paid === 0 || array_key_exists((string) ($data['account_id'] ?? ''), MoneyAccounts::options()) || throw new EventCostException('paid_from', [], 'account_id');
                $party = $kind === self::PEOPLE ? self::person($business, $data, $paid < $amount) : self::supplier($business, $data);
                $paid === $amount || $party !== null || throw new EventCostException('owed_whom', [], 'who');

                $voucher = CategoryVouchers::record($business, 'expense', [
                    'voucher_date' => (string) $data['day'], 'party_id' => $party?->getKey(), 'operation_id' => (string) $booking->operation_id, 'receipt_no' => $data['receipt_no'] ?? null, 'notes' => $data['note'] ?? null, 'client_uuid' => strtolower((string) $data['form_key']),
                    'lines' => array_map(fn (array $l) => ['account_id' => $account, 'amount_paisa' => $l['paisa'], 'description' => $l['words']], $lines),
                    'payments' => $paid > 0 ? [['account_id' => (string) $data['account_id'], 'amount_paisa' => $paid]] : [],
                ], $userId);
                Receipts::attach($voucher, $path, $userId);

                if ($kind === self::HIRE) {
                    (new EventHire)->forceFill(['business_id' => $business->getKey(), 'operation_id' => $booking->operation_id, 'voucher_id' => $voucher->getKey(), 'what' => mb_substr($lines[0]['words'], 0, 120), 'qty' => $data['qty'] ?? null, 'days' => $data['days'] ?? null, 'back_on' => $data['back_on'] ?? null])->save();
                }

                return $voucher;
            });
        } catch (Throwable $e) {
            Receipts::drop($path);

            throw $e;
        }
    }

    /** Taken back on the page of the event: a cost written for this event alone, or own goods used. @throws EventCostException gone, not_yours|\App\Modules\Vouchers\Support\VoucherException */
    public static function undo(Voucher $voucher, string $reason, string $userId): void
    {
        DB::transaction(function () use ($voucher, $reason, $userId) {
            self::lock((string) $voucher->business_id);
            $row = Voucher::query()->withoutGlobalScope('business')->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();
            $row->isPosted() || throw new EventCostException('gone', [], 'reason');
            self::mayUndo($row, $userId) || throw new EventCostException('not_yours', [], 'reason');
            Vouchers::reverse($row, $reason, $userId);
        });
    }

    /** Who records costs may take his own back, who sees all of them also those of others; where the owner keeps that for himself, only he. */
    public static function mayUndo(Voucher $voucher, ?string $userId): bool
    {
        return $voucher->isPosted() && self::isOurs($voucher) && Access::allows('service.events.cost.record') && (! VoucherAccess::ownerOnlyReverse() || VoucherAccess::isOwner())
            && (Access::allows('service.events.cost.view') || (string) $voucher->created_by === $userId);
    }

    /** An expense or own goods with one operation on it and nothing of another. */
    public static function isOurs(Voucher $voucher): bool
    {
        return in_array($voucher->voucher_type, ['expense', 'event_use'], true) && $voucher->operation_id !== null
            && ! VoucherLine::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->whereNotNull('operation_id')->where('operation_id', '!=', $voucher->operation_id)->exists();
    }

    /** Hired things went back, or that was ticked by mistake. */
    public static function returned(EventHire $hire, bool $back, string $userId): void
    {
        DB::transaction(function () use ($hire, $back, $userId) {
            $row = EventHire::query()->withoutGlobalScope('business')->whereKey($hire->getKey())->lockForUpdate()->firstOrFail();

            if (($row->returned_at !== null) !== $back) {
                $row->forceFill(['returned_at' => $back ? now() : null, 'returned_by' => $back ? $userId : null])->save();
                Audit::record('service.events.cost.'.($back ? 'hire_back' : 'hire_out'), $row, summary: __('event_costs.audit.'.($back ? 'hire_back' : 'hire_out'), ['what' => $row->what], 'bn'), business: (string) $row->business_id);
            }
        });
    }

    /** A cost was put right on the page of vouchers: the hired things and the bill of a team go with the new one. Called by Vouchers::correct(). */
    public static function follow(Voucher $old, Voucher $new): void
    {
        if ($old->voucher_type !== 'expense' || $old->operation_id === null) {
            return;
        }

        $same = (string) $old->operation_id === (string) $new->operation_id;

        // Written for the wrong event: the hired things go to the right one; a team's work there was never billed, so its job is open again.
        if ($same || EventBooking::query()->withoutGlobalScope('business')->where('business_id', $new->business_id)->where('operation_id', $new->operation_id)->exists()) {
            EventHire::query()->withoutGlobalScope('business')->where('voucher_id', $old->getKey())->update(['voucher_id' => $new->getKey(), 'operation_id' => $new->operation_id, 'updated_at' => now()]);
        }

        EventTeamJob::query()->withoutGlobalScope('business')->where('voucher_id', $old->getKey())->update(['voucher_id' => $same ? $new->getKey() : null, 'updated_at' => now()]);
    }

    /** Suppliers to choose from: shops, cooks and teams, never the staff. @return array<string, string> */
    public static function suppliers(Business $business): array
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereHas('roles', fn ($q) => $q->where('role_key', Suppliers::ROLE))->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all();
    }

    /** One picked, or a name; somebody of exactly this name is not made twice. @param array<string, mixed> $data @throws EventCostException supplier */
    public static function supplier(Business $business, array $data): ?Party
    {
        if (filled($data['party_id'] ?? null)) {
            return isset(self::suppliers($business)[strtolower((string) $data['party_id'])]) ? Party::query()->withoutGlobalScope('business')->findOrFail($data['party_id']) : throw new EventCostException('supplier', [], 'party_id');
        }

        $name = Str::squish((string) ($data['who'] ?? ''));

        if ($name === '') {
            return null;
        }

        $same = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->whereHas('roles', fn ($q) => $q->where('role_key', Suppliers::ROLE))->orderBy('created_at')->first();

        return $same ?? Suppliers::quickAdd($business, mb_substr($name, 0, 100));
    }

    /** One at a time for what is written about the events of a business. */
    public static function lock(Business|string $business): void
    {
        $id = $business instanceof Business ? $business->getKey() : $business;
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['event.costs:'.$id]);
        // The business before the stock and before a new supplier, as every voucher does.
        Business::query()->whereKey($id)->lockForUpdate()->first();
    }

    /** @param array<string, mixed> $data @throws EventCostException */
    private static function person(Business $business, array $data, bool $owed): ?Party
    {
        $owed && throw new EventCostException('people_owed', [], 'paid');

        if (blank($data['person_id'] ?? null)) {
            return null;
        }

        return isset(Makers::options($business)[strtolower((string) $data['person_id'])]) ? Makers::find($business, (string) $data['person_id']) : throw new EventCostException('person', [], 'person_id');
    }

    /** @param array<string, mixed> $data @return list<array{words: string, paisa: int}> */
    private static function lines(array $data): array
    {
        $rows = Collection::make(($data['kind'] ?? null) === self::BAZAR ? ($data['rows'] ?? []) : [])->filter(fn (array $r) => filled($r['words'] ?? null) || (int) ($r['paisa'] ?? 0) > 0);

        foreach ($rows as $i => $r) {
            filled($r['words'] ?? null) || throw new EventCostException('words', [], "rows.$i.words");
            (int) ($r['paisa'] ?? 0) > 0 || throw new EventCostException('row_sum', ['what' => $r['words']], "rows.$i.sum");
        }

        if ($rows->isNotEmpty()) {
            return $rows->map(fn (array $r) => ['words' => mb_substr(trim($r['words'].' '.($r['qty'] ?? '')), 0, 200), 'paisa' => (int) $r['paisa']])->values()->all();
        }

        $words = Str::squish((string) ($data['words'] ?? ''));

        return [['words' => $words !== '' ? mb_substr($words, 0, 200) : (string) __('event_costs.kinds.'.($data['kind'] ?? 'other'), [], 'bn'), 'paisa' => (int) ($data['paisa'] ?? 0)]];
    }
}
