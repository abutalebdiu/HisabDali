<?php

namespace App\Modules\GearHires\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\EventBookings\Support\EventException;
use App\Modules\EventGears\Models\EventGear;
use App\Modules\EventGears\Support\Gears;
use App\Modules\EventGears\Support\GearSettings;
use App\Modules\EventGears\Support\GearUses;
use App\Modules\GearHires\Models\GearHire;
use App\Modules\GearHires\Models\GearHireBack;
use App\Modules\GearHires\Models\GearHireLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Support\Operations;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesException;
use App\Modules\TailorMeasures\Support\Customers;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M68.05 The only writer of gear_hires, their lines and what came back. The
 * bill and the money are HireMoney.
 *
 *  - Prices are copied: a later one changes nothing. Another price than that of
 *    the list, and a discount within the person's limit, only for who may.
 *  - More than is free is promised only on his yes with a word.
 *  - What does not come back whole goes off the number of the thing through the
 *    log of Gears, and on it again when that is undone.
 *  - Locks: the hire, then the things in the order of their id, then the
 *    business, then vouchers.
 *
 * Added by hand (batch 41).
 */
final class Hires
{
    // -------------------------------------------------------------- writing

    /**
     * Things are promised. The same form sent twice gives the first one back.
     *
     * @param  array<string, mixed>  $data  form_key; party_id, or name and mobile, same_person; out_on, back_on, days (null = nights between, at least one), place, carry_words, carry_paisa, note, deposit_asked_paisa; lines by the id of the thing: [qty, rent_by, rate_paisa];
     *                                      discount_type, discount_value, own_price (bool: may write another price and a discount); short (yes to more than is free), short_words; amount, deposit (taka) and account_id: money now
     *
     * @throws EventException|SalesException
     */
    public static function create(Business $business, array $data, string $userId): GearHire
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $key = is_string($data['form_key'] ?? null) && Str::isUuid($data['form_key']) ? strtolower($data['form_key']) : throw new EventException('event_bookings.form');
            $wanted = self::wanted($data);
            $gears = Gears::lock($business, array_keys($wanted));
            // As every voucher does, before anything is written: there may be money with it.
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

            if (($before = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $before;
            }

            $facts = self::facts($data);
            $lines = self::newLines($business, $gears->all(), $wanted, $facts, $data);
            $party = self::customer($business, $data);
            $row = new GearHire;
            $row->forceFill($facts + ['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'state' => GearHire::PROMISED, 'form_key' => $key, 'created_by' => $userId, 'short_words' => self::text($data['short_words'] ?? null, 200)] + self::sum($business, $lines, $facts['carry_paisa'], $data, $userId));
            $operation = Operations::create($business, Operation::GEAR_HIRE, ['title' => self::title($lines), 'planned_start_on' => $facts['out_on'], 'planned_end_on' => $facts['back_on'], 'party_id' => $party->getKey()], $userId);
            $row->forceFill(['id' => $operation->getKey(), 'operation_id' => $operation->getKey()])->setRelation('operation', $operation)->setRelation('party', $party)->save();
            self::addLines($row, $lines);
            Audit::record('service.events.hire.created', $operation, summary: (string) __('gear_hires.audit.created', ['code' => $operation->code], 'bn'), business: $business);
            (float) ($data['amount'] ?? 0) > 0 && HireMoney::take($row, ['form_key' => $key, 'amount' => $data['amount'], 'account_id' => $data['account_id'] ?? null], $userId);
            (float) ($data['deposit'] ?? 0) > 0 && HireMoney::takeDeposit($row, ['form_key' => $key, 'amount' => $data['deposit'], 'account_id' => $data['account_id'] ?? null], $userId);

            return $row->refresh()->load(['lines', 'operation', 'party']);
        });
    }

