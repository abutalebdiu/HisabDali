<?php

namespace App\Modules\FreeTime\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\FreeTime\Models\FreeTime;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M47.01 The only writer of free_times (Clocks writes through it).
 *
 * For the other parts of M47:
 *  - unbilled() are the hours that may come on an invoice: billable, on none
 *    yet, and with the setting approve_first only the approved ones.
 *  - billed($ids, $invoiceId) ties them to an invoice, billed($ids, null)
 *    lets them go again. Call it inside the transaction of the invoice.
 *  - lines() makes them into lines for Invoices::draft().
 *  - approved() are the approved minutes of one person of the team in some
 *    days, his own as a member with a login among them.
 *
 * Approved hours and hours on an invoice are not changed. Whose hours they
 * are is private: without service.freelance.time.manage a person sees only
 * his or her own. Added by hand (batch 29).
 */
final class Time
{
    public const MANAGE = 'service.freelance.time.manage';

    /** @return Collection<int, FreeTime> */
    public static function unbilled(FreeProject $project, ?string $until = null): Collection
    {
        return self::unbilledQuery(Business::query()->findOrFail($project->business_id))->where('project_id', $project->getKey())
            ->when($until, fn ($q) => $q->where('on_day', '<=', $until))->orderBy('on_day')->orderBy('created_at')->orderBy('id')->get();
    }

    /** The same for the whole business, for lists. */
    public static function unbilledQuery(Business $business): Builder
    {
        return FreeTime::query()->withoutGlobalScope('business')->where('free_times.business_id', $business->getKey())->where('billable', true)->whereNull('invoice_id')
            ->when(FreeSettings::of($business)['approve_first'], fn ($q) => $q->approved());
    }

    /**
     * Tie to an invoice, or let go with null.
     *
     * @param  list<string>  $ids
     *
     * @throws FreeException billed_already
     */
    public static function billed(array $ids, ?string $invoiceId): void
    {
        if ($ids === []) {
            return;
        }

        DB::transaction(function () use ($ids, $invoiceId) {
            $rows = FreeTime::query()->withoutGlobalScope('business')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

            if ($invoiceId !== null && ($taken = $rows->first(fn (FreeTime $t) => $t->invoice_id !== null && $t->invoice_id !== $invoiceId)) !== null) {
                throw new FreeException('billed_already', ['what' => Display::date($taken->on_day).', '.$taken->long()]);
            }

            FreeTime::query()->withoutGlobalScope('business')->whereIn('id', $rows->modelKeys())->update(['invoice_id' => $invoiceId, 'updated_at' => now()]);
        });
    }

    /**
     * Lines for Invoices::draft(), in the language of the paper: one for each day, or all in one. Each day is rounded up by the setting
     * round_minutes; the quantity is in hours with 2 places. No price of an hour agreed: price 0, to be typed.
     *
     * @param  iterable<FreeTime>  $rows
     * @return list<array<string, mixed>>
     */
    public static function lines(FreeProject $project, iterable $rows, bool $oneLine = false, ?string $lang = null): array
    {
        $step = (int) FreeSettings::of(Business::query()->findOrFail($project->business_id))['round_minutes'];
        $days = collect($rows)->groupBy(fn (FreeTime $t) => $t->on_day->toDateString())->sortKeys();
        $was = app()->getLocale();
        $lang !== null && app()->setLocale($lang);

        try {
            $lines = $days->map(fn (Collection $day, string $date) => [
                'words' => mb_substr(Display::date(CarbonImmutable::parse($date)).': '.($day->pluck('words')->filter()->unique()->implode('; ') ?: $project->name), 0, 250),
                'minutes' => Minutes::up((int) $day->sum('minutes'), $step), 'price_minor' => (int) $project->hour_minor, 'source' => 'time', 'source_ids' => $day->map(fn (FreeTime $t) => (string) $t->getKey())->values()->all(),
            ])->values();

            if ($oneLine && $lines->count() > 1) {
                $lines = collect([['words' => mb_substr($project->name.': '.Display::date(CarbonImmutable::parse($days->keys()->first())).' – '.Display::date(CarbonImmutable::parse($days->keys()->last())), 0, 250), 'minutes' => $lines->sum('minutes'), 'price_minor' => (int) $project->hour_minor,
                    'source' => 'time', 'source_ids' => $lines->pluck('source_ids')->flatten()->all()]]);
            }

            return $lines->map(fn (array $l) => ['words' => $l['words'], 'qty' => Minutes::hours($l['minutes'])] + $l)->map(fn (array $l) => array_diff_key($l, ['minutes' => 1]))->all();
        } finally {
            app()->setLocale($was);
        }
    }

    /** Approved minutes of a person of the team (a party of M10; his own hours as a member count when FreeTeam ties him to a login) on a project, both days included. */
    public static function approved(FreeProject $project, string $partyId, string $from, string $until): int
    {
        return (int) self::ofParty((string) $project->business_id, $partyId)->approved()->where('project_id', $project->getKey())->whereBetween('on_day', [$from, $until])->sum('minutes');
    }

