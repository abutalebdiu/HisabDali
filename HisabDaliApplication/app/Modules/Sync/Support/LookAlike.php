<?php

namespace App\Modules\Sync\Support;

use App\Models\Activity;
use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Support\Access\Permissions;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M25.03 Look-alike entries, the human duplicate (BR-M25.03-04..06,
 * FR-M25.03-08..10). Added by hand. Nothing is ever refused, merged or
 * reversed by this class: a look-alike is saved and flagged
 * `possible_duplicate`; a person clears the flag ("দুটোই ঠিক আছে", audited)
 * or reverses the entry through its own feature.
 *
 *     // after a save (SyncInbox does this for every create from a phone; web
 *     // forms call it after Vouchers::create — SHARED CHANGES):
 *     $twin = LookAlike::check($voucher);          // the older look-alike, or null; the flag is set
 *
 *     // before a web save, to show MSG-M25.03-01 (the person may still save):
 *     $hint = LookAlike::warning($business, 'voucher', ['voucher_type' => 'expense', 'party_id' => $id,
 *                 'total_paisa' => 150000, 'voucher_date' => '2026-12-16'], auth()->id());
 *
 *     LookAlike::clear($voucher, $user);           // "দুটোই ঠিক আছে"
 *
 * Rule (BR-M25.03-04 [PROPOSED, OI-67]): same business and type (voucher
 * type; activity type), same party (not empty) — or for voucher types
 * without a party (no_party_types) the same payment accounts — or for an
 * activity the same crop cycle; same total (or quantity); same date; and
 * either made by different people or made within duplicate_window_minutes
 * (10) by the same person. Two sales without a party are never look-alikes
 * (BR-M25.03-05); reversed entries are not compared. A party is a
 * look-alike when another active party of the business has the same mobile
 * number (FR-M25.03-08, M07.01).
 */
final class LookAlike
{
    public const FLAG = 'possible_duplicate';

    /** Kinds of record this check knows, by the subject name the page and the API use. */
    public const KINDS = ['voucher' => Voucher::class, 'activity' => Activity::class, 'party' => Party::class];

    /** Flag $record when it has an older look-alike; returns that look-alike. */
    public static function check(Model $record, ?string $userId = null): ?Model
    {
        $kind = self::kindOf($record);
        if ($kind === null || in_array(self::FLAG, self::flags($record), true)) {
            return null;
        }

        $twin = self::find($record);
        if ($twin === null) {
            return null;
        }

        self::writeFlags($record, [...self::flags($record), self::FLAG]);

        Audit::record('core.sync.duplicate.flagged', $record,
            summary: __('sync_conflicts.audit.flagged', ['kind' => __('sync_conflicts.kinds.'.$kind, [], 'bn')], 'bn'),
            meta: ['lookalike_id' => (string) $twin->getKey(), 'kind' => $kind],
            business: (string) $record->getAttribute('business_id'));

        return $twin;
    }

    /** The older look-alike of a saved record, or null. */
    public static function find(Model $record): ?Model
    {
        return match (self::kindOf($record)) {
            'voucher' => self::voucherTwins($record)->first(),
            'activity' => self::activityTwins($record)->first(),
            'party' => self::partyTwin($record),
            default => null,
        };
    }

    /**
     * Before a web save: is there already an entry like this one? For
     * MSG-M25.03-01 (FR-M25.03-10); the person may still save.
     *
     * @param  array<string, mixed>  $values  voucher: voucher_type, party_id, total_paisa, voucher_date (and payment_account_ids
     *                                        for types without a party); activity: activity_type, operation_id, party_id, qty,
     *                                        cost_paisa, done_on; party: mobile
     * @return array{id: string, summary: string, user: ?string, time: ?string}|null
     */
    public static function warning(Business $b, string $kind, array $values, ?string $userId = null): ?array
    {
        $class = self::KINDS[$kind] ?? null;
        if ($class === null) {
            return null;
        }

        /** @var Model $probe */
        $probe = new $class;
        $probe->forceFill(array_intersect_key($values, array_flip(['voucher_type', 'party_id', 'total_paisa', 'voucher_date', 'activity_type',
            'operation_id', 'qty', 'cost_paisa', 'done_on', 'mobile'])) + [
                'business_id' => $b->getKey(),
                'created_by' => $userId,
                'created_at' => now(),
                'status' => $kind === 'voucher' ? Voucher::POSTED : ($kind === 'activity' ? 'done' : 'active'),
            ]);
        if (isset($values['payment_account_ids'])) {
            $probe->setAttribute('_payment_account_ids', array_values((array) $values['payment_account_ids']));
        }

        $twin = self::find($probe);

        return $twin ? self::describe($twin) : null;
    }