    /**
     * Before it goes out anything may change; once it is out only the day it comes back, the days that are charged and the note.
     *
     * @param  array<string, mixed>  $data  as create(); a price that was agreed stays when none is typed
     *
     * @throws EventException|SalesException
     */
    public static function change(GearHire $hire, array $data, string $userId): GearHire
    {
        return DB::transaction(function () use ($hire, $data, $userId) {
            $row = self::lock($hire);
            $row->isOpen() || throw self::state($row);
            $business = Business::query()->findOrFail($row->business_id);
            $out = $row->state === GearHire::OUT;
            $before = $row->lines->mapWithKeys(fn (GearHireLine $l) => [(string) $l->gear_id => $l]);
            $was = self::snapshot($row);

            if ($out) {
                $facts = self::facts(['out_on' => $row->out_on->toDateString()] + array_intersect_key($data, array_flip(['back_on', 'days', 'note'])) + ['place' => $row->place, 'carry_words' => $row->carry_words, 'carry_paisa' => $row->carry_paisa, 'deposit_asked_paisa' => $row->deposit_asked_paisa, 'own_price' => $data['own_price'] ?? false], $row);
                $later = $facts['back_on'] > $row->back_on->toDateString();
                $gears = Gears::lock($business, $before->keys()->all());
                $later && self::fits($business, $gears->all(), $row->lines->mapWithKeys(fn (GearHireLine $l) => [(string) $l->gear_id => $l->still()])->all(), max($row->back_on->toDateString(), GearSettings::today()), $facts['back_on'], $data, (string) $row->getKey());
                $lines = $row->lines->map(fn (GearHireLine $l) => ['paisa' => self::rent($l->rent_by, $l->rate_paisa, $facts['days'], $l->count())])->all();
                $row->lines->each(fn (GearHireLine $l, int $i) => $l->forceFill($lines[$i])->save());
                $data = ['discount_type' => $row->discount_type, 'discount_value' => $row->discount_value];
            } else {
                $facts = self::facts($data, $row);
                $wanted = self::wanted($data);
                $gears = Gears::lock($business, [...array_keys($wanted), ...$before->keys()->all()]);
                $lines = self::newLines($business, $gears->all(), $wanted, $facts, $data, $row, $before->all());
                // Who may give none does not take away one that stands.
                empty($data['own_price']) && $data = ['discount_type' => $row->discount_type, 'discount_value' => $row->discount_value] + $data;
                $row->lines()->delete();
                self::addLines($row, $lines);
                $row->forceFill(['short_words' => self::text($data['short_words'] ?? null, 200) ?? $row->short_words]);
            }

            $row->forceFill($facts + self::sum($business, $lines, $facts['carry_paisa'], $data, $userId, $row))->save();
            $row->load('lines');
            $row->operation->forceFill(['planned_start_on' => $facts['out_on'], 'planned_end_on' => $facts['back_on']] + ($out ? [] : ['title' => self::title($lines)]))->save();
            $is = self::snapshot($row);
            // What was agreed changed; the sum itself is on the page, not here.
            $was === $is || Audit::record('service.events.hire.updated', $row->operation, summary: (string) __('gear_hires.audit.changed', ['code' => $row->code()], 'bn'), changes: Audit::compare(array_diff_key($was, ['total' => 1]), array_diff_key($is, ['total' => 1])), meta: array_filter(['sum_changed' => $was['total'] !== $is['total']]), business: $business);
            HireMoney::settle($row);

            return self::handed($hire, $row);
        });
    }

    /**
     * It goes out: what really goes, which may be less than was promised.
     *
     * @param  array<string, ?int>  $counts  by line id; one that is not there goes as promised
     *
     * @throws EventException state, day, more_than_promised, nothing_goes
     */
    public static function giveOut(GearHire $hire, array $counts, string $day, string $userId): GearHire
    {
        return DB::transaction(function () use ($hire, $counts, $day, $userId) {
            $row = self::lock($hire);

            if ($row->state === GearHire::OUT) {
                return self::handed($hire, $row);
            }

            $row->state === GearHire::PROMISED || throw self::state($row);
            $day <= GearSettings::today() && $day >= CarbonImmutable::parse($row->out_on)->subDays((int) GearSettings::get('back_days'))->toDateString() && $day <= $row->back_on->toDateString() || throw new EventException('gear_hires.day', [], 'gone_on');
            $business = Business::query()->findOrFail($row->business_id);
            Gears::lock($business, $row->lines->pluck('gear_id')->map(strval(...))->all());

            foreach ($row->lines as $line) {
                $id = (string) $line->getKey();
                $n = max(0, (int) ($counts[$id] ?? $line->qty));
                $n > $line->qty && throw new EventException('gear_hires.more_than_promised', ['name' => $line->name, 'n' => Display::number($line->qty)], "counts.$id");
                $line->forceFill(['out_qty' => $n, 'paisa' => self::rent($line->rent_by, $line->rate_paisa, $row->days, $n)])->save();
            }

            (int) $row->lines->sum('out_qty') > 0 || throw new EventException('gear_hires.nothing_goes', [], 'counts');
            self::resum($business, $row, $userId);
            self::move($row, GearHire::OUT, null, ['gone_on' => $day], $day);
            Audit::record('service.events.hire.given', $row->operation, summary: (string) __('gear_hires.audit.given', ['code' => $row->code()], 'bn'), business: $business);
            HireMoney::settle($row);

            return self::handed($hire, $row);
        });
    }

