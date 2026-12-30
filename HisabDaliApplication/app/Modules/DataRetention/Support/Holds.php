<?php

namespace App\Modules\DataRetention\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\Breaches\Support\Breaches;
use App\Modules\DataRetention\Models\DataClass;
use App\Modules\DataRetention\Models\RetentionHold;
use App\Support\Audit\Audit;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * M26.06 Data that is on hold: of a business, a person or a whole class.
 * Placed and let go only by a super admin with a reason, never deleted.
 * A hold goes on after its day until somebody lets it go: when in doubt the
 * data stays, and the alert "retention.holds" says that one waits.
 *
 * Every job that deletes by age asks here first:
 *
 *     Holds::free(DB::table('sms_messages'), 'messages', 'business_id')
 *     Holds::free(AdCall::query(), 'messages', null, ['poster_id', 'user_id'])
 *
 * The subjects of a data breach whose data is held (M26.08, Breaches) and
 * the time around a breach (freeLogs) count as well.
 *
 * What a hold does not stop: a person who deletes their own account (SRS
 * M26.08, edge cases) and what somebody deletes by hand. The page says so.
 * Added by hand (batch 49).
 */
final class Holds
{
    /**
     * Leaves out what is on hold.
     *
     * @template T of Builder
     *
     * @param  T  $query
     * @param  string|null  $business  column with the business
     * @param  list<string>  $people  columns with a person
     * @param  array<string, string>  $numbers  column => plain or hash, of the mobile of a person
     * @return T
     */
    public static function free($query, string $class, ?string $business = null, array $people = [], array $numbers = [])
    {
        if (self::classHeld($class)) {
            return $query->whereRaw('false');
        }

        foreach (self::columns($business, $people, $numbers) as $column => $values) {
            $query->where(fn ($q) => $q->whereNull($column)->orWhereNotIn($column, $values));
        }

        return $query;
    }

    /** The other half: only what is on hold. */
    public static function held($query, string $class, ?string $business = null, array $people = [], array $numbers = [])
    {
        if (self::classHeld($class)) {
            return $query;
        }

        $columns = self::columns($business, $people, $numbers);

        return $columns === [] ? $query->whereRaw('false') : $query->where(function ($q) use ($columns) {
            foreach ($columns as $column => $values) {
                $q->orWhereIn($column, $values);
            }
        });
    }

    /** Alerts and logs of the time around a data breach stay (FR-M26.08-07). */
    public static function freeLogs($query, string $column)
    {
        foreach (Breaches::logHoldWindows() as $window) {
            $query->where(fn ($q) => $q->where($column, '<', $window['from'])->when($window['until'], fn ($w) => $w->orWhere($column, '>', $window['until'])));
        }

        return $query;
    }

    public static function any(): bool
    {
        return self::open()->exists() || self::ids('business') !== [] || self::ids('user') !== [];
    }

    public static function classHeld(string $class): bool
    {
        return self::open()->where('subject_type', 'class')->where('class_key', $class)->exists();
    }

    /** Businesses or people on hold today. @return list<string> */
    public static function ids(string $type): array
    {
        return array_values(array_unique([...self::open()->where('subject_type', $type)->pluck('subject_id')->map(strval(...))->all(), ...Breaches::heldSubjects($type)]));
    }

    /** Holds nobody looked at although their day is over. */
    public static function late(): int
    {
        return RetentionHold::query()->whereNull('released_at')->where('until_on', '<', now('Asia/Dhaka')->toDateString())->count();
    }

    // ------------------------------------------------- placing and letting go

    /**
     * Who is meant by a mobile, a name or an id. More than one: the admin picks.
     *
     * @return array<string, string> id => name with enough to tell them apart (no mobile in full)
     */
    public static function find(string $type, string $who): array
    {
        $mobile = Mobile::normalize($who);
        $uuid = preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $who) === 1;

        if ($type === 'user') {
            return User::query()->when($uuid, fn ($q) => $q->whereKey($who), fn ($q) => $mobile === null ? $q->whereRaw('false') : $q->where('mobile', $mobile))->limit(20)->get()
                ->mapWithKeys(fn (User $u) => [(string) $u->getKey() => (string) $u->name])->all();
        }

