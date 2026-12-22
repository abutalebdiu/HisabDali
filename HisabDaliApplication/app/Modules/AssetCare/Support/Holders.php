<?php

namespace App\Modules\AssetCare\Support;

use App\Models\Asset;
use App\Models\Membership;
use App\Modules\AssetCare\Models\AssetAssignment;
use App\Modules\Hr\Models\Employee;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M33.04 The only writer of asset_assignments: give an asset into somebody's
 * care, take it back, or hand it over from one to the next in one step.
 *
 *  - One person at a time; the row of the asset is held while it is
 *    checked, and the database has a unique index for it.
 *  - Times go forward: a new one never begins before the last one ended.
 *  - A vehicle somebody drives today (M37.03) is given to another person
 *    only after the page has said who drives it.
 *
 * Added by hand (batch 21).
 */
final class Holders
{
    /**
     * Give it, or hand it over when somebody has it.
     *
     * @param  array{person: string, at: Carbon, current: ?string, state: ?string, value: ?float, note: ?string, duty_seen: bool}  $data
     *   person: "party:<id>" or "member:<id>"; current: the open row the form was drawn with (null: with nobody)
     *
     * @throws AssetCareException asset_type_holder, asset_closed, changed, same_person, person, gone, too_early, too_late, overlap, duty, and those of Readings
     */
    public static function give(Asset $asset, array $data, string $userId): AssetAssignment
    {
        return DB::transaction(function () use ($asset, $data, $userId) {
            $asset = Readings::lock($asset);

            if (! AssetCareSettings::takesHolder($asset)) {
                throw new AssetCareException('asset_type_holder', [], 'asset_id');
            }
            if (! $asset->isActive()) {
                throw new AssetCareException('asset_closed', ['asset' => $asset->label()], 'asset_id');
            }

            $open = self::rows($asset)->open()->with(['party', 'membership'])->first();

            if (($open === null ? null : (string) $open->getKey()) !== ($data['current'] ?? null)) {
                throw new AssetCareException($open === null ? 'changed_free' : 'changed', ['name' => $open?->personName()], 'person');
            }

            [$partyId, $memberId, $name] = self::person((string) $asset->business_id, $data['person']);

            if ($open !== null && $open->party_id === $partyId && $open->membership_id === $memberId) {
                throw new AssetCareException('same_person', ['name' => $name], 'person');
            }

            $at = $data['at']->copy()->utc()->startOfMinute();
            // Handing over happens now or before; only a free asset can be given from tomorrow on.
            $latest = $open !== null ? now()->addMinutes(5) : now()->addHours((int) AssetCareSettings::get('give_ahead_hours'));

            if ($at->gt($latest)) {
                throw new AssetCareException($open !== null ? 'not_ahead' : 'too_late', ['hours' => Display::number((int) AssetCareSettings::get('give_ahead_hours'))], 'at');
            }

            self::notBefore($at, $open?->from_at, 'before_given');
            // One given from tomorrow on and taken back before (from = to) was with nobody.
            $lastEnd = self::rows($asset)->whereNotNull('to_at')->whereColumn('to_at', '>', 'from_at')->max('to_at');
            self::notBefore($at, $lastEnd === null ? null : Carbon::parse($lastEnd, 'UTC'), 'overlap');
            $drivers = self::drivers($asset);

            if ($drivers !== [] && ! $data['duty_seen'] && ! array_key_exists((string) $partyId, $drivers)) {
                throw new AssetCareException('duty', ['asset' => $asset->label(), 'names' => implode(', ', $drivers)], 'duty_seen');
            }

            $kind = self::kindOf($asset);
            $value = $kind === null ? null : $data['value'];
            self::read($asset, $kind, $value, $at, $userId);

            if ($open !== null) {
                self::end($open, $at, 'handed_over', $data['state'], $value, null, $userId);
            }

            $row = new AssetAssignment;
            $row->forceFill([
                'business_id' => $asset->business_id, 'asset_id' => $asset->getKey(), 'party_id' => $partyId, 'membership_id' => $memberId, 'from_at' => $at, 'state_given' => $data['state'],
                'run_kind' => $value === null ? null : $kind, 'value_given' => $value, 'note_given' => $data['note'], 'given_by' => $userId,
            ])->save();
            $row->setRelation('asset', $asset);
            Audit::record('core.asset.holder.'.($open === null ? 'given' : 'handed_over'), $row, summary: __('asset_care.audit.'.($open === null ? 'given' : 'handed_over'), ['asset' => $asset->label(), 'name' => $name, 'from' => $open?->personName()], 'bn'),
                business: (string) $asset->business_id);

            return $row;
        });
    }