    /** It did not go out after all: promised again, as long as nothing is written back. @throws EventException state, came_already */
    public static function undoOut(GearHire $hire, string $userId): GearHire
    {
        return DB::transaction(function () use ($hire, $userId) {
            $row = self::lock($hire);
            $row->state === GearHire::OUT || throw self::state($row);
            $row->lines->every(fn (GearHireLine $l) => $l->whole + $l->broken + $l->missing === 0) || throw new EventException('gear_hires.came_already');
            $row->lines->each(fn (GearHireLine $l) => $l->forceFill(['out_qty' => null, 'paisa' => self::rent($l->rent_by, $l->rate_paisa, $row->days, $l->qty)])->save());
            self::resum(Business::query()->findOrFail($row->business_id), $row, $userId);
            self::move($row, GearHire::PROMISED, (string) __('gear_hires.papers.undone', [], 'bn'), ['gone_on' => null]);
            Audit::record('service.events.hire.not_given', $row->operation, summary: (string) __('gear_hires.audit.not_given', ['code' => $row->code()], 'bn'), business: $row->business_id);
            HireMoney::settle($row);

            return self::handed($hire, $row);
        });
    }

    /**
     * Some of it, or all, came back. The same form sent twice counts once.
     *
     * @param  array<string, array{whole?: ?int, broken?: ?int, missing?: ?int}>  $counts  by line id
     * @param  bool  $rest  everything that is still out came back whole
     *
     * @throws EventException state, day, more_than_out, nothing_came
     */
    public static function comeBack(GearHire $hire, array $counts, bool $rest, string $day, ?string $words, string $formKey, string $userId): GearHire
    {
        return DB::transaction(function () use ($hire, $counts, $rest, $day, $words, $formKey, $userId) {
            $row = self::lock($hire);
            Str::isUuid($formKey) || throw new EventException('event_bookings.form');

            if ($row->backs()->where('form_key', strtolower($formKey))->exists()) {
                return self::handed($hire, $row);
            }

            $row->state === GearHire::OUT || throw self::state($row);
            $last = (string) $row->backs()->whereNull('undone_at')->max('day');
            $day <= GearSettings::today() && $day >= max($row->gone_on->toDateString(), $last) || throw new EventException('gear_hires.day', [], 'day');
            $gears = Gears::lock(Business::query()->findOrFail($row->business_id), $row->lines->pluck('gear_id')->map(strval(...))->all());
            $came = [];

            foreach ($row->lines as $line) {
                $id = (string) $line->getKey();
                $one = array_map(fn (string $k) => max(0, (int) ($counts[$id][$k] ?? 0)), ['whole' => 'whole', 'broken' => 'broken', 'missing' => 'missing']);
                $rest && $one = ['whole' => $line->still(), 'broken' => 0, 'missing' => 0];
                array_sum($one) > $line->still() && throw new EventException('gear_hires.more_than_out', ['name' => $line->name, 'n' => Display::number($line->still())], "counts.$id.whole");

                if (array_sum($one) > 0) {
                    $came[$id] = array_values($one);
                    self::write($row, $line, $gears[(string) $line->gear_id], $one, 1, $userId, $day);
                }
            }

            $came === [] && throw new EventException('gear_hires.nothing_came', [], 'counts');
            (new GearHireBack)->forceFill(['hire_id' => $row->getKey(), 'business_id' => $row->business_id, 'day' => $day, 'counts' => $came, 'words' => self::text($words, 200), 'form_key' => strtolower($formKey), 'created_by' => $userId])->save();
            self::resum(Business::query()->findOrFail($row->business_id), $row, $userId);
            Audit::record('service.events.hire.returned', $row->operation, summary: (string) __('gear_hires.audit.returned', ['code' => $row->code()], 'bn'), business: $row->business_id);

            return self::handed($hire, $row);
        });
    }

