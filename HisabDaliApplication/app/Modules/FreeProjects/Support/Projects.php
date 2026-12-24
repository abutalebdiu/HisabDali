<?php

namespace App\Modules\FreeProjects\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Operation;
use App\Modules\FreeProjects\Models\FreePriceChange;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Models\FreeProjectPerson;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Parties\Models\Party;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M47.01 The only writer of free_projects, free_project_people and
 * free_price_changes.
 *
 * For the other parts of M47: seen() are the projects the signed in member
 * may see (all, or with the setting own_projects those he or she works on;
 * the owner and whoever may change projects always all; without a person, a
 * job of the night, all); open() those of them that take new entries;
 * options() the same for a picker; mayUse() asks it of one; lock() gives the
 * row anew and locked: call it before you write. The state is the state of
 * the operation (type freelance_project).
 *
 * Added by hand (batch 29).
 */
final class Projects
{
    public const MANAGE = 'service.freelance.project.manage';

    /** The row anew and locked until the transaction ends. */
    public static function lock(FreeProject $project): FreeProject
    {
        return FreeProject::query()->withoutGlobalScope('business')->whereKey($project->getKey())->lockForUpdate()->firstOrFail();
    }

    public static function seen(Business $business): Builder
    {
        $query = FreeProject::query()->withoutGlobalScope('business')->where('free_projects.business_id', $business->getKey());

        return self::limited($business) ? $query->whereIn('free_projects.id', FreeProjectPerson::query()->withoutGlobalScope('business')->where('membership_id', CurrentBusiness::membership()?->getKey())->select('project_id')) : $query;
    }

    /** Is the signed in member one of those who see only their own projects? */
    public static function limited(Business $business): bool
    {
        $member = CurrentBusiness::membership();

        return $member !== null && (string) $member->business_id === (string) $business->getKey() && FreeSettings::of($business)['own_projects'] && ! $member->isOwner() && ! Access::allows(self::MANAGE);
    }

