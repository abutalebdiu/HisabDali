<?php

namespace App\Modules\ConProjects\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Operation;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Models\ConProjectChange;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M45.01 The only writer of con_projects and con_project_changes.
 *
 *  - For the other parts of M45: seen() are the projects the signed in
 *    member may see, open() those of them that take new entries, options()
 *    the same for a picker, mayUse() asks it of one, lock() gives the row
 *    anew and locked (call it before you write), store() the store of the
 *    site, made the first time goods go there.
 *  - The state is the state of the operation (type contract_project).
 *  - contract_paisa is the first sum with the extra work that stands; only
 *    this class writes it.
 *
 * Added by hand (batch 28).
 */
final class Projects
{
    /** The row anew and locked until the transaction ends. */
    public static function lock(ConProject $project): ConProject
    {
        return ConProject::query()->withoutGlobalScope('business')->whereKey($project->getKey())->lockForUpdate()->firstOrFail();
    }

    /** All projects of the business the signed in member may see: all, or, with the setting own_sites, only those he or she looks after. The owner always all; without a person (a job of the night) all. */
    public static function seen(Business $business): Builder
    {
        $query = ConProject::query()->withoutGlobalScope('business')->where('con_projects.business_id', $business->getKey());
        $member = CurrentBusiness::membership();

        if ($member === null || (string) $member->business_id !== (string) $business->getKey() || $member->isOwner() || ! ProjectSettings::of($business)['own_sites']) {
            return $query;
        }

        return $query->where('con_projects.manager_membership_id', $member->getKey());
    }

    /** May the signed in member see and use this project? Another business: never. Whether it takes entries is ConProject::isOpen(). */
    public static function mayUse(ConProject $project): bool
    {
        $business = CurrentBusiness::get();

        return $business !== null && (string) $project->business_id === (string) $business->getKey() && self::seen($business)->whereKey($project->getKey())->exists();
    }

    /** The project of an operation when the signed in member may see it; asked once a page for each. */
    public static function ofOperation(string $operationId): ?ConProject
    {
        $business = CurrentBusiness::get();
        $member = (string) CurrentBusiness::membership()?->getKey();

        return $business === null ? null : once(fn () => $member === '' ? null : self::seen($business)->where('con_projects.operation_id', $operationId)->first());
    }

    /** Projects that take new entries and may be seen: running ones first. With client and operation. @return Collection<int, ConProject> */
    public static function open(Business $business): Collection
    {
        return self::seen($business)->inState(...ConProject::OPEN)->with(['party', 'operation'])
            ->orderByRaw("case con_projects.state when 'active' then 0 when 'paused' then 1 when 'planned' then 2 else 3 end")->orderByDesc('con_projects.starts_on')->orderBy('con_projects.name')->get();
    }

    /** For a picker: id => "স্কুল ভবন · উপজেলা প্রকৌশল অফিস". $keep stays in it although it is over. @return array<string, string> */
    public static function options(Business $business, ?string $keep = null): array
    {
        $rows = self::open($business)->mapWithKeys(fn (ConProject $p) => [(string) $p->getKey() => $p->label()])->all();

        if ($keep !== null && Str::isUuid($keep) && ! isset($rows[$keep]) && ($old = self::seen($business)->with('party')->find($keep)) !== null) {
            $rows[$keep] = $old->label().' ('.$old->stateLabel().')';
        }

        return $rows;
    }

    /** The store of the site (StockLocation of kind "site"), made the first time and kept with the project. */
    public static function store(ConProject $project): StockLocation
    {
        if ($project->store_id !== null && ($found = StockLocation::query()->withoutGlobalScope('business')->find($project->store_id)) !== null) {
            return $found;
        }

        return DB::transaction(function () use ($project) {
            $row = self::lock($project);
            $store = $row->store_id === null ? null : StockLocation::query()->withoutGlobalScope('business')->find($row->store_id);

            if ($store === null) {
                // The main store has to be there first: the first store of a business is not a site.
                Stores::ensureDefault((string) $row->business_id);
                $store = new StockLocation(['name' => self::storeName($row), 'kind' => 'site', 'address' => $row->site_address === null ? null : mb_substr($row->site_address, 0, 200)]);
                $store->business_id = $row->business_id;
                $store->save();
                $row->forceFill(['store_id' => $store->getKey()])->save();
            }

            $project->forceFill(['store_id' => $store->getKey()])->syncOriginalAttribute('store_id');
            $project->setRelation('store', $store);

            return $store;
        });
    }