    /** The last time things came back was written wrong: they are out again, and what was broken or missing is on the number again. @throws EventException state, nothing_came */
    public static function undoBack(GearHire $hire, string $userId): GearHire
    {
        return DB::transaction(function () use ($hire, $userId) {
            $row = self::lock($hire);
            $row->state === GearHire::OUT || throw self::state($row);
            /** @var GearHireBack $back */
            $back = $row->backs()->whereNull('undone_at')->reorder()->orderByDesc('created_at')->orderByDesc('id')->first() ?? throw new EventException('gear_hires.nothing_came');
            $gears = Gears::lock(Business::query()->findOrFail($row->business_id), $row->lines->pluck('gear_id')->map(strval(...))->all());

            foreach ($row->lines as $line) {
                $one = $back->counts[(string) $line->getKey()] ?? null;
                $one === null || self::write($row, $line, $gears[(string) $line->gear_id], array_combine(['whole', 'broken', 'missing'], $one), -1, $userId, GearSettings::today());
            }

            $back->forceFill(['undone_at' => now()])->save();
            $row->forceFill(['late_paisa' => 0]);
            self::resum(Business::query()->findOrFail($row->business_id), $row, $userId);
            Audit::record('service.events.hire.not_returned', $row->operation, summary: (string) __('gear_hires.audit.not_returned', ['code' => $row->code()], 'bn'), business: $row->business_id);
            HireMoney::settle($row);

            return self::handed($hire, $row);
        });
    }

    /**
     * What days late and broken or missing things cost: only what is typed. Everything must be back.
     *
     * @param  array<string, ?int>  $damages  paisa by line id, for each line with broken or missing ones
     *
     * @throws EventException state, still_out, damage_waits
     */
    public static function charge(GearHire $hire, int $late, array $damages, string $userId): GearHire
    {
        return DB::transaction(function () use ($hire, $late, $damages, $userId) {
            $row = self::lock($hire);
            $row->state === GearHire::OUT || throw self::state($row);
            $row->isSettled() || throw new EventException('gear_hires.still_out');
            $most = (int) GearSettings::get('rate_max') * 100;
            $late >= 0 && $late <= $most || throw new EventException('gear_hires.rate', ['name' => __('gear_hires.fields.late')], 'late');

            foreach ($row->lines as $line) {
                $id = (string) $line->getKey();
                $paisa = $line->gone() === 0 ? null : ($damages[$id] ?? throw new EventException('gear_hires.damage_waits', ['name' => $line->name], "damages.$id"));
                $paisa === null || ($paisa >= 0 && $paisa <= $most) || throw new EventException('gear_hires.rate', ['name' => $line->name], "damages.$id");
                $line->forceFill(['damage_paisa' => $paisa])->save();
            }

            $row->forceFill(['late_paisa' => $late]);
            self::resum(Business::query()->findOrFail($row->business_id), $row, $userId);
            Audit::record('service.events.hire.charged', $row->operation, summary: (string) __('gear_hires.audit.charged', ['code' => $row->code()], 'bn'), business: $row->business_id);
            HireMoney::settle($row);

            return self::handed($hire, $row);
        });
    }

    /** The operation and the row go to another state together. Inside a transaction that has the lock; called by HireMoney too. */
    public static function move(GearHire $row, string $state, ?string $reason = null, array $more = [], ?string $day = null): void
    {
        Operations::transition($row->operation, GearHire::OPERATION[$state], $day, $reason, true);
        $row->forceFill(['state' => $state] + $more)->save();
    }

    /** The hire as it is now, for nobody else until the transaction ends. */
    public static function lock(GearHire $hire): GearHire
    {
        return GearHire::query()->withoutGlobalScope('business')->whereKey($hire->getKey())->lockForUpdate()->firstOrFail()->load(['operation', 'lines']);
    }

    /** The owner deletes the account: words about customers in the closed shops go; days, numbers and sums stay with the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('gear_hires')->whereIn('business_id', clone $closed)->update(['place' => null, 'note' => null, 'carry_words' => null, 'short_words' => null, 'cancel_reason' => null]);
        DB::table('gear_hire_backs')->whereIn('business_id', clone $closed)->update(['words' => null]);
    }

    // -------------------------------------------------------------- reading

    /** @return Builder<GearHire> */
    public static function query(Business $business): Builder
    {
        return GearHire::query()->withoutGlobalScope('business')->where('gear_hires.business_id', $business->getKey());
    }