    /** All hours of a person of the team. */
    public static function ofParty(string $businessId, string $partyId): Builder
    {
        $member = self::memberOf($partyId);

        return FreeTime::query()->withoutGlobalScope('business')->where('free_times.business_id', $businessId)->where(fn ($q) => $q->where('party_id', $partyId)->when($member, fn ($m) => $m->orWhere('membership_id', $member)));
    }

    /** The member a person of the team is, or null. */
    public static function memberOf(string $partyId): ?string
    {
        return FreeTeamPerson::query()->withoutGlobalScope('business')->where('party_id', $partyId)->value('membership_id');
    }

    /**
     * Hours typed by hand, or written from the clock.
     *
     * @param  array<string, mixed>  $data  project_id is $project; on_day, minutes, words, billable, membership_id or party_id (whose), started_at, stopped_at, form_key
     *
     * @throws FreeException over, member, minutes, day_late, day_early, day_full
     */
    public static function add(FreeProject $project, array $data, string $userId): FreeTime
    {
        return DB::transaction(function () use ($project, $data, $userId) {
            $row = Projects::lock($project);

            if (filled($data['form_key'] ?? null) && ($old = FreeTime::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('form_key', $data['form_key'])->first()) !== null) {
                return $old;
            }

            self::open($row);
            [$who, $name] = self::person((string) $row->business_id, $data);
            self::check((int) $data['minutes'], (string) $data['on_day'], $who);
            $time = (new FreeTime)->forceFill($who + [
                'business_id' => $row->business_id, 'project_id' => $row->getKey(), 'person_name' => $name, 'on_day' => $data['on_day'], 'minutes' => (int) $data['minutes'], 'words' => filled($data['words'] ?? null) ? $data['words'] : null,
                'billable' => (bool) ($data['billable'] ?? true), 'started_at' => $data['started_at'] ?? null, 'stopped_at' => $data['stopped_at'] ?? null, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId,
            ]);
            $time->save();

            return $time;
        });
    }

    /**
     * @param  array<string, mixed>  $data  on_day, minutes, words, billable; project (FreeProject) to move it to another one
     *
     * @throws FreeException over, time_fixed, minutes, day_late, day_early, day_full
     */
    public static function change(FreeTime $time, array $data): FreeTime
    {
        return DB::transaction(function () use ($time, $data) {
            $project = Projects::lock($data['project'] ?? $time->project);
            self::open($project);
            $row = self::free($time);
            self::check((int) $data['minutes'], (string) $data['on_day'], ['membership_id' => $row->membership_id, 'party_id' => $row->party_id], (string) $row->getKey());
            $before = self::facts($row);
            $row->forceFill(['project_id' => $project->getKey(), 'on_day' => $data['on_day'], 'minutes' => (int) $data['minutes'], 'words' => filled($data['words'] ?? null) ? $data['words'] : null, 'billable' => (bool) ($data['billable'] ?? false)])->save();
            $before !== self::facts($row) && self::log('time_changed', $project, $row, $before, self::facts($row));

            return $row;
        });
    }

    /** @throws FreeException time_fixed */
    public static function remove(FreeTime $time): void
    {
        DB::transaction(function () use ($time) {
            $row = self::free($time);
            self::log('time_removed', $row->project, $row, self::facts($row), []);
            $row->delete();
        });
    }

    /**
     * Approve hours, or take the approval back. Hours on an invoice, and hours the team was paid by, keep theirs.
     *
     * @param  iterable<FreeTime>  $times
     * @return int how many changed
     *
     * @throws FreeException time_billed, time_paid
     */
    public static function approve(iterable $times, bool $approve, string $userId): int
    {
        return DB::transaction(function () use ($times, $approve, $userId) {
            $ids = collect($times)->map(fn (FreeTime $t) => (string) $t->getKey())->all();
            // The projects first, as whoever writes what the team earned does.
            FreeProject::query()->withoutGlobalScope('business')->whereIn('id', FreeTime::query()->withoutGlobalScope('business')->whereIn('id', $ids)->select('project_id'))->orderBy('id')->lockForUpdate()->get();
            $rows = FreeTime::query()->withoutGlobalScope('business')->whereIn('id', $ids)->with('project')->orderBy('id')->lockForUpdate()->get()
                ->filter(fn (FreeTime $t) => $t->isApproved() !== $approve);

            if (! $approve && $rows->contains(fn (FreeTime $t) => $t->isBilled())) {
                throw new FreeException('time_billed', [], 'time', 'free_time');
            }

            FreeTime::query()->withoutGlobalScope('business')->whereIn('id', $rows->modelKeys())->update(['approved_at' => $approve ? now() : null, 'approved_by' => $approve ? $userId : null, 'updated_at' => now()]);
            $approve || self::notPaid($rows);

            foreach ($rows->groupBy('project_id') as $group) {
                Audit::record('service.freelance.time.'.($approve ? 'approved' : 'unapproved'), $group->first()->project, summary: __('free_time.audit.'.($approve ? 'approved' : 'unapproved'), ['name' => $group->first()->project->auditLabel(), 'count' => Display::number($group->count())], 'bn'), business: (string) $group->first()->business_id);
            }

            return $rows->count();
        });
    }

