<?php

namespace App\Modules\Repairs\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Support\Operations;
use App\Modules\Repairs\Models\RepairFault;
use App\Modules\Repairs\Models\RepairTicket as T;
use App\Modules\Serials\Support\Serials;
use App\Modules\TailorMeasures\Support\Customers;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M63.03 The only writer of repair_tickets when a thing is taken in, its
 * facts are changed and it is called off. The steps are Steps, the parts
 * Parts, the money RepairMoney.
 *
 *  - The customer is a party (TailorMeasures\Support\Customers, the common
 *    way of the counter).
 *  - No lock, pattern or password of a phone: there is no field for it.
 *  - A price told at the counter counts as agreed; without one the customer
 *    is asked before anything is repaired (Steps).
 *  - A thing that comes back within the days of the repair gets a ticket of
 *    its own tied to the first one, with nothing to pay.
 *  - Locks: the ticket before anything else of it; the running number has a
 *    lock of its own.
 *
 * Added by hand (batch 38).
 */
final class Tickets
{
    // -------------------------------------------------------------- writing

    /**
     * A thing is taken in. The same form sent twice gives the first ticket back.
     *
     * @param  array<string, mixed>  $data  form_key; party_id, or name and mobile, same_person; kind, model, colour, imei, fault_id, fault, marks (list), on, look_words, came (key => kept|given), came_words, due_on, price_paisa (null = told later), warranty_days, notes, worker, parent_id; amount and account_id (money now)
     *
     * @throws RepairException|\App\Modules\TailorMeasures\Support\TailorException|\App\Modules\Sales\Support\SalesException
     */
    public static function create(Business $business, array $data, string $userId): T
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $key = is_string($data['form_key'] ?? null) && Str::isUuid($data['form_key']) ? strtolower($data['form_key']) : throw new RepairException('form');
            // One at a time in a business: the form, the running number, the customer.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['repair.ticket:'.$business->getKey()]);