    /** One of this business, or 404. */
    public static function find(Business $business, string $id): GearHire
    {
        return (Str::isUuid($id) ? self::query($business)->with(['operation', 'party', 'lines'])->find($id) : null) ?? abort(404);
    }

    /** By its number, or the name or mobile of the customer. @return Builder<GearHire> */
    public static function search(Business $business, string $words): Builder
    {
        $words = trim((string) BanglaInput::digits($words));
        $digits = ltrim((string) preg_replace('/\D/', '', $words), '0');
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';

        return self::query($business)->where(fn ($q) => $q->whereHas('operation', fn ($o) => $o->whereRaw('lower(code) like ?', [$like]))
            ->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like])->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('mobile', 'like', '%'.$digits.'%'))));
    }

    /** Days between the day it was to come back and the day the last of it came; for the page of the bill. */
    public static function wasLate(GearHire $hire): int
    {
        $last = $hire->backs()->whereNull('undone_at')->max('day');

        return $last === null ? 0 : max(0, (int) $hire->back_on->diffInDays(CarbonImmutable::parse($last), false));
    }

    public static function shownDay(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }

    // --------------------------------------------------------------- inside

    /** @return array<string, array{qty: int, rent_by: string, rate_paisa: ?int}> what is wanted of each thing */
    private static function wanted(array $data): array
    {
        $out = [];

        foreach ((array) ($data['lines'] ?? []) as $id => $one) {
            if (Str::isUuid($id) && (int) ($one['qty'] ?? 0) > 0) {
                $out[strtolower((string) $id)] = ['qty' => (int) $one['qty'], 'rent_by' => ($one['rent_by'] ?? null) === GearHireLine::WHOLE ? GearHireLine::WHOLE : GearHireLine::DAY, 'rate_paisa' => isset($one['rate_paisa']) ? (int) $one['rate_paisa'] : null];
            }
        }

        return $out !== [] ? $out : throw new EventException('gear_hires.nothing', [], 'lines');
    }

    /** The plain facts out of what was typed. @return array<string, mixed> @throws EventException day, day_back, days, days_right, rate */
    private static function facts(array $data, ?GearHire $row = null): array
    {
        [$from, $to] = [(string) ($data['out_on'] ?? ''), (string) ($data['back_on'] ?? '')];
        $today = CarbonImmutable::parse(GearSettings::today());
        $is = fn (string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1;

        if (! $is($from) || ($from !== $row?->out_on->toDateString() && ($from > $today->addDays((int) GearSettings::get('ahead_days'))->toDateString() || $from < $today->subDays((int) GearSettings::get('back_days'))->toDateString()))) {
            throw new EventException('gear_hires.day', [], 'out_on');
        }

        $long = $is($to) ? (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to), false) : -1;

        if ($long < 0 || $long > (int) GearSettings::get('days_max')) {
            throw new EventException('gear_hires.day_back', [], 'back_on');
        }

        $days = filled($data['days'] ?? null) ? (int) $data['days'] : max(1, $long);
        $days >= 1 && $days <= (int) GearSettings::get('days_max') || throw new EventException('gear_hires.days', [], 'days');
        // Fewer days than it is away is a lower price: only for who may give one, or as far as it was agreed before.
        $less = $row === null ? 0 : max(0, max(1, (int) $row->out_on->diffInDays($row->back_on)) - $row->days);
        ! empty($data['own_price']) || $days >= max(1, $long) - $less || throw new EventException('gear_hires.days_right', ['n' => Display::number(max(1, $long) - $less)], 'days');
        $most = (int) GearSettings::get('rate_max') * 100;

        foreach (['carry_paisa' => 'carry', 'deposit_asked_paisa' => 'deposit_asked'] as $column => $field) {
            (int) ($data[$column] ?? 0) >= 0 && (int) ($data[$column] ?? 0) <= $most || throw new EventException('gear_hires.rate', ['name' => __('gear_hires.fields.'.$field)], $field);
        }

        return ['out_on' => $from, 'back_on' => $to, 'days' => $days, 'place' => self::text($data['place'] ?? null, 300), 'carry_words' => self::text($data['carry_words'] ?? null, 120), 'carry_paisa' => (int) ($data['carry_paisa'] ?? 0), 'deposit_asked_paisa' => (int) ($data['deposit_asked_paisa'] ?? 0), 'note' => self::text($data['note'] ?? null, 500)];
    }

    /**
     * @param  array<string, EventGear>  $gears  locked
     * @param  array<string, array<string, mixed>>  $wanted
     * @param  array<string, GearHireLine>  $before  lines of the hire that is changed, by thing
     * @return list<array<string, mixed>> columns
     *
     * @throws EventException
     */
    private static function newLines(Business $business, array $gears, array $wanted, array $facts, array $data, ?GearHire $row = null, array $before = []): array
    {
        $out = [];

        foreach ($wanted as $id => $one) {
            $gear = $gears[$id] ?? throw new EventException('gear_hires.thing', [], 'lines');
            $old = $before[$id] ?? null;
            $gear->isActive() || $old !== null || throw new EventException('event_gears.away', ['name' => $gear->name], "lines.$id.qty");
            $one['qty'] <= (int) GearSettings::get('qty_max') || throw new EventException('event_gears.amount', [], "lines.$id.qty");
            $same = $old !== null && $old->rent_by === $one['rent_by'];
            // What was agreed stays as long as nobody types another price.
            $list = $same ? $old->list_paisa : ($one['rent_by'] === GearHireLine::DAY ? $gear->day_paisa : $gear->event_paisa);
            $rate = $one['rate_paisa'] ?? ($same ? $old->rate_paisa : $list) ?? throw new EventException('gear_hires.no_price', ['name' => $gear->name], "lines.$id.rate");
            $rate >= 0 && $rate <= (int) GearSettings::get('rate_max') * 100 || throw new EventException('gear_hires.rate', ['name' => $gear->name], "lines.$id.rate");
            $rate === $list || $list === null || ! empty($data['own_price']) || ($same && $rate === $old->rate_paisa) || throw new EventException('gear_hires.price_right', ['name' => $gear->name, 'sum' => Money::show($list)], "lines.$id.rate");
            $out[] = ['gear_id' => $id, 'name' => $old->name ?? $gear->name, 'unit' => $old->unit ?? $gear->unit, 'rent_by' => $one['rent_by'], 'list_paisa' => $list, 'rate_paisa' => $rate, 'worth_paisa' => $old === null ? $gear->worth_paisa : $old->worth_paisa, 'qty' => $one['qty'], 'paisa' => self::rent($one['rent_by'], $rate, $facts['days'], $one['qty'])];
        }

        // A smaller number on days that were there already needs no question.
        $ask = array_map(fn (array $w) => $w['qty'], $wanted);
        $row === null || $facts['out_on'] < $row->out_on->toDateString() || $facts['back_on'] > $row->back_on->toDateString() || $ask = array_filter($ask, fn (int $n, string $id) => $n > (int) ($before[$id]->qty ?? 0), ARRAY_FILTER_USE_BOTH);
        self::fits($business, $gears, $ask, $facts['out_on'], $facts['back_on'], $data, $row === null ? null : (string) $row->getKey());

        return $out;
    }

    /** @param array<string, EventGear> $gears @param array<string, int> $ask @throws EventException short, short_words */
    private static function fits(Business $business, array $gears, array $ask, string $from, string $to, array $data, ?string $but): void
    {
        $free = $ask === [] ? [] : Gears::free($business, $from, $to, $but);

        foreach ($ask as $id => $n) {
            $n > ($free[$id] ?? 0) && GearUses::short($gears[$id], $n, $free[$id] ?? 0, ! empty($data['short']), $data['short_words'] ?? null);
        }
    }

    private static function rent(string $by, int $rate, int $days, int $qty): int
    {
        return $rate * ($by === GearHireLine::DAY ? $days : 1) * $qty;
    }

    /** What came back is written on a line, or off it again; broken and missing ones go off the number of the thing. @param array{whole: int, broken: int, missing: int} $one */
    private static function write(GearHire $row, GearHireLine $line, EventGear $gear, array $one, int $side, string $userId, string $day): void
    {
        $line->forceFill(['whole' => $line->whole + $side * $one['whole'], 'broken' => $line->broken + $side * $one['broken'], 'missing' => $line->missing + $side * $one['missing']]);
        // Another number: what it costs is said again.
        $one['broken'] + $one['missing'] > 0 && $line->forceFill(['damage_paisa' => null]);
        $line->save();

        foreach (['broken' => $one['broken'], 'lost' => $one['missing']] as $reason => $n) {
            $n > 0 && Gears::log($gear, -$side * $n, $reason, $day, $userId, (string) __($side > 0 ? 'event_gears.log.hire' : 'event_gears.log.undone', ['code' => $row->code()], 'bn'), ['hire_id' => (string) $row->getKey()]);
        }
    }

    /** The sums after numbers or charges changed; a discount in taka is never more than what is left to give it on. */
    private static function resum(Business $business, GearHire $row, string $userId): void
    {
        $lines = $row->lines->map(fn (GearHireLine $l) => ['paisa' => $l->paisa])->all();
        $row->forceFill(['damage_paisa' => (int) $row->lines->sum('damage_paisa')]);
        $row->forceFill(self::sum($business, $lines, $row->carry_paisa, ['discount_type' => $row->discount_type, 'discount_value' => $row->discount_value], $userId, $row, false))->save();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  bool  $typed  false = the numbers changed, nobody gives a discount now
     * @return array<string, mixed> columns of the hire
     *
     * @throws EventException discount_over|\App\Modules\Sales\Support\SalesException
     */
    private static function sum(Business $business, array $lines, int $carry, array $data, string $userId, ?GearHire $row = null, bool $typed = true): array
    {
        $goods = array_sum(array_column($lines, 'paisa')) + $carry;
        [$type, $value] = [($data['discount_type'] ?? null) === 'percent' ? 'percent' : 'amount', blank($data['discount_value'] ?? null) || (float) $data['discount_value'] <= 0 ? null : (string) $data['discount_value']];

        // Who may give none leaves the box out of the form.
        if ($row === null && empty($data['own_price'])) {
            [$type, $value] = ['amount', null];
        }

        $discount = SaleBuilder::discount($type, $value, $goods);
        $typed && ($discount > $goods || ($type === 'percent' && (float) $value > 100)) && throw new EventException('gear_hires.discount_over', [], 'discount_value');
        $discount = min($discount, $goods);
        // What was agreed before is not asked about again, as long as it is no bigger part.
        $same = ! $typed || ($row !== null && $row->discount_paisa > 0 && ($type === 'percent' && $row->discount_type === 'percent' ? (float) $value <= (float) $row->discount_value : $discount * max(1, $row->goods_paisa) <= $row->discount_paisa * $goods));
        $discount > 0 && ! $same && DiscountLimits::check($business, $userId, $goods, $discount);
        [$late, $damage] = [(int) $row?->late_paisa, (int) $row?->damage_paisa];

        return ['goods_paisa' => $goods, 'discount_type' => $type, 'discount_value' => $value, 'discount_paisa' => $discount, 'discount_by' => $discount === 0 && $typed ? null : ($same ? $row?->discount_by : $userId), 'late_paisa' => $late, 'damage_paisa' => $damage, 'total_paisa' => $goods - $discount + $late + $damage];
    }

    /** @throws EventException */
    private static function customer(Business $business, array $data): Party
    {
        try {
            return Customers::of($business, $data);
        } catch (TailorException $e) {
            throw new EventException('event_bookings.party_'.$e->reason(), $e->values, $e->field);
        }
    }

    /** @param list<array<string, mixed>> $lines */
    private static function addLines(GearHire $row, array $lines): void
    {
        foreach ($lines as $i => $columns) {
            (new GearHireLine)->forceFill($columns + ['hire_id' => $row->getKey(), 'business_id' => $row->business_id, 'position' => $i])->save();
        }
    }

    /** "চেয়ার, টেবিল" for lists of operations; no name of a customer. @param list<array<string, mixed>> $lines */
    private static function title(array $lines): string
    {
        return mb_substr(implode(', ', array_column($lines, 'name')), 0, 120);
    }

    /** @return array<string, mixed> days, numbers and sum, as the audit log compares them */
    private static function snapshot(GearHire $row): array
    {
        return ['out' => $row->out_on->toDateString(), 'back' => $row->back_on->toDateString(), 'days' => $row->days, 'things' => $row->lines->map(fn (GearHireLine $l) => $l->name.' '.$l->count())->implode(', '), 'total' => $row->total_paisa];
    }

    /** What the caller holds is as it stands now. */
    private static function handed(GearHire $hire, GearHire $row): GearHire
    {
        return $hire->setRawAttributes($row->getAttributes(), true)->setRelations([]);
    }

    private static function state(GearHire $row): EventException
    {
        return new EventException('gear_hires.state', ['state' => $row->stateLabel()]);
    }

    private static function text(mixed $value, int $max): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
