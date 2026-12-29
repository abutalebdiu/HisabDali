<?php

namespace App\Modules\BrickSeasons\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Models\VoucherLine;
use App\Modules\BrickDadons\Support\Dadons;
use App\Modules\BrickDadons\Support\Deals;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\Operations\Support\Operations;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageBook;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M72.01 The only writer of brick_seasons. A season has an operation of its
 * own (brick_season, BJ); costs, wages and money given ahead name it.
 *
 *   planned    before the work starts; money ahead and costs can be written
 *   running    bricks are made and burnt; one at a time
 *   closed     over; opened again with a word
 *   cancelled  called off while nothing was written; can come back
 *
 * Locks: the business (as every voucher does), then the season.
 * Added by hand (batch 42).
 */
final class Seasons
{
    /** The season somebody most likely means: the one that is running, else the planned one that comes first. */
    public static function open(Business $b): ?BrickSeason
    {
        return self::query($b)->whereIn('state', [BrickSeason::RUNNING, BrickSeason::PLANNED])->orderByRaw("state = 'running' desc")->orderBy('starts_on')->orderBy('id')->first();
    }

    /** Only the one that is running: bricks are written on it alone. */
    public static function running(Business $b): ?BrickSeason
    {
        return self::query($b)->where('state', BrickSeason::RUNNING)->first();
    }

    /** One of this kiln, or 404. */
    public static function find(Business $b, string $id): BrickSeason
    {
        abort_unless(Str::isUuid($id), 404);

        return self::query($b)->with(['operation', 'creator'])->findOrFail($id);
    }

    /** The season of an operation, or null when it is not one of this kiln. */
    public static function ofOperation(Business $b, ?string $operationId): ?BrickSeason
    {
        return is_string($operationId) && Str::isUuid($operationId) ? self::query($b)->with('operation')->where('operation_id', $operationId)->first() : null;
    }

    /** Seasons to choose from, the running one first: operation id => name. Closed ones only when asked for (a bill that comes late). @return array<string, string> */
    public static function options(Business $b, bool $closed = false): array
    {
        return self::query($b)->whereIn('state', [BrickSeason::RUNNING, BrickSeason::PLANNED, ...($closed ? [BrickSeason::CLOSED] : [])])->orderByRaw("case state when 'running' then 0 when 'planned' then 1 else 2 end")->orderByDesc('starts_on')->orderBy('id')->get()
            ->mapWithKeys(fn (BrickSeason $s) => [(string) $s->operation_id => $s->name.($s->isRunning() ? '' : ' ('.__('brick_seasons.states.'.$s->state).')')])->all();
    }

    /** @return Builder<BrickSeason> */
    public static function query(Business $b): Builder
    {
        return BrickSeason::query()->withoutGlobalScope('business')->where('brick_seasons.business_id', $b->getKey());
    }

    /** The season before this one, for comparing. */
    public static function before(BrickSeason $season): ?BrickSeason
    {
        return BrickSeason::query()->withoutGlobalScope('business')->with('operation')->where('business_id', $season->business_id)->where('state', '!=', BrickSeason::CANCELLED)->where('starts_on', '<', $season->starts_on->toDateString())->orderByDesc('starts_on')->orderBy('id')->first();
    }

    /**
     * A new season. When its first day is here and no other is running, it
     * runs at once; else it is planned. The same form_key once more gives the
     * season that is there already.
     *
     * @param  array<string, mixed>  $data  form_key (uuid), name, starts_on, ends_on, note
     *
     * @throws BrickException name_taken, ends_before
     */
    public static function create(Business $b, array $data, ?string $userId): BrickSeason
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            self::lockBusiness((string) $b->getKey());
            $again = self::query($b)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $words = self::words($b, $data);
            $operation = Operations::create($b, Operation::BRICK_SEASON, ['title' => self::title($words['name']), 'planned_start_on' => $words['starts_on'], 'planned_end_on' => $words['ends_on']], $userId);
            $season = new BrickSeason;
            $season->forceFill(['business_id' => $b->getKey(), 'operation_id' => $operation->getKey(), 'state' => BrickSeason::PLANNED, 'form_key' => $data['form_key'], 'created_by' => $userId] + $words)->save();
            $season->setRelation('operation', $operation);
            Audit::record('commerce.brick.season.created', $season, summary: (string) __('brick_seasons.audit.created', ['name' => $season->name], 'bn'), business: $b);

            if ($words['starts_on'] <= self::today() && self::running($b) === null) {
                self::to($season, BrickSeason::RUNNING, null, $words['starts_on']);
            }