    /** What the team earned by the hour was worked out from approved minutes: so many have to stay. @param Collection<int, FreeTime> $rows @throws FreeException time_paid */
    private static function notPaid(Collection $rows): void
    {
        $people = FreeTeamPerson::query()->withoutGlobalScope('business')->where(fn ($q) => $q->whereIn('party_id', $rows->pluck('party_id')->filter()->unique())->orWhereIn('membership_id', $rows->pluck('membership_id')->filter()->unique()))->get();

        foreach ($people as $person) {
            foreach ($rows->unique('project_id') as $row) {
                $counted = (int) FreeTeamEarning::query()->withoutGlobalScope('business')->where('person_id', $person->getKey())->where('project_id', $row->project_id)->where('basis', FreeTeamEarning::HOURS)->standing()->sum('minutes');

                if ($counted > 0 && self::approved($row->project, (string) $person->party_id, '2000-01-01', '2100-12-31') < $counted) {
                    throw new FreeException('time_paid', [], 'time', 'free_time');
                }
            }
        }
    }

    /** May the signed in person (by membership) see these hours in full? */
    public static function mine(FreeTime $time, ?Membership $member): bool
    {
        return $member !== null && $time->membership_id !== null && (string) $time->membership_id === (string) $member->getKey();
    }

    /** @throws FreeException over */
    private static function open(FreeProject $row): void
    {
        $row->isOpen() ?: throw new FreeException('over', ['state' => $row->stateLabel()], 'project_id');
    }

    /** The row locked, when it may still change. @throws FreeException time_fixed */
    private static function free(FreeTime $time): FreeTime
    {
        $row = FreeTime::query()->withoutGlobalScope('business')->whereKey($time->getKey())->lockForUpdate()->first() ?? throw new FreeException('time_gone', [], 'time', 'free_time');

        return $row->isFree() ? $row : throw new FreeException('time_fixed', [], 'time', 'free_time');
    }

    /** @param array<string, mixed> $data @return array{0: array{membership_id: ?string, party_id: ?string}, 1: string} @throws FreeException person */
    private static function person(string $businessId, array $data): array
    {
        if (filled($data['party_id'] ?? null)) {
            $party = Str::isUuid($data['party_id']) ? Party::query()->withoutGlobalScope('business')->where('business_id', $businessId)->find($data['party_id']) : null;

            return $party === null ? throw new FreeException('person', [], 'person', 'free_time') : [['membership_id' => null, 'party_id' => (string) $party->getKey()], (string) $party->name];
        }

        $member = Str::isUuid($data['membership_id'] ?? '') ? Membership::query()->withoutGlobalScope('business')->where('business_id', $businessId)->find($data['membership_id']) : null;

        return $member === null ? throw new FreeException('person', [], 'person', 'free_time') : [['membership_id' => (string) $member->getKey(), 'party_id' => null], (string) $member->name];
    }

    /** @param array{membership_id: ?string, party_id: ?string} $who @throws FreeException */
    private static function check(int $minutes, string $day, array $who, ?string $but = null): void
    {
        // Batch 31: one person who writes on two projects at the same moment waits here, so a day cannot pass 24 hours.
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['free.time:'.($who['membership_id'] ?? $who['party_id'] ?? '')]);

        if ($minutes < 1 || $minutes > 1440) {
            throw new FreeException('minutes', [], 'hours', 'free_time');
        }

        if ($day > FreeSettings::today()) {
            throw new FreeException('day_late', [], 'on_day');
        }

        // One day has 24 hours, on all projects together.
        $column = $who['membership_id'] !== null ? 'membership_id' : 'party_id';
        $that = (int) FreeTime::query()->withoutGlobalScope('business')->where($column, $who[$column])->where('on_day', $day)->when($but, fn ($q) => $q->whereKeyNot($but))->sum('minutes');

        if ($that + $minutes > 1440) {
            throw new FreeException('day_full', ['there' => Minutes::show($that)], 'hours', 'free_time');
        }
    }

    /** @return array<string, mixed> */
    private static function facts(FreeTime $row): array
    {
        return ['project' => $row->project()->value('name'), 'on_day' => $row->on_day->toDateString(), 'minutes' => $row->minutes, 'billable' => $row->billable];
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after */
    private static function log(string $event, FreeProject $project, FreeTime $row, array $before, array $after): void
    {
        Audit::record('service.freelance.time.'.$event, $project, summary: __('free_time.audit.'.$event, ['name' => $project->auditLabel(), 'day' => Display::date($row->on_day)], 'bn'), changes: Audit::compare($before, $after), business: (string) $project->business_id);
    }
}