    /** For the pickers of other modules (Operation::options): who sees only the own projects does not meet the others there. @param Builder<Operation> $query */
    public static function operations(Builder $query, ?string $keep = null): Builder
    {
        $business = CurrentBusiness::get();
        $member = CurrentBusiness::membership();

        if ($business === null || $member === null || ! FreeSettings::of($business)['own_projects'] || $member->isOwner() || Access::allows(self::MANAGE)) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('operation_type', '!=', Operation::FREELANCE)->orWhereIn('id', self::seen($business)->select('free_projects.id'))->when($keep, fn (Builder $k) => $k->orWhere('id', $keep)));
    }

    /** May the signed in member see and use this project? Another business: never. Whether it takes entries is FreeProject::isOpen(). */
    public static function mayUse(FreeProject $project): bool
    {
        $business = CurrentBusiness::get();

        return $business !== null && (string) $project->business_id === (string) $business->getKey() && self::seen($business)->whereKey($project->getKey())->exists();
    }

    /** Projects that take new entries and may be seen, running ones first, with client and operation. @return Collection<int, FreeProject> */
    public static function open(Business $business): Collection
    {
        return self::seen($business)->inState(...FreeProject::OPEN)->with(['party', 'operation'])
            ->orderByRaw("case free_projects.state when 'active' then 0 when 'planned' then 1 when 'paused' then 2 else 3 end")->orderByDesc('free_projects.starts_on')->orderBy('free_projects.name')->get();
    }

    /** For a picker: id => "নতুন ওয়েবসাইট · Bright Pixel LLC". $keep stays in it although it was cancelled. @return array<string, string> */
    public static function options(Business $business, ?string $keep = null): array
    {
        $rows = self::open($business)->mapWithKeys(fn (FreeProject $p) => [(string) $p->getKey() => $p->label()])->all();

        if ($keep !== null && Str::isUuid($keep) && ! isset($rows[$keep]) && ($old = self::seen($business)->with('party')->find($keep)) !== null) {
            $rows[$keep] = $old->label().' ('.$old->stateLabel().')';
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $data  name, party_id (or client_name, client_mobile, same_person, and email, country, phone of a new one), kind, currency, price_minor, hour_minor, cap_minutes, source, source_words,
     *                                      starts_on, ends_on, notes, members (ids of memberships), people (ids of parties), started (bool), form_key
     *
     * @throws FreeException client, same_person, days, day_late, price, member
     */
    public static function create(Business $business, array $data, string $userId): FreeProject
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $business = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

            // The same form sent twice makes one project.
            if (filled($data['form_key'] ?? null) && ($old = FreeProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first()) !== null) {
                return $old->load(['operation', 'party']);
            }

            self::check($data);
            $party = Clients::find($business, $data);
            $operation = Operations::create($business, Operation::FREELANCE, ['title' => $data['name'], 'planned_start_on' => $data['starts_on'], 'planned_end_on' => $data['ends_on'] ?? null, 'party_id' => $party->getKey()], $userId);
            $project = (new FreeProject)->forceFill(self::columns($data) + [
                'id' => $operation->getKey(), 'operation_id' => $operation->getKey(), 'business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'state' => FreeProject::PLANNED, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId,
            ]);
            $project->save();
            self::people($project, $business, $data);
            $project->setRelation('operation', $operation)->setRelation('party', $party);
            Audit::record('service.freelance.project.created', $project, summary: __('free_projects.audit.created', ['name' => $project->auditLabel()], 'bn'), changes: Audit::compare([], self::facts($project)), business: $business);

            return ($data['started'] ?? false) ? self::move($project, FreeProject::ACTIVE, ['on' => $data['starts_on']], $userId) : $project;
        });
    }

    /**
     * As create(), without started and form_key. The price is changed by reprice() once it was agreed; the currency and the client
     * stay when an invoice, money or a milestone stands on it.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FreeException over, days, client_fixed, currency_fixed
     */
    public static function update(FreeProject $project, array $data, string $userId): FreeProject
    {
        return DB::transaction(function () use ($project, $data) {
            $row = self::lock($project)->load(['operation', 'party', 'people']);

            if (! $row->isOpen()) {
                throw new FreeException('over', ['state' => $row->stateLabel()]);
            }

            $business = Business::query()->findOrFail($row->business_id);
            // A price once agreed is changed on its own form, with a reason.
            $data = ['price_minor' => $row->price_minor ?? $data['price_minor'] ?? null, 'hour_minor' => $row->hour_minor ?? $data['hour_minor'] ?? null] + $data;
            self::check($data);
            $party = Clients::find($business, $data);
            $booked = self::isBooked($row);

            if ((string) $party->getKey() !== (string) $row->party_id && $booked) {
                throw new FreeException('client_fixed', ['name' => $row->party->name], 'party_id');
            }

            if ($data['currency'] !== $row->currency && ($booked || $row->milestones()->exists())) {
                throw new FreeException('currency_fixed', ['currency' => $row->currency], 'currency');
            }

            if ($data['kind'] !== $row->kind && $booked) {
                throw new FreeException('kind_fixed', [], 'kind');
            }

            $before = self::facts($row);
            $row->forceFill(self::columns($data) + ['party_id' => $party->getKey()])->save();
            $row->setRelation('party', $party);
            self::people($row, $business, $data);

            if ($row->state === FreeProject::PLANNED && $row->operation->planned_start_on?->toDateString() !== $data['starts_on']) {
                Operations::movePlannedStart($row->operation, $data['starts_on']);
            }

            $row->operation->forceFill(['title' => $row->name, 'party_id' => $party->getKey(), 'starts_on' => $data['starts_on'], 'planned_end_on' => $data['ends_on'] ?? null])->save();
            $changes = Audit::compare($before, self::facts($row->unsetRelation('people')));

            if ($changes !== []) {
                Audit::record('service.freelance.project.updated', $row, summary: __('free_projects.audit.updated', ['name' => $row->auditLabel()], 'bn'), changes: $changes, business: (string) $row->business_id);
            }

            return $row;
        });
    }

    /**
     * A price agreed anew. What stands on an invoice already is not touched.
     *
     * @param  array<string, mixed>  $data  minor, reason, on_day
     *
     * @throws FreeException over, reason, price
     */
    public static function reprice(FreeProject $project, array $data, string $userId): FreeProject
    {
        return DB::transaction(function () use ($project, $data, $userId) {
            $row = self::lock($project)->load('operation');

            if (! $row->isOpen()) {
                throw new FreeException('over', ['state' => $row->stateLabel()]);
            }

            $column = $row->kind === FreeProject::HOURLY ? 'hour_minor' : 'price_minor';
            [$old, $new, $reason] = [$row->{$column}, (int) $data['minor'], trim((string) ($data['reason'] ?? ''))];

            if ($old === $new) {
                return $row;
            }

            if ($new <= 0) {
                throw new FreeException('price', [], 'price');
            }

            if ($old !== null && mb_strlen($reason) < 3) {
                throw new FreeException('reason', [], 'reason');
            }

            $row->forceFill([$column => $new])->save();
            (new FreePriceChange)->forceFill(['business_id' => $row->business_id, 'project_id' => $row->getKey(), 'on_day' => $data['on_day'] ?? FreeSettings::today(), 'what' => $column === 'hour_minor' ? 'hour' : 'price', 'old_minor' => $old, 'new_minor' => $new, 'reason' => $reason === '' ? __('free_projects.first_price') : mb_substr($reason, 0, 250), 'created_by' => $userId])->save();
            Audit::record('service.freelance.project.price_changed', $row, summary: __('free_projects.audit.price_changed', ['name' => $row->auditLabel()], 'bn'), changes: Audit::compare(['price' => Fx::plain($old)], ['price' => Fx::plain($new)]), meta: ['currency' => $row->currency], business: (string) $row->business_id);

            return $row;
        });
    }

    /**
     * One step on, or back.
     *
     * @param  array<string, mixed>  $data  on (day, today when empty), reason (needed to cancel and to go back), sure (seen what is still open)
     *
     * @throws FreeException step, day_early, day_late, reason, still_open
     */
    public static function move(FreeProject $project, string $to, array $data, string $userId): FreeProject
    {
        return DB::transaction(function () use ($project, $to, $data) {
            $row = self::lock($project)->load(['operation', 'party']);
            $from = (string) $row->state;

            if ($from === $to) {
                return $row;
            }

            if (! StatusFlow::for('operation', Operation::FREELANCE)->allows($from, $to)) {
                throw new FreeException('step', ['from' => $row->stateLabel(), 'to' => __('free_projects.states.'.$to)]);
            }

            $today = FreeSettings::today();
            $on = filled($data['on'] ?? null) ? (string) $data['on'] : $today;
            $reason = trim((string) ($data['reason'] ?? ''));

            if ($on > $today) {
                throw new FreeException('day_late', [], 'on');
            }

            if ($to === FreeProject::COMPLETED && $on < $row->starts_on->toDateString()) {
                throw new FreeException('day_early', ['date' => Display::date(CarbonImmutable::parse($row->starts_on->toDateString()))], 'on');
            }

            if (self::needsReason($from, $to) && mb_strlen($reason) < 3) {
                throw new FreeException('reason', [], 'reason');
            }

            if ($to === FreeProject::CANCELLED && ! ($data['sure'] ?? false) && self::isBooked($row)) {
                throw new FreeException('still_open', [], 'sure');
            }

            Operations::transition($row->operation, $to, $to === FreeProject::CANCELLED ? max($on, min($row->starts_on->toDateString(), $today)) : $on, $reason === '' ? null : $reason, true);
            $row->forceFill(['state' => $to, 'completed_on' => $to === FreeProject::COMPLETED ? $on : null, 'cancelled_on' => $to === FreeProject::CANCELLED ? $on : null]);

            if ($from === FreeProject::PLANNED && $to === FreeProject::ACTIVE) {
                $row->starts_on = $on;
                $row->ends_on !== null && $row->ends_on->toDateString() < $on && $row->ends_on = $on;
            }

            $row->save();

            return $row;
        });
    }

    /** Cancelling and every step back say why. */
    public static function needsReason(string $from, string $to): bool
    {
        return $to === FreeProject::CANCELLED || in_array([$from, $to], [[FreeProject::ACTIVE, FreeProject::PLANNED], [FreeProject::COMPLETED, FreeProject::ACTIVE], [FreeProject::CANCELLED, FreeProject::PLANNED]], true);
    }

    /** Steps open to a project now. @return list<string> */
    public static function steps(FreeProject $project): array
    {
        return array_values(array_filter(FreeProject::STATES, fn (string $to) => $to !== $project->state && StatusFlow::for('operation', Operation::FREELANCE)->allows((string) $project->state, $to)));
    }

    /** Members who may work on a project: id => name; one who left stays while he or she stands in $keep. @param list<string> $keep @return array<string, string> */
    public static function members(Business $business, array $keep = []): array
    {
        return Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where(fn ($q) => $q->where('status', Membership::ACTIVE)->orWhereIn('id', $keep))
            ->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    /** People of the team without a login: persons of M10 with the role worker or on the list of FreeTeam (subcontractors too), and those in $keep. @param list<string> $keep @return array<string, string> */
    public static function teamPeople(Business $business, array $keep = []): array
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where(fn ($q) => $q->where(fn ($a) => $a->where('status', Party::ACTIVE)->where(fn ($t) => $t->whereHas('roles', fn ($r) => $r->where('role_key', 'worker'))->orWhereIn('id', DB::table('free_team_people')->where('business_id', $business->getKey())->whereNull('archived_at')->select('party_id'))))->orWhereIn('id', $keep))
            ->orderBy('name')->limit(300)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    /** Something of the books stands on it: an invoice (a draft too), money, a cost, pay. */
    public static function isBooked(FreeProject $row): bool
    {
        return DB::table('vouchers')->where('business_id', $row->business_id)->where('operation_id', $row->operation_id)->where('status', 'posted')->exists()
            || DB::table('ledger_lines')->where('operation_id', $row->operation_id)->exists()
            || $row->milestones()->whereNotNull('invoice_id')->exists()
            || DB::table('free_invoices')->where('project_id', $row->getKey())->where('state', '!=', 'cancelled')->exists();
    }

    /** @param array<string, mixed> $data @throws FreeException member */
    private static function people(FreeProject $row, Business $business, array $data): void
    {
        $here = fn (): Builder => FreeProjectPerson::query()->withoutGlobalScope('business')->where('project_id', $row->getKey());

        foreach (['members' => 'membership_id', 'people' => 'party_id'] as $key => $column) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            $was = $here()->whereNotNull($column)->pluck($column)->map(fn ($id) => (string) $id)->all();
            $want = array_values(array_unique(array_filter((array) $data[$key])));
            $may = $key === 'members' ? self::members($business, $was) : self::teamPeople($business, $was);

            if (array_diff($want, array_keys($may)) !== []) {
                throw new FreeException('member', [], $key);
            }

            $here()->whereIn($column, array_diff($was, $want))->delete();

            foreach (array_diff($want, $was) as $id) {
                (new FreeProjectPerson)->forceFill(['business_id' => $business->getKey(), 'project_id' => $row->getKey(), $column => $id])->save();
            }
        }
    }

    /** @param array<string, mixed> $data @throws FreeException */
    private static function check(array $data): void
    {
        if (filled($data['ends_on'] ?? null) && $data['ends_on'] < $data['starts_on']) {
            throw new FreeException('days', [], 'ends_on');
        }

        if (($data['started'] ?? false) && $data['starts_on'] > FreeSettings::today()) {
            throw new FreeException('day_late', [], 'starts_on');
        }

        if (! isset(Fx::currencies()[$data['currency']])) {
            throw new FreeException('currency', [], 'currency');
        }
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function columns(array $data): array
    {
        $out = ['name' => $data['name'], 'kind' => $data['kind'], 'currency' => $data['currency'], 'starts_on' => $data['starts_on'], 'source' => $data['source'] ?? 'direct'];

        foreach (['price_minor', 'hour_minor', 'cap_minutes', 'ends_on', 'notes', 'source_words'] as $key) {
            $out[$key] = filled($data[$key] ?? null) ? $data[$key] : null;
        }

        $out['source'] === 'other' || $out['source_words'] = null;

        return $out;
    }

    /** What the change log compares. @return array<string, mixed> */
    private static function facts(FreeProject $row): array
    {
        return [
            'name' => $row->name, 'client' => $row->party?->name, 'kind' => $row->kind, 'currency' => $row->currency, 'price' => Fx::plain($row->price_minor), 'hour' => Fx::plain($row->hour_minor), 'cap_minutes' => $row->cap_minutes,
            'source' => $row->sourceLabel(), 'starts_on' => $row->starts_on?->toDateString(), 'ends_on' => $row->ends_on?->toDateString(), 'notes' => $row->notes,
            'team' => $row->loadMissing(['people.membership', 'people.party'])->people->map(fn (FreeProjectPerson $p) => $p->name())->sort()->implode(', '),
        ];
    }
}
