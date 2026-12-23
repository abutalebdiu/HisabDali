<?php

namespace App\Modules\PressOutside\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressOutside\Models\PressOutsideBack;
use App\Modules\PressOutside\Models\PressOutsideRow;
use App\Modules\PressOutside\Models\PressOutsideWork;
use App\Modules\PressOutside\Support\Types\PressOutsideType;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Support\Rates;
use App\Modules\PressStock\Support\JobCost;
use App\Modules\Purchases\Support\Suppliers;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M46.05 Printing work given to a supplier and what came back; the only
 * writer of press_outside_works, press_outside_rows and press_outside_backs.
 * Bills are in OutsideBills.
 *
 *  - give(): one paper for one supplier, a row for each job
 *  - back(): how many came back good and spoilt, in parts too
 *  - close(): the rest does not come; cancel(): it was written by mistake
 *  - agree(): the price of a row, until it is billed
 *
 * The paper is always locked first. Added by hand (batch 29).
 */
final class Outside
{
    /** Prices, bills and dues: only for these members, everywhere. */
    public static function seesMoney(): bool
    {
        return Access::allows('service.press.outside.bill');
    }

    /** @return Builder<PressOutsideWork> */
    public static function query(Business $business): Builder
    {
        return PressOutsideWork::query()->withoutGlobalScope('business')->where('press_outside_works.business_id', $business->getKey());
    }