            if (($before = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $before;
            }

            $parent = filled($data['parent_id'] ?? null) ? (Str::isUuid($data['parent_id']) ? self::query($business)->where('state', T::DELIVERED)->find($data['parent_id']) : null) ?? throw new RepairException('parent') : null;
            $party = Customers::of($business, $parent === null ? $data : ['party_id' => (string) $parent->party_id]);
            $free = $parent !== null && self::covered($parent);
            $price = isset($data['price_paisa']) ? max(0, (int) $data['price_paisa']) : null;
            $facts = self::facts($business, $data, null);
            self::day($facts['due_on'], self::today());

            $row = new T;
            $row->forceFill($facts + [
                'business_id' => $business->getKey(), 'serial' => 1 + (int) T::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->max('serial'), 'state' => T::PLANNED, 'step' => T::TAKEN,
                'party_id' => $party->getKey(), 'parent_id' => $parent?->getKey(), 'free' => $free, 'taken_on' => self::today(), 'price_paisa' => $price ?? ($free ? 0 : null), 'needs_yes' => $price === null && ! $free, 'form_key' => $key, 'created_by' => $userId,
            ]);
            // No name of the thing or the person in the title: the common lists show it to everybody.
            $operation = Operations::create($business, Operation::REPAIR_TICKET, ['title' => __('repairs.papers.bill', ['n' => $row->serial], 'bn'), 'planned_start_on' => self::today(), 'planned_end_on' => $facts['due_on'] ?? self::today(), 'party_id' => $party->getKey()], $userId);
            $row->forceFill(['id' => $operation->getKey(), 'operation_id' => $operation->getKey()])->setRelation('operation', $operation)->setRelation('party', $party)->save();

            filled($data['worker'] ?? null) && Steps::worker($row, (string) $data['worker']);
            $paisa = filled($data['amount'] ?? null) ? Money::toPaisa((string) $data['amount']) : 0;
            $paisa > 0 && RepairMoney::advance($row, $paisa, $data['account_id'] ?? null, $key, $userId);
            Audit::record('commerce.phone_shop.repair.created', $operation, summary: __('repairs.audit.created', ['code' => $operation->code], 'bn'), business: $business);

            return $row;
        });
    }

    /** The facts of the thing, the day, and the customer's words; the price is told on its own (Steps::tell). @param array<string, mixed> $data as create() @throws RepairException */
    public static function change(T $ticket, array $data): T
    {
        return DB::transaction(function () use ($ticket, $data) {
            $row = self::lock($ticket);
            self::open($row);
            $business = Business::query()->findOrFail($row->business_id);
            // What a person wrote about the thing is not in the change log, only that it was changed.
            $quiet = fn () => ['due_on' => $row->due_on?->toDateString(), 'kind' => $row->kind, 'warranty_days' => $row->warranty_days];
            $before = $quiet();
            $facts = self::facts($business, $data, $row);
            $facts['due_on'] === $row->due_on?->toDateString() || self::day($facts['due_on'], $row->taken_on->toDateString());
            $row->forceFill($facts);

            if ($row->isDirty()) {
                $row->save();
                $row->operation->forceFill(['planned_end_on' => $facts['due_on'] ?? $row->taken_on->toDateString()])->save();
                Audit::record('commerce.phone_shop.repair.updated', $row->operation, summary: __('repairs.audit.changed', ['code' => $row->code()], 'bn'), changes: Audit::compare($before, $quiet()), business: $business);
            }

            return $ticket->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** Written by mistake: the ticket is called off, its money goes back or stays for the customer. A thing that goes back without repair is handed back instead. @param array<string, mixed> $data reason, rest (back|later|keep), account_id @throws RepairException reason, state */
    public static function cancel(T $ticket, array $data, string $userId): T
    {
        return DB::transaction(function () use ($ticket, $data, $userId) {
            $row = self::lock($ticket);

            if ($row->state === T::CANCELLED) {
                return $ticket->setRawAttributes($row->getAttributes(), true);
            }

            self::open($row);
            $reason = self::text($data['reason'] ?? null, 200);

            if ($reason === null || mb_strlen($reason) < 3) {
                throw new RepairException('reason', [], 'reason');
            }

            Operations::transition($row->operation, T::CANCELLED, null, $reason, true);
            $row->forceFill(['state' => T::CANCELLED, 'cancel_reason' => $reason, 'cancelled_at' => now()])->save();
            Audit::record('commerce.phone_shop.repair.cancelled', $row->operation, summary: __('repairs.audit.cancelled', ['code' => $row->code()], 'bn'), meta: ['reason' => $reason], business: $row->business_id);
            RepairMoney::rest($row, (string) ($data['rest'] ?? 'later'), $data['account_id'] ?? null, $userId);

            return $ticket->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** He was told again that his thing is ready. */
    public static function told(T $ticket): void
    {
        self::query(Business::query()->findOrFail($ticket->business_id))->whereKey($ticket->getKey())->where('state', T::READY)->update(['told_on' => self::today()]) === 1 || throw new RepairException('moved');
    }

    /** The ticket as it is now, for nobody else until the transaction ends. */
    public static function lock(T $ticket): T
    {
        return T::query()->withoutGlobalScope('business')->whereKey($ticket->getKey())->lockForUpdate()->firstOrFail()->load('operation');
    }

    /** @throws RepairException state */
    public static function open(T $row): void
    {
        $row->isOpen() || throw new RepairException('state', ['state' => __('repairs.states.'.$row->state)]);
    }

    /** Every night: of a ticket that was closed so many months ago only the last four of the IMEI or serial stay. @return int tickets */
    public static function trim(): int
    {
        $before = CarbonImmutable::now('Asia/Dhaka')->subMonthsNoOverflow((int) RepairSettings::get('imei_months'))->startOfDay()->utc();

        return \App\Support\Privacy\Retention::free(DB::table('repair_tickets'), 'mobile_numbers', 'business_id')->whereNotNull('imei')->whereRaw('length(imei) > 4')->where(fn ($q) => $q->where(fn ($d) => $d->where('state', T::DELIVERED)->where('delivered_at', '<', $before))->orWhere(fn ($c) => $c->where('state', T::CANCELLED)->where('cancelled_at', '<', $before)))->update(['imei' => DB::raw('right(imei, 4)')]);
    }

    /** The owner deletes the account: words about things and people in the closed shops go; sums and days stay with the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('repair_tickets')->whereIn('business_id', $closed)->update(['imei' => null, 'model' => '', 'colour' => null, 'fault' => null, 'look' => '{}', 'look_words' => null, 'came' => '{}', 'came_words' => null, 'found' => null, 'fail_reason' => null, 'notes' => null, 'cancel_reason' => null, 'worker_name' => null, 'worker_party_id' => null]);
    }

    // -------------------------------------------------------------- reading

    /** @return Builder<T> */
    public static function query(Business $business): Builder
    {
        return T::query()->withoutGlobalScope('business')->where('repair_tickets.business_id', $business->getKey());
    }

    /** By the running number, the number of the operation, the IMEI or serial (whole or its end), a mobile or a name of the customer. @return Builder<T> */
    public static function search(Business $business, string $words): Builder
    {
        $words = trim((string) BanglaInput::digits($words));

        if (preg_match('/^#?0*(\d{1,6})$/u', $words, $m) === 1) {
            return self::query($business)->where(fn ($q) => $q->where('serial', (int) $m[1])->when(strlen($words) === 4, fn ($w) => $w->orWhere('imei', 'like', '%'.$words)));
        }

        $digits = ltrim((string) preg_replace('/\D/', '', $words), '0');
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';
        $number = self::imei($words);

        return self::query($business)->where(fn ($q) => $q->whereHas('operation', fn ($o) => $o->whereRaw('lower(code) like ?', [$like]))
            ->when($number !== null && strlen($number) >= 4, fn ($w) => $w->orWhere('imei', 'like', '%'.addcslashes($number, '\\%_').'%'))
            ->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like])->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('mobile', 'like', '%'.$digits.'%'))));
    }

    /** Ready for more than so many days and not collected, the longest first. @return Builder<T> */
    public static function waiting(Business $business): Builder
    {
        return self::query($business)->where('state', T::READY)->where('ready_at', '<', CarbonImmutable::now('Asia/Dhaka')->startOfDay()->subDays((int) RepairSettings::get('waits_days') - 1)->utc())->orderBy('ready_at')->orderBy('serial');
    }

    /** The warranty of the repair still runs. */
    public static function covered(T $ticket): bool
    {
        return $ticket->state === T::DELIVERED && $ticket->warranty_until !== null && $ticket->warranty_until->toDateString() >= self::today();
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** IMEI or serial as it is kept: digits in English, no spaces, capital letters. */
    public static function imei(?string $typed): ?string
    {
        if (class_exists(Serials::class)) {
            return Serials::clean($typed);
        }

        $clean = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) BanglaInput::digits((string) $typed)));

        return $clean === '' ? null : $clean;
    }

    public static function text(mixed $value, int $max): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    // --------------------------------------------------------------- inside

    /** @return array<string, mixed> columns @throws RepairException kind, model, fault, imei, warranty_days */
    private static function facts(Business $business, array $data, ?T $now): array
    {
        $kind = in_array($data['kind'] ?? null, T::KINDS, true) ? (string) $data['kind'] : throw new RepairException('kind', [], 'kind');
        $model = self::text($data['model'] ?? null, 80) ?? throw new RepairException('model', [], 'model');
        $fault = Str::isUuid($data['fault_id'] ?? null) ? RepairFault::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['fault_id']) : null;
        $words = self::text($data['fault'] ?? null, 300);

        if ($fault === null && $words === null) {
            throw new RepairException('fault', [], 'fault');
        }

        $imei = self::imei($data['imei'] ?? null);

        if ($imei !== null && $imei !== $now?->imei && (strlen($imei) < 4 || strlen($imei) > 40 || preg_match('/^[0-9A-Z]+$/', $imei) !== 1)) {
            throw new RepairException('imei', [], 'imei');
        }

        $days = filled($data['warranty_days'] ?? null) ? (int) $data['warranty_days'] : null;
        $most = (int) RepairSettings::get('warranty_days_max');

        if ($days !== null && ($days < 0 || $days > $most)) {
            throw new RepairException('warranty_days', ['n' => Display::number($most)], 'warranty_days');
        }

        $came = array_filter(array_intersect_key((array) ($data['came'] ?? []), array_flip(T::CAME)), fn ($v) => in_array($v, ['kept', 'given'], true));
        $on = in_array($data['on'] ?? null, ['yes', 'no'], true) ? $data['on'] : null;

        return [
            'kind' => $kind, 'model' => $model, 'colour' => self::text($data['colour'] ?? null, 30), 'imei' => $imei, 'fault_id' => $fault?->getKey(), 'fault' => $words,
            'look' => ['marks' => array_values(array_intersect(T::MARKS, (array) ($data['marks'] ?? []))), 'on' => $on], 'look_words' => self::text($data['look_words'] ?? null, 200),
            'came' => (object) $came, 'came_words' => self::text($data['came_words'] ?? null, 120), 'due_on' => filled($data['due_on'] ?? null) ? (string) $data['due_on'] : null, 'warranty_days' => $days, 'notes' => self::text($data['notes'] ?? null, 500),
        ];
    }

    /** @throws RepairException due_past, due_far */
    private static function day(?string $due, string $from): void
    {
        $most = (int) RepairSettings::get('due_days_max');

        if ($due !== null && $due < $from) {
            throw new RepairException('due_past', [], 'due_on');
        }
        if ($due !== null && $due > CarbonImmutable::parse($from)->addDays($most)->toDateString()) {
            throw new RepairException('due_far', ['n' => Display::number($most)], 'due_on');
        }
    }
}