    /**
     * @param  array<string, mixed>  $data  name, party_id (or client_name, client_mobile, same_person), site_address, district, upazila, base_paisa, budget_materials_paisa, budget_wages_paisa, budget_hire_paisa,
     *                                      budget_other_paisa, retention_bp, defects_months, starts_on, ends_on, is_government, tender_no, work_order_no, manager_membership_id, notes, started (bool), form_key
     *
     * @throws ProjectException
     */
    public static function create(Business $business, array $data, string $userId): ConProject
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $business = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

            // The same form sent twice makes one project.
            if (filled($data['form_key'] ?? null) && ($old = ConProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first()) !== null) {
                return $old->load(['operation', 'party']);
            }

            self::checkDays($data);
            $party = self::client($business, $data);
            $manager = self::member($business, $data['manager_membership_id'] ?? null);
            $operation = Operations::create($business, Operation::PROJECT, ['title' => $data['name'], 'planned_start_on' => $data['starts_on'], 'planned_end_on' => $data['ends_on'] ?? null, 'party_id' => $party->getKey(), 'planned_amount_paisa' => $data['base_paisa'] ?? null], $userId);
            $project = (new ConProject)->forceFill(self::columns($data) + [
                'business_id' => $business->getKey(), 'operation_id' => $operation->getKey(), 'party_id' => $party->getKey(), 'manager_membership_id' => $manager, 'contract_paisa' => $data['base_paisa'] ?? null,
                'state' => ConProject::PLANNED, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId,
            ]);
            $project->save();
            $project->setRelation('operation', $operation)->setRelation('party', $party);
            Audit::record('service.contractor.project.created', $project, summary: __('con_projects.audit.created', ['name' => $project->auditLabel()], 'bn'), changes: Audit::compare([], self::facts($project)), business: $business);