    /**
     * What can be done outside: the works after the printing of the price list, then the names of config press.outside_kinds.
     *
     * @return array<string, string> "f:<id of press_finishes>" or "k:<key>" => name
     */
    public static function kinds(Business $business): array
    {
        $out = [];

        foreach (Rates::of($business, 'finishes') as $finish) {
            $out['f:'.$finish->getKey()] = (string) $finish->name;
        }

        $en = app()->getLocale() === 'en';

        foreach ((array) PressSettings::get('outside_kinds') as $key => $names) {
            $name = (string) ($en ? $names['en'] : $names['bn']);
            in_array($name, $out, true) || $out['k:'.$key] = $name;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data  party_id, or supplier_name and supplier_mobile; day, due_on, note, form_key;
     *                                      rows: list of job_id, kind (key of kinds()) or what, sent, basis, price_paisa
     *
     * @throws OutsideException
     */
    public static function give(Business $business, array $data, string $userId): PressOutsideWork
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['press_outside:'.$business->getKey()]);

            if (filled($data['form_key'] ?? null) && ($old = self::query($business)->where('form_key', $data['form_key'])->first()) !== null) {
                return $old;
            }

            (string) $data['day'] > PressSettings::today() && throw new OutsideException('day_ahead', [], 'day');
            filled($data['due_on'] ?? null) && (string) $data['due_on'] < (string) $data['day'] && throw new OutsideException('due_before', [], 'due_on');
            $rows = self::rows($business, $data['rows'] ?? []);
            $party = self::supplier($business, $data);
            $work = (new PressOutsideWork)->forceFill([
                'business_id' => $business->getKey(), 'no' => 1 + (int) self::query($business)->max('no'), 'party_id' => $party->getKey(), 'day' => $data['day'], 'due_on' => ($data['due_on'] ?? null) ?: null,
                'note' => self::text($data['note'] ?? null, 300), 'state' => PressOutsideWork::OUT, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId,
            ]);
            $work->save();

            foreach ($rows as $i => $row) {
                (new PressOutsideRow)->forceFill($row + ['business_id' => $business->getKey(), 'work_id' => $work->getKey(), 'line_no' => $i + 1])->save();
            }

            Audit::record('service.press.outside.given', $work, summary: __('press_outside.audit.given', ['work' => $work->number('bn'), 'party' => $party->name, 'n' => Display::number(count($rows))], 'bn'), business: $business);

            return $work->setRelation('party', $party)->load('rows');
        });
    }

    /**
     * What came back today. Never more than what is still there.
     *
     * @param  array<string, mixed>  $data  day, rows (row id => [good, spoilt]), note, form_key
     *
     * @throws OutsideException
     */
    public static function back(PressOutsideWork $given, array $data, string $userId): PressOutsideWork
    {
        return DB::transaction(function () use ($given, $data, $userId) {
            $work = self::lock($given);
            $key = Str::isUuid($data['form_key'] ?? null) ? strtolower((string) $data['form_key']) : throw new OutsideException('form');

            if (PressOutsideBack::query()->withoutGlobalScope('business')->where('work_id', $work->getKey())->where('form_key', $key)->exists()) {
                return self::fill($given, $work);
            }

            $work->stands() || throw new OutsideException('state', ['state' => $work->stateLabel()]);
            (string) $data['day'] > PressSettings::today() && throw new OutsideException('day_ahead', [], 'day');
            (string) $data['day'] < $work->day->toDateString() && throw new OutsideException('back_before', ['day' => Display::date($work->day)], 'day');
            $rows = $work->rows->keyBy(fn (PressOutsideRow $r) => (string) $r->getKey());
            $n = ['good' => 0, 'spoilt' => 0];

            foreach ($data['rows'] ?? [] as $id => $counts) {
                [$good, $spoilt] = [(int) ($counts['good'] ?? 0), (int) ($counts['spoilt'] ?? 0)];

                if ($good === 0 && $spoilt === 0) {
                    continue;
                }

                $row = $rows->get((string) $id) ?? throw new OutsideException('form');
                $good < 0 || $spoilt < 0 || $good + $spoilt > $row->open() ? throw new OutsideException('more_than_sent', ['what' => $row->what, 'n' => Display::number($row->open())], 'rows.'.$id.'.good') : null;
                (new PressOutsideBack)->forceFill(['business_id' => $work->business_id, 'work_id' => $work->getKey(), 'row_id' => $row->getKey(), 'form_key' => $key, 'day' => $data['day'], 'good' => $good, 'spoilt' => $spoilt, 'note' => self::text($data['note'] ?? null, 200), 'created_by' => $userId])->save();
                $n = ['good' => $n['good'] + $good, 'spoilt' => $n['spoilt'] + $spoilt];
            }

            array_sum($n) === 0 && throw new OutsideException('nothing_back', [], 'rows');
            self::settle($work);
            Audit::record('service.press.outside.back', $work, summary: __('press_outside.audit.back', ['work' => $work->number('bn'), 'good' => Display::number($n['good']), 'spoilt' => Display::number($n['spoilt'])], 'bn'), business: (string) $work->business_id);

            return self::fill($given, $work);
        });
    }

    /** One form of back() was wrong: all its rows go. @throws OutsideException billed, gone */
    public static function undoBack(PressOutsideWork $given, string $key, string $userId): PressOutsideWork
    {
        return DB::transaction(function () use ($given, $key, $userId) {
            $work = self::lock($given);
            $backs = PressOutsideBack::query()->withoutGlobalScope('business')->where('work_id', $work->getKey())->where('form_key', $key)->whereNull('undone_at')->get();
            $backs->isEmpty() && throw new OutsideException('gone');
            // The bill was written on what came back.
            $work->rows->whereIn('id', $backs->pluck('row_id')->all())->contains(fn (PressOutsideRow $r) => $r->billRow !== null) && throw new OutsideException('billed');
            $backs->each(fn (PressOutsideBack $b) => $b->forceFill(['undone_at' => now(), 'undone_by' => $userId])->save());
            self::settle($work);
            Audit::record('service.press.outside.back_undone', $work, summary: __('press_outside.audit.back_undone', ['work' => $work->number('bn')], 'bn'), business: (string) $work->business_id);

            return self::fill($given, $work);
        });
    }

    /** What is still there does not come any more. @throws OutsideException state */
    public static function close(PressOutsideWork $given, string $reason, string $userId): PressOutsideWork
    {
        return self::end($given, PressOutsideWork::CLOSED, $reason, $userId);
    }

    /** Written by mistake: nothing went there. @throws OutsideException state, billed, came_back */
    public static function cancel(PressOutsideWork $given, string $reason, string $userId): PressOutsideWork
    {
        return self::end($given, PressOutsideWork::CANCELLED, $reason, $userId);
    }

    /** The price of a row, also later; empty takes it away. @throws OutsideException state, billed, price */
    public static function agree(PressOutsideRow $given, ?string $basis, ?int $paisa): PressOutsideRow
    {
        return DB::transaction(function () use ($given, $basis, $paisa) {
            $work = self::lock($given->work);
            $row = $work->rows->firstWhere('id', $given->getKey());
            $work->stands() || throw new OutsideException('state', ['state' => $work->stateLabel()]);
            $row->billRow !== null && throw new OutsideException('billed');
            $before = $row->only(['basis', 'price_paisa']);
            $row->forceFill(self::price($basis, $paisa, 'price'))->save();
            $changes = Audit::compare($before, $row->only(['basis', 'price_paisa']));
            $changes !== [] && Audit::record('service.press.outside.priced', $work, summary: __('press_outside.audit.priced', ['work' => $work->number('bn'), 'what' => $row->what], 'bn'), changes: $changes, business: (string) $work->business_id);

            return $given->setRawAttributes($row->getAttributes(), true);
        });
    }

    /**
     * For the page of a job.
     *
     * @return array{cost: int, out: int} what stands in the books (paisa); rows that are not back yet
     */
    public static function figures(PressJob $job): array
    {
        return ['cost' => JobCost::account($job, PressOutsideType::COST), 'out' => PressOutsideRow::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->whereHas('work', fn ($q) => $q->where('state', PressOutsideWork::OUT))->with('backs')->get()->filter(fn (PressOutsideRow $r) => $r->open() > 0)->count()];
    }

    /** The owner deletes the account: words of the closed presses go, the figures stay in the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('press_outside_works')->whereIn('business_id', $closed)->update(['note' => null, 'end_reason' => null, 'updated_at' => now()]);
        DB::table('press_outside_backs')->whereIn('business_id', $closed)->update(['note' => null, 'updated_at' => now()]);
        DB::table('press_outside_bills')->whereIn('business_id', $closed)->update(['note' => null, 'undo_reason' => null, 'updated_at' => now()]);
    }

    public static function lock(PressOutsideWork $work): PressOutsideWork
    {
        return PressOutsideWork::query()->withoutGlobalScope('business')->whereKey($work->getKey())->lockForUpdate()->firstOrFail()->load(['rows.backs', 'rows.billRow', 'party']);
    }

    // ------------------------------------------------------------------ steps

    private static function end(PressOutsideWork $given, string $to, string $reason, string $userId): PressOutsideWork
    {
        return DB::transaction(function () use ($given, $to, $reason, $userId) {
            $work = self::lock($given);
            $billed = $work->rows->contains(fn (PressOutsideRow $r) => $r->billRow !== null);

            if ($to === PressOutsideWork::CANCELLED) {
                $work->stands() || throw new OutsideException('state', ['state' => $work->stateLabel()], 'reason');
                $billed && throw new OutsideException('billed', [], 'reason');
                $work->rows->contains(fn (PressOutsideRow $r) => $r->backs->isNotEmpty()) && throw new OutsideException('came_back', [], 'reason');
            } else {
                $work->isOut() || throw new OutsideException('state', ['state' => $work->stateLabel()], 'reason');
            }

            $work->forceFill(['state' => $to, 'end_reason' => self::text($reason, 200), 'ended_at' => now(), 'ended_by' => $userId])->save();
            Audit::record('service.press.outside.'.$to, $work, summary: __('press_outside.audit.'.$to, ['work' => $work->number('bn'), 'reason' => $reason], 'bn'), business: (string) $work->business_id);

            return self::fill($given, $work);
        });
    }

    /** Is something still there? */
    private static function settle(PressOutsideWork $work): void
    {
        $work->load('rows.backs');
        $open = $work->rows->contains(fn (PressOutsideRow $r) => $r->open() > 0);
        $state = $open ? ($work->state === PressOutsideWork::CLOSED ? PressOutsideWork::CLOSED : PressOutsideWork::OUT) : PressOutsideWork::BACK;
        $work->state === $state || $work->forceFill(['state' => $state])->save();
    }

    /**
     * @param  array<int, array<string, mixed>>  $given
     * @return list<array<string, mixed>> columns of press_outside_rows
     *
     * @throws OutsideException no_rows, job, kind, sent, price
     */
    private static function rows(Business $business, array $given): array
    {
        $given = array_filter($given, fn ($r) => is_array($r) && array_filter(array_intersect_key($r, ['job_id' => 1, 'kind' => 1, 'what' => 1, 'sent' => 1]), filled(...)) !== []);
        $given === [] && throw new OutsideException('no_rows', [], 'rows');
        $kinds = self::kinds($business);
        $out = [];

        foreach ($given as $i => $r) {
            $job = null;

            if (filled($r['job_id'] ?? null)) {
                $job = (Str::isUuid($r['job_id']) ? PressJob::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', '<>', PressJob::CANCELLED)->find($r['job_id']) : null) ?? throw new OutsideException('job', [], 'rows.'.$i.'.job_id');
            }

            $kind = (string) ($r['kind'] ?? '');
            $own = self::text($r['what'] ?? null, 120);
            $name = $kinds[$kind] ?? null;
            $what = $name === null ? $own : mb_substr($name.($own === null ? '' : ', '.$own), 0, 120);
            $what ?? throw new OutsideException('kind', [], 'rows.'.$i.'.what');
            $sent = (int) ($r['sent'] ?? 0);
            $sent < 1 || $sent > (int) PressSettings::get('quantity_max') ? throw new OutsideException('sent', [], 'rows.'.$i.'.sent') : null;
            $finish = $name !== null && str_starts_with($kind, 'f:') ? substr($kind, 2) : null;
            $out[] = ['job_id' => $job?->getKey(), 'finish_id' => $finish, 'what' => $what, 'sent' => $sent] + self::price($r['basis'] ?? null, $r['price_paisa'] ?? null, 'rows.'.$i.'.price');
        }

        return $out;
    }

    /** Both or none. @return array{basis: ?string, price_paisa: ?int} */
    private static function price(?string $basis, ?int $paisa, string $field): array
    {
        if ($paisa === null) {
            return ['basis' => null, 'price_paisa' => null];
        }

        in_array($basis, PressOutsideRow::BASES, true) && $paisa > 0 && $paisa <= 100000000000 || throw new OutsideException('price', [], $field);

        return ['basis' => $basis, 'price_paisa' => $paisa];
    }

    /** One picked, one with the same mobile or name, or a new one. @param array<string, mixed> $data @throws OutsideException */
    private static function supplier(Business $business, array $data): Party
    {
        $parties = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($data['supplier_name'] ?? '')));

        if (filled($data['party_id'] ?? null)) {
            $party = (Str::isUuid($data['party_id']) ? $parties()->find($data['party_id']) : null) ?? throw new OutsideException('supplier', [], 'party_id');
        } else {
            $name === '' && throw new OutsideException('supplier', [], 'party_id');
            $mobile = ($data['supplier_mobile'] ?? null) ?: null;
            $party = $mobile === null ? null : $parties()->where('mobile', $mobile)->first();

            if ($party !== null && mb_strtolower((string) $party->name) !== mb_strtolower($name)) {
                throw new OutsideException('mobile_other', ['name' => (string) $party->name], 'supplier_mobile');
            }

            $party ??= $parties()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($mobile !== null, fn ($q) => $q->whereNull('mobile'))->whereHas('roles', fn ($q) => $q->where('role_key', Suppliers::ROLE))->first();
            $party ??= Suppliers::quickAdd($business, mb_substr($name, 0, 100), $mobile);
        }

        Suppliers::ensureRole($party);

        return $party;
    }

    private static function fill(PressOutsideWork $given, PressOutsideWork $work): PressOutsideWork
    {
        $given->setRawAttributes($work->getAttributes(), true);
        $given->unsetRelations();

        return $given;
    }

    public static function text(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