    /**
     * @param  array{at: Carbon, state: ?string, value: ?float, note: ?string}  $data
     *
     * @throws AssetCareException back_already, not_ahead, before_given, and those of Readings
     */
    public static function takeBack(AssetAssignment $assignment, array $data, string $userId): AssetAssignment
    {
        return DB::transaction(function () use ($assignment, $data, $userId) {
            $asset = Readings::lock($assignment->asset);
            $row = AssetAssignment::withoutGlobalScope('business')->whereKey($assignment->getKey())->with(['party', 'membership'])->lockForUpdate()->firstOrFail();

            if (! $row->isOpen()) {
                throw new AssetCareException('back_already', [], 'at');
            }

            $at = $data['at']->copy()->utc()->startOfMinute();

            // Given from tomorrow on and taken back today: it was never with them.
            if ($row->from_at->isFuture() && $at->lt($row->from_at)) {
                $at = $row->from_at->copy();
            } elseif ($at->gt(now()->addMinutes(5))) {
                throw new AssetCareException('not_ahead', [], 'at');
            }

            self::notBefore($at, $row->from_at, 'before_given');
            $kind = self::kindOf($asset);
            $value = $kind === null ? null : $data['value'];
            self::read($asset, $kind, $value, $at, $userId);
            self::end($row, $at, 'back', $data['state'], $value, $data['note'], $userId);
            $row->setRelation('asset', $asset);
            Audit::record('core.asset.holder.back', $row, summary: __('asset_care.audit.back', ['asset' => $asset->label(), 'name' => $row->personName()], 'bn'), business: (string) $row->business_id);

            return $assignment->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** The asset is sold, retired or put away: nobody has it any more. Inside AssetRegister's transaction, which holds the asset. */
    public static function assetClosed(Asset $asset): void
    {
        $row = self::rows($asset)->open()->with(['party', 'membership'])->lockForUpdate()->first();

        if ($row !== null) {
            self::end($row, now()->startOfMinute()->max($row->from_at), 'closed', null, null, null, auth()->id());
            $row->setRelation('asset', $asset);
            Audit::record('core.asset.holder.back', $row, summary: __('asset_care.audit.back', ['asset' => $asset->label(), 'name' => $row->personName()], 'bn'), meta: ['reason' => $asset->status], business: (string) $row->business_id);
        }
    }

    public static function current(Asset $asset): ?AssetAssignment
    {
        return self::rows($asset)->open()->with(['party', 'membership'])->first();
    }

    /**
     * What somebody has now, by their party and (an employee's) login: for
     * the page of an employee who leaves or a party that is closed.
     *
     * @return Collection<int, AssetAssignment>
     */
    public static function heldBy(string $businessId, ?string $partyId, ?string $membershipId): Collection
    {
        return self::ofPerson($businessId, $partyId, $membershipId)->open()->with('asset')->orderBy('from_at')->get();
    }

    /** @return Builder<AssetAssignment> */
    public static function ofPerson(string $businessId, ?string $partyId, ?string $membershipId): Builder
    {
        return AssetAssignment::withoutGlobalScope('business')->where('asset_assignments.business_id', $businessId)
            ->where(fn (Builder $q) => $q->where('party_id', $partyId ?? '00000000-0000-0000-0000-000000000000')->orWhere('membership_id', $membershipId ?? '00000000-0000-0000-0000-000000000000'));
    }

    /**
     * Who an asset can be given to, in groups. An employee with a login is
     * there once, as the employee.
     *
     * @return array<string, array<string, string>> group => ["party:<id>" => name]
     */
    public static function people(string $businessId): array
    {
        $most = (int) AssetCareSettings::get('people_max');
        $employees = Employee::withoutGlobalScope('business')->where('business_id', $businessId)->with('party')->get();
        $working = $employees->reject(fn (Employee $e) => $e->isLeft());
        $party = fn (?string $role, array $without) => Party::withoutGlobalScope('business')->where('business_id', $businessId)->where('status', Party::ACTIVE)->whereNotIn('id', $without)
            ->when($role, fn (Builder $q) => $q->whereHas('roles', fn (Builder $r) => $r->where('role_key', $role)))->orderBy('name')->limit($most)->get(['id', 'name', 'mobile']);
        $label = fn (Party $p) => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '');
        // Those who left are offered by nobody.
        $seen = $employees->pluck('party_id')->map(fn ($id) => (string) $id)->all();
        $out = ['employees' => $working->sortBy(fn (Employee $e) => $e->displayName())->mapWithKeys(fn (Employee $e) => ['party:'.$e->party_id => $e->displayName().' ('.$e->number.')'])->all()];

        foreach (['drivers' => 'driver', 'workers' => 'worker', 'others' => null] as $group => $role) {
            $rows = $party($role, $seen);
            $out[$group] = $rows->mapWithKeys(fn (Party $p) => ['party:'.$p->getKey() => $label($p)])->all();
            $seen = [...$seen, ...$rows->modelKeys()];
        }

        $out['members'] = Membership::withoutGlobalScope('business')->where('business_id', $businessId)->where('status', Membership::ACTIVE)
            ->whereNotIn('id', $employees->pluck('membership_id')->filter()->all())->orderBy('name')->limit($most)->get(['id', 'name'])
            ->mapWithKeys(fn (Membership $m) => ['member:'.$m->getKey() => $m->name])->all();

        return array_filter($out);
    }

    /**
     * Which of these rows are with somebody who is not here any more: left
     * the job, closed as a party, or removed from the business.
     *
     * @param  iterable<AssetAssignment>  $rows  with party and membership loaded
     * @return array<string, true> row id => true
     */
    public static function gone(iterable $rows): array
    {
        $rows = collect($rows);
        $left = Employee::withoutGlobalScope('business')->whereIn('party_id', $rows->pluck('party_id')->filter()->unique()->all())->where('state', Employee::LEFT)->pluck('party_id')->flip();
        $out = [];

        foreach ($rows as $row) {
            if ($row->party_id !== null ? ($left->has($row->party_id) || $row->party?->isArchived()) : $row->membership?->status !== Membership::ACTIVE) {
                $out[(string) $row->getKey()] = true;
            }
        }

        return $out;
    }

    /** Who drives this vehicle today (M37.03): party id => name. Nobody while that module is not there. @return array<string, string> */
    public static function drivers(Asset $asset): array
    {
        $duties = 'App\\Modules\\Drivers\\Support\\Duties';

        if ($asset->asset_type !== 'vehicle' || ! class_exists($duties)) {
            return [];
        }

        $rows = $duties::on((string) $asset->business_id, AssetCareSettings::today())->where('asset_id', $asset->getKey());

        if ($rows->isEmpty()) {
            return [];
        }

        $parties = DB::table('drivers')->whereIn('id', $rows->pluck('driver_id')->unique()->all())->pluck('party_id');

        return Party::withoutGlobalScope('business')->whereIn('id', $parties)->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => (string) $name])->all();
    }