    /** "দুটোই ঠিক আছে": remove the flag and write core.sync.duplicate.cleared (FR-M25.03-09). */
    public static function clear(Model $record, User $user): bool
    {
        $flags = self::flags($record);
        if (! in_array(self::FLAG, $flags, true)) {
            return false;
        }

        DB::transaction(function () use ($record, $flags, $user) {
            self::writeFlags($record, array_values(array_diff($flags, [self::FLAG])));

            Audit::record('core.sync.duplicate.cleared', $record,
                summary: __('sync_conflicts.audit.cleared', ['kind' => __('sync_conflicts.kinds.'.self::kindOf($record), [], 'bn')], 'bn'),
                changes: ['flags' => [$flags, array_values(array_diff($flags, [self::FLAG]))]],
                meta: ['cleared_by' => $user->getKey()],
                business: (string) $record->getAttribute('business_id'),
                actor: $user);
        });

        return true;
    }

    /** Key needed to clear the flag: the create key of the record's type (FR-M25.03-09); null = only the Owner. */
    public static function clearKey(Model $record): ?string
    {
        $kind = self::kindOf($record);

        if ($kind === 'voucher') {
            $view = class_exists(\App\Modules\Vouchers\Support\VoucherSettings::class)
                ? (((array) \App\Modules\Vouchers\Support\VoucherSettings::get('view_keys'))[$record->voucher_type] ?? null) : null;
            $key = is_string($view) ? preg_replace('/\.view$/', '.create', $view) : null;

            return $key && Permissions::exists($key) ? $key : null;
        }

        $key = ((array) SyncQueueSettings::get('clear_keys'))[$kind] ?? null;

        return is_string($key) && Permissions::exists($key) ? $key : null;
    }

    /** Records of this business that carry the flag, newest first. @return Collection<int, Model> */
    public static function flagged(Business $b, int $limit = 100): Collection
    {
        $out = collect();

        foreach (self::KINDS as $kind => $class) {
            $table = (new $class)->getTable();
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'flags')) {
                continue;
            }