            return $season;
        });
    }

    /**
     * Name, days and words of a season that is not over.
     *
     * @param  array<string, mixed>  $data  name, starts_on, ends_on, note
     *
     * @throws BrickException closed, name_taken, ends_before, start_ahead, start_after_work
     */
    public static function change(BrickSeason $given, array $data): BrickSeason
    {
        return DB::transaction(function () use ($given, $data) {
            $season = self::lockWithWages($given);
            $season->isOpen() || throw self::no('closed');
            $was = $season->starts_on->toDateString();
            $words = self::words(Business::query()->findOrFail($season->business_id), $data, $season);

            if ($season->isRunning()) {
                $words['starts_on'] <= self::today() || throw self::no('start_ahead', [], 'starts_on');
                $first = Kiln::firstDay($season);
                $first === null || $words['starts_on'] <= $first || throw self::no('start_after_work', ['date' => Display::date(CarbonImmutable::parse($first))], 'starts_on');
            }

            $season->forceFill($words);
            $changed = array_keys($season->getDirty());
            $season->save();
            $season->operation->forceFill(['title' => self::title($words['name']), 'planned_start_on' => $words['starts_on'], 'planned_end_on' => $words['ends_on'], 'starts_on' => $words['starts_on']])->save();
            Deals::follow($season, $was);
            $changed === [] || Audit::record('commerce.brick.season.updated', $season, summary: (string) __('brick_seasons.audit.updated', ['name' => $season->name], 'bn'), meta: ['fields' => $changed], business: (string) $season->business_id);

            return $season;
        });
    }

    /** The work starts. A planned day that lies ahead becomes today. @throws BrickException not_planned, other_runs */
    public static function start(BrickSeason $given): BrickSeason
    {
        return DB::transaction(function () use ($given) {
            $season = self::lockWithWages($given);
            $season->state === BrickSeason::PLANNED || throw self::no('not_planned');
            self::alone($season);
            $was = $season->starts_on->toDateString();
            $day = min($was, self::today());
            $season->forceFill(['starts_on' => $day]);
            self::to($season, BrickSeason::RUNNING, null, $day);
            Deals::follow($season, $was);

            return $season;
        });
    }

    /** Started by mistake: planned again while no brick is written. @throws BrickException not_running, has_work */
    public static function wait(BrickSeason $given): BrickSeason
    {
        return DB::transaction(function () use ($given) {
            $season = self::lock($given);
            $season->isRunning() || throw self::no('not_running');
            Kiln::firstDay($season) === null || throw self::no('has_work');
            self::to($season, BrickSeason::PLANNED, null);

            return $season;
        });
    }

    /** The season is over. With bricks still in the field or in the kiln a word is needed. @throws BrickException not_running, bricks_left */
    public static function close(BrickSeason $given, ?string $reason): BrickSeason
    {
        return DB::transaction(function () use ($given, $reason) {
            $season = self::lock($given);
            $season->isRunning() || throw self::no('not_running');
            $reason = self::word($reason);
            $now = Kiln::now($season);
            $now['field'] + $now['kiln'] > 0 && $reason === null && throw self::no('bricks_left', ['field' => Display::quantity($now['field']), 'kiln' => Display::quantity($now['kiln'])], 'reason');
            self::to($season, BrickSeason::CLOSED, $reason);

            return $season;
        });
    }

    /** Closed too early: it goes on. Called off by mistake: planned again. @throws BrickException open, other_runs, why */
    public static function reopen(BrickSeason $given, ?string $reason): BrickSeason
    {
        return DB::transaction(function () use ($given, $reason) {
            $season = self::lock($given);
            $season->isOpen() && throw self::no('open');
            $reason = self::word($reason) ?? throw self::no('why', [], 'reason');
            $season->state === BrickSeason::CLOSED && self::alone($season);
            self::to($season, $season->state === BrickSeason::CLOSED ? BrickSeason::RUNNING : BrickSeason::PLANNED, $reason);

            return $season;
        });
    }

    /** There will be no such season. Only while nothing names it. @throws BrickException not_planned, has_work, why */
    public static function cancel(BrickSeason $given, ?string $reason): BrickSeason
    {
        return DB::transaction(function () use ($given, $reason) {
            $season = self::lock($given);
            $season->state === BrickSeason::PLANNED || throw self::no('not_planned');
            self::isUsed($season) && throw self::no('has_work');
            self::to($season, BrickSeason::CANCELLED, self::word($reason) ?? throw self::no('why', [], 'reason'));

            return $season;
        });
    }

    /** Bricks, a cost, wages or money given ahead name it. */
    public static function isUsed(BrickSeason $season): bool
    {
        if (Kiln::firstDay($season) !== null) {
            return true;
        }

        $vouchers = VoucherLine::query()->withoutGlobalScope('business')->join('vouchers', 'vouchers.id', '=', 'voucher_lines.voucher_id')->where('vouchers.business_id', $season->business_id)->where('vouchers.status', 'posted')
            ->where(fn ($q) => $q->where('vouchers.operation_id', $season->operation_id)->orWhere('voucher_lines.operation_id', $season->operation_id))->exists();

        $names = fn (string $table) => DB::table($table)->where($table.'.operation_id', $season->operation_id);

        return $vouchers || $names('work_entries')->whereNull('dropped_at')->exists() || $names('brick_deals')->exists()
            || $names('brick_dadons')->join('loans', 'loans.id', '=', 'brick_dadons.loan_id')->join('vouchers', 'vouchers.id', '=', 'loans.first_voucher_id')->where('vouchers.status', 'posted')->exists();
    }

    /** Money given ahead for this season that is not settled yet. @return array{people: int, paisa: int} */
    public static function unsettled(BrickSeason $season): array
    {
        return Dadons::openOf($season);
    }

    /** The business before the season: every voucher takes them in this order. */
    public static function lock(BrickSeason $season): BrickSeason
    {
        self::lockBusiness((string) $season->business_id);

        return BrickSeason::query()->withoutGlobalScope('business')->with('operation')->whereKey($season->getKey())->lockForUpdate()->firstOrFail();
    }

    /** The owner deletes the account: words of the closed kilns go, the figures stay in the books. */
    public static function forget(string $userId): void
    {
        $mine = fn () => DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('brick_seasons')->whereIn('business_id', $mine())->update(['note' => null, 'reason' => null, 'updated_at' => now()]);
        DB::table('brick_raws')->whereIn('business_id', $mine())->update(['words' => null, 'undo_reason' => null, 'updated_at' => now()]);
        DB::table('brick_lots')->whereIn('business_id', $mine())->update(['words' => null, 'close_reason' => null, 'undo_reason' => null, 'updated_at' => now()]);
        DB::table('brick_outs')->whereIn('business_id', $mine())->update(['words' => null, 'undo_reason' => null, 'updated_at' => now()]);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** @param array<string, mixed> $values */
    public static function no(string $reason, array $values = [], string $field = 'form'): BrickException
    {
        return new BrickException($reason, $values, $field);
    }

    /** A word of at least three letters, or null. */
    public static function word(?string $reason): ?string
    {
        $reason = mb_substr(Str::squish((string) $reason), 0, 300);

        return mb_strlen($reason) >= 3 ? $reason : null;
    }

    // ------------------------------------------------------------------ steps

    /** The first day may change, and with it the rates that were agreed: the wages come before the business (WageBook). */
    private static function lockWithWages(BrickSeason $season): BrickSeason
    {
        WageBook::lock((string) $season->business_id, Trades::BRICK);

        return self::lock($season);
    }

    private static function lockBusiness(string $id): void
    {
        Business::query()->whereKey($id)->lockForUpdate()->first();
    }

    /** @throws BrickException other_runs */
    private static function alone(BrickSeason $season): void
    {
        $other = BrickSeason::query()->withoutGlobalScope('business')->where('business_id', $season->business_id)->where('state', BrickSeason::RUNNING)->whereKeyNot($season->getKey())->first();
        $other === null || throw self::no('other_runs', ['name' => $other->name]);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> @throws BrickException name_taken, ends_before */
    private static function words(Business $b, array $data, ?BrickSeason $self = null): array
    {
        $name = mb_substr(Str::squish((string) $data['name']), 0, 60);
        self::query($b)->where('state', '!=', BrickSeason::CANCELLED)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($self, fn ($q) => $q->whereKeyNot($self->getKey()))->exists() && throw self::no('name_taken', ['name' => $name], 'name');
        $ends = blank($data['ends_on'] ?? null) ? null : (string) $data['ends_on'];
        $ends !== null && $ends < (string) $data['starts_on'] && throw self::no('ends_before', [], 'ends_on');

        return ['name' => $name, 'starts_on' => (string) $data['starts_on'], 'ends_on' => $ends, 'note' => blank($data['note'] ?? null) ? null : mb_substr(trim((string) $data['note']), 0, 500)];
    }

    private static function title(string $name): string
    {
        return mb_substr(__('brick_seasons.title_of', ['name' => $name], 'bn'), 0, 100);
    }

    private static function to(BrickSeason $season, string $state, ?string $reason, ?string $day = null): void
    {
        $season->forceFill(['state' => $state, 'reason' => $reason, 'closed_on' => in_array($state, [BrickSeason::CLOSED, BrickSeason::CANCELLED], true) ? self::today() : null])->save();
        Operations::transition($season->operation, BrickSeason::OPERATION[$state], $day, $reason, true);
        Audit::record('commerce.brick.season.'.$state, $season, summary: (string) __('brick_seasons.audit.'.$state, ['name' => $season->name], 'bn'), business: (string) $season->business_id);
    }
}