    /** What the meter of an asset counts: what was written last, else what its type usually has. */
    public static function kindOf(Asset $asset): ?string
    {
        $meters = Readings::of($asset);
        $usual = AssetCareSettings::meterOf($asset);

        return $usual !== null && isset($meters[$usual]) ? $usual : (array_key_first($meters) ?? $usual);
    }

    // ------------------------------------------------------------------ steps

    /** @return array{0: ?string, 1: ?string, 2: string} party id, membership id, name */
    private static function person(string $businessId, string $key): array
    {
        [$kind, $id] = [...explode(':', $key, 2), ''];

        if ($kind === 'party') {
            $party = Party::withoutGlobalScope('business')->where('business_id', $businessId)->whereKey($id)->first() ?? throw new AssetCareException('person', [], 'person');
            $left = Employee::withoutGlobalScope('business')->where('party_id', $party->getKey())->where('state', Employee::LEFT)->exists();

            if ($party->isArchived() || $left) {
                throw new AssetCareException('gone', ['name' => $party->name], 'person');
            }

            return [(string) $party->getKey(), null, (string) $party->name];
        }

        $member = Membership::withoutGlobalScope('business')->where('business_id', $businessId)->whereKey($id)->where('status', Membership::ACTIVE)->first() ?? throw new AssetCareException('person', [], 'person');

        return [null, (string) $member->getKey(), (string) $member->name];
    }

    private static function end(AssetAssignment $row, Carbon $at, string $how, ?string $state, ?float $value, ?string $note, ?string $userId): void
    {
        $row->forceFill([
            'to_at' => $at, 'ended_by' => $how, 'state_back' => $state, 'value_back' => $value, 'run_kind' => $row->run_kind ?? ($value === null ? null : self::kindOf($row->asset)), 'note_back' => $note, 'taken_by' => $userId,
        ])->save();
    }

    private static function read(Asset $asset, ?string $kind, ?float $value, Carbon $at, string $userId): void
    {
        if ($kind !== null && $value !== null) {
            Readings::write($asset, $kind, min($at->copy()->timezone('Asia/Dhaka')->toDateString(), AssetCareSettings::today()), $value, $userId, 'holder');
        }
    }

    private static function notBefore(Carbon $at, ?Carbon $other, string $reason): void
    {
        if ($other !== null && $at->lt($other->copy()->startOfMinute())) {
            throw new AssetCareException($reason, ['time' => self::time($other)], 'at');
        }
    }

    /** "২২-১২-২০২৬ ১০:৩০" in Dhaka. */
    public static function time(?\DateTimeInterface $at): string
    {
        return $at === null ? '' : Display::digits(Carbon::instance($at)->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
    }

    /** @return Builder<AssetAssignment> */
    private static function rows(Asset $asset): Builder
    {
        return AssetAssignment::withoutGlobalScope('business')->where('asset_id', $asset->getKey());
    }
}