            $out = $out->concat($class::withoutGlobalScopes()->where('business_id', $b->getKey())
                ->whereJsonContains('flags', self::FLAG)->latest('created_at')->limit($limit)->get());
        }

        return $out->sortByDesc(fn (Model $m) => $m->created_at)->take($limit)->values();
    }

    /** voucher | activity | party, or null for any other record. */
    public static function kindOf(Model $record): ?string
    {
        foreach (self::KINDS as $kind => $class) {
            if ($record instanceof $class) {
                return $kind;
            }
        }

        return null;
    }

    /** One record of a kind in a business, or null. */
    public static function subject(Business $b, string $kind, string $id): ?Model
    {
        $class = self::KINDS[$kind] ?? null;

        return $class ? $class::withoutGlobalScopes()->where('business_id', $b->getKey())->whereKey($id)->first() : null;
    }

    /** Who made a record and when, with a short summary, for MSG-M25.03-01 and -02. @return array{id: string, summary: string, user: ?string, time: ?string} */
    public static function describe(Model $record): array
    {
        $user = $record->getAttribute('created_by') ? User::query()->whereKey($record->getAttribute('created_by'))->value('name') : null;
        $summary = match (self::kindOf($record)) {
            'voucher' => trim(($record->number ?? '').' · '.\App\Support\Display::money(((int) $record->total_paisa) / 100)),
            'activity' => trim(($record->activity_type ?? '').' · '.($record->done_on ? \App\Support\Display::date($record->done_on) : '')),
            'party' => (string) ($record->name ?? ''),
            default => '',
        };

        return [
            'id' => (string) $record->getKey(),
            'summary' => $summary,
            'user' => $user,
            'time' => $record->created_at ? \App\Support\Display::digits($record->created_at->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : null,
        ];
    }

    /** @return list<string> */
    public static function flags(Model $record): array
    {
        $flags = $record->getAttribute('flags');
        if (is_string($flags)) {
            $flags = json_decode($flags, true);
        }

        return array_values(array_filter((array) $flags, 'is_string'));
    }

    private static function voucherTwins(Model $v): Builder
    {
        $q = Voucher::withoutGlobalScopes()
            ->where('business_id', $v->business_id)
            ->where('voucher_type', $v->voucher_type)
            ->whereDate('voucher_date', CarbonImmutable::parse($v->voucher_date)->toDateString())
            ->where('total_paisa', (int) $v->total_paisa)
            ->where('status', Voucher::POSTED)
            ->when($v->exists, fn (Builder $q) => $q->whereKeyNot($v->getKey()))
            ->orderBy('created_at')
            ->limit((int) SyncQueueSettings::get('lookalike_scan_max'));

        if (filled($v->party_id)) {
            $q->where('party_id', $v->party_id);
        } elseif (in_array($v->voucher_type, (array) SyncQueueSettings::get('no_party_types'), true)) {
            $mine = self::paymentAccounts($v);
            if ($mine === []) {
                return $q->whereRaw('1 = 0');
            }

            $ids = $q->pluck('id')->all();
            $match = array_values(array_filter($ids, fn ($id) => self::paymentAccountsOf((string) $id) === $mine));
            $q = Voucher::withoutGlobalScopes()->whereIn('id', $match)->orderBy('created_at');
        } else {
            return $q->whereRaw('1 = 0'); // two entries without a party are not look-alikes (BR-M25.03-05)
        }

        return self::byPeople($q, $v);
    }

    private static function activityTwins(Model $a): Builder
    {
        $q = Activity::withoutGlobalScopes()
            ->where('business_id', $a->business_id)
            ->where('activity_type', $a->activity_type)
            ->whereDate('done_on', CarbonImmutable::parse($a->done_on)->toDateString())
            ->where('status', 'done')
            ->when($a->exists, fn (Builder $q) => $q->whereKeyNot($a->getKey()))
            ->orderBy('created_at')
            ->limit((int) SyncQueueSettings::get('lookalike_scan_max'));

        if (filled($a->operation_id)) {
            $q->where('operation_id', $a->operation_id);
        } elseif (filled($a->party_id)) {
            $q->where('party_id', $a->party_id);
        } else {
            return $q->whereRaw('1 = 0');
        }

        if ($a->cost_paisa !== null) {
            $q->where('cost_paisa', (int) $a->cost_paisa);
        } elseif ($a->qty !== null) {
            $q->where('qty', $a->qty);
        } else {
            return $q->whereRaw('1 = 0');
        }

        return self::byPeople($q, $a);
    }

    private static function partyTwin(Model $p): ?Model
    {
        if (blank($p->mobile)) {
            return null;
        }

        return Party::withoutGlobalScopes()
            ->where('business_id', $p->business_id)
            ->where('mobile', $p->mobile)
            ->where('status', 'active')
            ->when($p->exists, fn (Builder $q) => $q->whereKeyNot($p->getKey()))
            ->orderBy('created_at')
            ->first();
    }

    /** Made by someone else, or by the same person within the window (BR-M25.03-04). */
    private static function byPeople(Builder $q, Model $record): Builder
    {
        $by = $record->getAttribute('created_by');
        $at = CarbonImmutable::parse($record->created_at ?? now());
        $minutes = max(0, (int) SyncQueueSettings::get('duplicate_window_minutes'));

        return $q->where(function (Builder $w) use ($by, $at, $minutes) {
            if ($by === null) {
                $w->whereNotNull('created_by');
            } else {
                $w->where('created_by', '!=', $by)->orWhereNull('created_by');
            }

            $w->orWhereBetween('created_at', [$at->subMinutes($minutes), $at->addMinutes($minutes)]);
        });
    }

    /** @return list<string> sorted payment account ids of a voucher */
    private static function paymentAccounts(Model $v): array
    {
        $given = $v->getAttribute('_payment_account_ids');
        if (is_array($given)) {
            $ids = array_map('strval', $given);
            sort($ids);

            return array_values(array_unique($ids));
        }

        return $v->exists ? self::paymentAccountsOf((string) $v->getKey()) : [];
    }

    /** @return list<string> */
    private static function paymentAccountsOf(string $voucherId): array
    {
        $ids = DB::table('voucher_lines')->where('voucher_id', $voucherId)
            ->where(fn ($q) => $q->where('line_kind', 'payment')->orWhereNotNull('paid_from_account_id'))
            ->get(['account_id', 'paid_from_account_id'])
            ->flatMap(fn ($l) => array_filter([$l->account_id, $l->paid_from_account_id]))
            ->map(fn ($id) => (string) $id)->unique()->sort()->values()->all();

        return $ids;
    }

    /** Write the flags straight to the row: no events, so no new version and no audit "updated". */
    private static function writeFlags(Model $record, array $flags): void
    {
        $flags = array_values(array_unique($flags));
        $record->getConnection()->table($record->getTable())->where($record->getKeyName(), $record->getKey())
            ->update(['flags' => json_encode($flags)]);
        $record->setAttribute('flags', $flags);
        $record->syncOriginalAttribute('flags');
    }
}