            return ($data['started'] ?? false) ? self::move($project, ConProject::ACTIVE, ['on' => $data['starts_on']], $userId) : $project;
        });
    }

    /**
     * As create(), without started and form_key.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ProjectException over, days, client_fixed, extras_bigger
     */
    public static function update(ConProject $project, array $data, string $userId): ConProject
    {
        return DB::transaction(function () use ($project, $data) {
            $row = self::lock($project)->load(['operation', 'party', 'store']);

            if ($row->isOver()) {
                throw new ProjectException('over', ['state' => $row->stateLabel()]);
            }

            self::checkDays($data);
            $business = Business::query()->findOrFail($row->business_id);
            $party = self::client($business, $data);

            if ((string) $party->getKey() !== (string) $row->party_id && self::hasClientMoney($row)) {
                throw new ProjectException('client_fixed', ['name' => $row->party->name], 'party_id');
            }

            $before = self::facts($row);
            $wasStore = $row->store !== null && $row->store->name === mb_substr($row->name, 0, 70);
            $row->forceFill(self::columns($data) + ['party_id' => $party->getKey(), 'manager_membership_id' => self::member($business, $data['manager_membership_id'] ?? null, $row->manager_membership_id)]);
            $row->setRelation('party', $party);

            if ($row->state === ConProject::COMPLETED && $row->handed_over_on !== null && $row->isDirty('defects_months')) {
                $row->defects_until = self::defectsUntil($row->handed_over_on->toDateString(), $row->defects_months);
            }

            self::writeContract($row);

            if ($row->state === ConProject::PLANNED && $row->operation->planned_start_on?->toDateString() !== $data['starts_on']) {
                Operations::movePlannedStart($row->operation, $data['starts_on']);
            }

            $row->operation->forceFill(['title' => $row->name, 'party_id' => $party->getKey(), 'starts_on' => $data['starts_on'], 'planned_end_on' => $data['ends_on'] ?? null, 'planned_amount_paisa' => $row->contract_paisa])->save();
            $wasStore && ! Stores::nameTaken((string) $row->business_id, mb_substr($row->name, 0, 70), (string) $row->store_id) && $row->store->forceFill(['name' => mb_substr($row->name, 0, 70)])->save();
            $changes = Audit::compare($before, self::facts($row));

            if ($changes !== []) {
                Audit::record('service.contractor.project.updated', $row, summary: __('con_projects.audit.updated', ['name' => $row->auditLabel()], 'bn'), changes: $changes, business: (string) $row->business_id);
            }

            return $row;
        });
    }

    /**
     * One step on, or back.
     *
     * @param  array<string, mixed>  $data  on (day, today when empty), reason (needed to cancel, to pause and to go back), defects_until, sure (seen what is still open)
     *
     * @throws ProjectException step, day_early, day_late, reason, still_open
     */
    public static function move(ConProject $project, string $to, array $data, string $userId): ConProject
    {
        return DB::transaction(function () use ($project, $to, $data, $userId) {
            $row = self::lock($project)->load(['operation', 'party', 'store']);
            $from = (string) $row->state;

            if ($from === $to) {
                return $row;
            }

            if (! StatusFlow::for('operation', Operation::PROJECT)->allows($from, $to)) {
                throw new ProjectException('step', ['from' => $row->stateLabel(), 'to' => __('con_projects.states.'.$to)]);
            }

            $today = ProjectSettings::today();
            $on = filled($data['on'] ?? null) ? (string) $data['on'] : $today;
            $reason = trim((string) ($data['reason'] ?? ''));

            if ($on > $today) {
                throw new ProjectException('day_late', [], 'on');
            }

            $least = match ($to) {
                ConProject::CLOSED => $row->handed_over_on?->toDateString(),
                ConProject::PAUSED, ConProject::COMPLETED => $row->starts_on->toDateString(),
                default => null,
            };

            if ($least !== null && $on < $least) {
                throw new ProjectException('day_early', ['date' => Display::date(CarbonImmutable::parse($least))], 'on');
            }

            if (self::needsReason($from, $to) && mb_strlen($reason) < 3) {
                throw new ProjectException('reason', [], 'reason');
            }

            if (in_array($to, [ConProject::CLOSED, ConProject::CANCELLED], true) && ! ($data['sure'] ?? false) && StillOpen::of($row) !== []) {
                throw new ProjectException('still_open', [], 'sure');
            }

            // An operation is over on a day that is not before its start.
            Operations::transition($row->operation, $to, $to === ConProject::CANCELLED ? max($on, min($row->starts_on->toDateString(), $today)) : $on, $reason === '' ? null : $reason, true);
            $row->forceFill(['state' => $to]);

            if ($from === ConProject::PLANNED && $to === ConProject::ACTIVE) {
                $row->starts_on = $on;
                $row->ends_on !== null && $row->ends_on->toDateString() < $on && $row->ends_on = $on;
            } elseif ($to === ConProject::COMPLETED && $from !== ConProject::CLOSED) {
                $row->handed_over_on = $on;
                $row->defects_until = filled($data['defects_until'] ?? null) ? $data['defects_until'] : self::defectsUntil($on, $row->defects_months);

                if ($row->defects_until !== null && $row->defects_until->toDateString() < $on) {
                    throw new ProjectException('defects_early', [], 'defects_until');
                }
            } elseif ($from === ConProject::COMPLETED && $to === ConProject::ACTIVE) {
                $row->forceFill(['handed_over_on' => null, 'defects_until' => null]);
            }

            $row->closed_on = $to === ConProject::CLOSED ? $on : null;
            $row->save();
            self::shelve($row, $userId);

            return $row;
        });
    }

    /** Stopping, cancelling and every step back say why. */
    public static function needsReason(string $from, string $to): bool
    {
        return in_array($to, [ConProject::PAUSED, ConProject::CANCELLED], true)
            || in_array([$from, $to], [[ConProject::ACTIVE, ConProject::PLANNED], [ConProject::COMPLETED, ConProject::ACTIVE], [ConProject::CLOSED, ConProject::COMPLETED], [ConProject::CANCELLED, ConProject::PLANNED]], true);
    }

    /**
     * Extra work, or work taken out (minus).
     *
     * @param  array<string, mixed>  $data  on_day, what, amount_paisa (plus or minus), paper_no, form_key
     *
     * @throws ProjectException over, no_contract, extras_bigger
     */
    public static function addChange(ConProject $project, array $data, string $userId): ConProjectChange
    {
        return DB::transaction(function () use ($project, $data, $userId) {
            $row = self::lock($project)->load('operation');

            if (filled($data['form_key'] ?? null) && ($old = ConProjectChange::query()->withoutGlobalScope('business')->where('project_id', $row->getKey())->where('form_key', $data['form_key'])->first()) !== null) {
                return $old;
            }

            self::assertContract($row);
            $change = (new ConProjectChange)->forceFill(['business_id' => $row->business_id, 'project_id' => $row->getKey(), 'on_day' => $data['on_day'], 'what' => $data['what'], 'amount_paisa' => (int) $data['amount_paisa'], 'paper_no' => $data['paper_no'] ?? null, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId]);
            $change->save();
            self::contractMoved($row, 'extra', $change->what);

            return $change;
        });
    }

    /** @throws ProjectException over, extras_bigger, reason */
    public static function cancelChange(ConProjectChange $change, string $reason, string $userId): ConProjectChange
    {
        return DB::transaction(function () use ($change, $reason, $userId) {
            $row = self::lock($change->project)->load('operation');
            $change = ConProjectChange::query()->withoutGlobalScope('business')->whereKey($change->getKey())->lockForUpdate()->firstOrFail();

            if ($change->cancelled_at !== null) {
                return $change;
            }

            self::assertContract($row);

            if (mb_strlen($reason = trim($reason)) < 3) {
                throw new ProjectException('reason', [], 'reason');
            }

            $change->forceFill(['cancelled_at' => now(), 'cancelled_by' => $userId, 'cancel_reason' => mb_substr($reason, 0, 250)])->save();
            self::contractMoved($row, 'extra_back', $change->what);

            return $change;
        });
    }

    /** Members who may look after a site: id => name; one who left stays while he or she stands on the project. @return array<string, string> */
    public static function managers(Business $business, ?string $keep = null): array
    {
        return Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where(fn ($q) => $q->where('status', Membership::ACTIVE)->when($keep, fn ($k) => $k->orWhere('id', $keep)))->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    private static function assertContract(ConProject $row): void
    {
        if ($row->isOver()) {
            throw new ProjectException('over', ['state' => $row->stateLabel()]);
        }

        if ($row->base_paisa === null) {
            throw new ProjectException('no_contract', [], 'amount');
        }
    }

    private static function contractMoved(ConProject $row, string $event, string $what): void
    {
        $old = $row->contract_paisa;
        self::writeContract($row);
        $row->operation->forceFill(['planned_amount_paisa' => $row->contract_paisa])->save();
        Audit::record('service.contractor.project.contract_changed', $row, summary: __('con_projects.audit.'.$event, ['name' => $row->auditLabel(), 'what' => $what], 'bn'),
            changes: Audit::compare(['contract' => number_format((int) $old / 100, 2, '.', '')], ['contract' => number_format((int) $row->contract_paisa / 100, 2, '.', '')]), business: (string) $row->business_id);
    }

    /** contract_paisa from the first sum and the extra work that stands. */
    private static function writeContract(ConProject $row): void
    {
        $extra = (int) ConProjectChange::query()->withoutGlobalScope('business')->where('project_id', $row->getKey())->standing()->sum('amount_paisa');

        if ($row->base_paisa === null ? $extra !== 0 : $row->base_paisa + $extra <= 0) {
            throw new ProjectException($row->base_paisa === null ? 'extras_stand' : 'extras_bigger', [], 'contract');
        }

        $row->forceFill(['contract_paisa' => $row->base_paisa === null ? null : $row->base_paisa + $extra])->save();
    }

    /** Bills or money of the client stand in the books: the client cannot be another one. */
    private static function hasClientMoney(ConProject $row): bool
    {
        return DB::table('vouchers')->where('business_id', $row->business_id)->where('operation_id', $row->operation_id)->whereIn('voucher_type', ['con_bill', 'con_receipt', 'con_security'])->where('status', 'posted')->exists();
    }

    /** The empty store of a project that is over goes out of the lists, and comes back with it. */
    private static function shelve(ConProject $row, string $userId): void
    {
        if ($row->store === null) {
            return;
        }

        if ($row->isOver() && ! $row->store->isArchived() && Stores::itemsHeld($row->store) === 0) {
            $row->store->forceFill(['status' => StockLocation::ARCHIVED, 'archived_at' => now()])->save();
        } elseif ($row->isOpen() && $row->store->isArchived()) {
            $row->store->forceFill(['status' => StockLocation::ACTIVE, 'archived_at' => null])->save();
        }
    }

    private static function storeName(ConProject $row): string
    {
        $name = $base = mb_substr($row->name, 0, 70);

        for ($n = 2; Stores::nameTaken((string) $row->business_id, $name); $n++) {
            $name = $base.' ('.Display::digits((string) $n).')';
        }

        return $name;
    }

    private static function defectsUntil(string $from, ?int $months): ?CarbonImmutable
    {
        return $months ? CarbonImmutable::parse($from)->addMonthsNoOverflow($months) : null;
    }

    /** @throws ProjectException manager */
    private static function member(Business $business, ?string $id, ?string $keep = null): ?string
    {
        if (blank($id)) {
            return null;
        }

        return isset(self::managers($business, $keep)[$id]) ? $id : throw new ProjectException('manager', [], 'manager_membership_id');
    }

    /** One picked, one with this mobile, or a new one. A mobile that stands under another name is asked about once; an office may have none. @throws ProjectException */
    private static function client(Business $business, array $data): Party
    {
        $id = (string) $business->getKey();
        $find = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $id);

        if (filled($data['party_id'] ?? null)) {
            $party = Str::isUuid($data['party_id']) ? $find()->find($data['party_id']) : null;
            $party ?? throw new ProjectException('client', [], 'party_id');
        } else {
            [$name, $mobile] = [trim((string) ($data['client_name'] ?? '')), $data['client_mobile'] ?? null];

            if (mb_strlen($name) < 2) {
                throw new ProjectException('client', [], 'client_name');
            }

            // Two projects of a new client at once make one party.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['contractor.client:'.$id]);
            $party = filled($mobile) ? $find()->where('status', Party::ACTIVE)->where('mobile', $mobile)->first() : null;

            if ($party !== null && ! ($data['same_person'] ?? false) && self::flat((string) $party->name) !== self::flat($name)) {
                throw new ProjectException('same_person', ['name' => $party->name], 'same_person');
            }

            if ($party === null) {
                $party = new Party(['name' => mb_substr($name, 0, 100), 'mobile' => $mobile]);
                $party->forceFill(['business_id' => $id])->save();
                Audit::record('core.party.party.created', $party, summary: __('con_projects.audit.client', ['name' => $party->name], 'bn'), meta: ['roles' => ['customer']], business: $business);
            }
        }

        CategoryVouchers::giveRole((string) $party->getKey(), 'customer');

        return $party;
    }

    private static function flat(string $name): string
    {
        return mb_strtolower((string) preg_replace('/[\s.\-]+/u', '', $name));
    }

    /** @param array<string, mixed> $data @throws ProjectException */
    private static function checkDays(array $data): void
    {
        if (filled($data['ends_on'] ?? null) && $data['ends_on'] < $data['starts_on']) {
            throw new ProjectException('days', [], 'ends_on');
        }

        if (($data['started'] ?? false) && $data['starts_on'] > ProjectSettings::today()) {
            throw new ProjectException('day_late', [], 'starts_on');
        }
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function columns(array $data): array
    {
        $out = ['name' => $data['name'], 'starts_on' => $data['starts_on'], 'is_government' => (bool) ($data['is_government'] ?? false)];

        foreach (['site_address', 'district', 'upazila', 'base_paisa', 'budget_materials_paisa', 'budget_wages_paisa', 'budget_hire_paisa', 'budget_other_paisa', 'retention_bp', 'defects_months', 'ends_on', 'tender_no', 'work_order_no', 'notes'] as $key) {
            $out[$key] = filled($data[$key] ?? null) ? $data[$key] : null;
        }

        return $out;
    }

    /** What the change log compares: no address, no mobile. @return array<string, mixed> */
    private static function facts(ConProject $row): array
    {
        $taka = fn (?int $paisa) => $paisa === null ? null : number_format($paisa / 100, 2, '.', '');

        return [
            'name' => $row->name, 'client' => $row->party?->name, 'contract' => $taka($row->contract_paisa), 'starts_on' => $row->starts_on?->toDateString(), 'ends_on' => $row->ends_on?->toDateString(), 'is_government' => $row->is_government,
            'tender_no' => $row->tender_no, 'work_order_no' => $row->work_order_no, 'retention' => $row->retention_bp === null ? null : $row->retention_bp / 100, 'defects_months' => $row->defects_months, 'defects_until' => $row->defects_until?->toDateString(),
            'manager' => $row->manager_membership_id === null ? null : (string) Membership::query()->withoutGlobalScope('business')->whereKey($row->manager_membership_id)->value('name'), 'notes' => $row->notes,
        ] + array_combine(array_map(fn ($k) => 'budget_'.$k, ConProject::BUDGET), array_map(fn ($k) => $taka($row->{'budget_'.$k.'_paisa'}), ConProject::BUDGET));
    }
}