        return Business::query()->when($uuid, fn ($q) => $q->whereKey($who), fn ($q) => $mobile !== null
                ? $q->whereIn('owner_id', User::query()->where('mobile', $mobile)->select('id'))
                : $q->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($who), '%_\\').'%']))
            ->orderBy('name')->orderBy('id')->limit(20)->get()
            ->mapWithKeys(fn (Business $b) => [(string) $b->getKey() => $b->name.($b->district ? ' ('.$b->district.')' : '')])->all();
    }

    /** @throws RetentionException hold_exists, hold_subject */
    public static function place(string $type, string $subject, string $reason, string $from, string $until, User $admin): RetentionHold
    {
        $name = match ($type) {
            'class' => DataClass::query()->where('key', $subject)->first()?->name_bn,
            'user' => User::query()->find($subject)?->name,
            'business' => Business::query()->find($subject)?->name,
            default => null,
        };

        if ($name === null) {
            throw new RetentionException('hold_subject');
        }

        try {
            return DB::transaction(function () use ($type, $subject, $name, $reason, $from, $until, $admin) {
                $hold = new RetentionHold;
                $hold->forceFill([
                    'subject_type' => $type, 'subject_id' => $type === 'class' ? null : $subject, 'class_key' => $type === 'class' ? $subject : null, 'subject_name' => mb_substr((string) $name, 0, 120),
                    'reason' => $reason, 'from_on' => $from, 'until_on' => $until, 'placed_by' => $admin->getKey(), 'placed_by_name' => mb_substr((string) $admin->name, 0, 100),
                ])->save();
                self::note($hold, 'placed', $reason);

                return $hold;
            });
        } catch (QueryException $e) {
            throw $e->getCode() === '23505' ? new RetentionException('hold_exists', ['name' => (string) $name]) : $e;
        }
    }

    /** Another reason or another day to look again. @throws RetentionException hold_over */
    public static function change(RetentionHold $hold, string $reason, string $from, string $until): void
    {
        self::under($hold, function (RetentionHold $row) use ($reason, $from, $until) {
            $before = $row->only(['reason', 'from_on', 'until_on']);
            $row->forceFill(['reason' => $reason, 'from_on' => $from, 'until_on' => $until])->save();
            self::note($row, 'reviewed', $reason, Audit::compare($before, $row->only(['reason', 'from_on', 'until_on'])));
        });
    }

    /** @throws RetentionException hold_over */
    public static function release(RetentionHold $hold, string $reason, User $admin): void
    {
        self::under($hold, function (RetentionHold $row) use ($reason, $admin) {
            $row->forceFill(['released_at' => now(), 'released_by' => $admin->getKey(), 'released_by_name' => mb_substr((string) $admin->name, 0, 100), 'release_reason' => $reason])->save();
            self::note($row, 'released', $reason);
        });
    }

    // ---------------------------------------------------------------- inside

    private static function open()
    {
        return RetentionHold::query()->whereNull('released_at')->where('from_on', '<=', now('Asia/Dhaka')->toDateString());
    }

    /** Only columns for which something is on hold. @return array<string, list<string>> */
    private static function columns(?string $business, array $people, array $numbers): array
    {
        $out = [];

        if ($business !== null && ($ids = self::ids('business')) !== []) {
            $out[$business] = $ids;
        }

        if (($people !== [] || $numbers !== []) && ($ids = self::ids('user')) !== []) {
            foreach ($people as $column) {
                $out[$column] = $ids;
            }

            $mobiles = $numbers === [] ? [] : User::query()->whereIn('id', $ids)->pluck('mobile')->map(strval(...))->filter()->values()->all();

            foreach ($mobiles === [] ? [] : $numbers as $column => $how) {
                $out[$column] = $how === 'hash' ? array_map(fn (string $m) => (string) Mobile::hash($m), $mobiles) : $mobiles;
            }
        }

        return $out;
    }

    private static function under(RetentionHold $hold, callable $do): void
    {
        DB::transaction(function () use ($hold, $do) {
            $row = RetentionHold::query()->lockForUpdate()->findOrFail($hold->getKey());

            if ($row->released_at !== null) {
                throw new RetentionException('hold_over');
            }

            $do($row);
        });
    }

    private static function note(RetentionHold $hold, string $what, string $reason, array $changes = []): void
    {
        Audit::record('admin.retention.hold_'.$what, $hold, summary: __('data_holds.audit.'.$what, ['name' => $hold->subject_name], 'bn'), changes: $changes, meta: ['reason' => $reason, 'type' => $hold->subject_type], business: false);
    }
}
