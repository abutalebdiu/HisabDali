<?php

namespace App\Modules\CommunityWorks\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\Ledger\Support\Money;
use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\StatusFlow;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M50.04, M51.03 The only writer of community_works: a big repair of a
 * building (type BUILDING) or a project or event of a club (type PROGRAM).
 * The state is that of the operation. What was spent on it and given for it
 * is every line of the ledger with that operation.
 *
 * For other parts: options() for a picker, takes() may money be given for it
 * or spent on it, figures() what was spent and given.
 *
 * The plan (Plan 01, part ঙ২) makes a thing generic when it is needed a
 * second time; the older table of the mosque (M48.04) stays as it is.
 * Added by hand (batch 31).
 */
final class Works
{
    public const BUILDING = Operation::BUILDING_WORK;

    public const PROGRAM = Operation::PROGRAM;

    /** type => [module, where its permissions begin, first part of its route names] */
    public const TYPES = [self::BUILDING => ['M50', 'community.building.cost', 'building_works'], self::PROGRAM => ['M51', 'community.club.program', 'club_programs']];

    /** States a gift may be given for. */
    private const TAKES = [CommunityWork::PLANNED, CommunityWork::ACTIVE, CommunityWork::PAUSED, CommunityWork::COMPLETED];

    public static function query(Business $business, string $type): Builder
    {
        return CommunityWork::query()->withoutGlobalScope('business')->where('community_works.business_id', $business->getKey())->where('community_works.type', $type);
    }

    /** id => name for a picker, those going on first; the ones over stay out, but for $keep. @return array<string, string> */
    public static function options(Business $business, string $type, ?string $keep = null): array
    {
        $keep = is_string($keep) && Str::isUuid($keep) ? $keep : null;

        return self::query($business, $type)->with('operation')
            ->where(fn (Builder $q) => $q->whereHas('operation', fn ($o) => $o->whereIn('status', [CommunityWork::PLANNED, CommunityWork::ACTIVE, CommunityWork::PAUSED]))->when($keep, fn (Builder $k) => $k->orWhere('community_works.id', $keep)))
            ->orderByDesc('starts_on')->orderBy('name')->get()
            ->mapWithKeys(fn (CommunityWork $p) => [(string) $p->getKey() => $p->name])->all();
    }

    /** May money be given for it or spent on it? Cancelled ones and those of another business: no. */
    public static function takes(Business $business, string $type, ?string $id): bool
    {
        return is_string($id) && Str::isUuid($id) && self::query($business, $type)->whereKey($id)->whereHas('operation', fn ($o) => $o->whereIn('status', self::TAKES))->exists();
    }

    /** @return array{spent: int, given: int} in paisa, from the ledger */
    public static function figures(CommunityWork $project): array
    {
        return self::manyFigures((string) $project->business_id, [(string) $project->getKey()])[(string) $project->getKey()];
    }

    /** The same for a list, with one question; $until = only up to this day (batch 32). @param list<string> $ids @return array<string, array{spent: int, given: int}> */
    public static function manyFigures(string $businessId, array $ids, ?string $until = null): array
    {
        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->whereIn('l.operation_id', $ids)
            ->whereIn('a.account_type', ['expense', 'income'])->where('l.is_closing', false)->when($until !== null, fn ($q) => $q->where('l.entry_date', '<=', $until))->groupBy('l.operation_id', 'a.account_type')
            ->selectRaw('l.operation_id, a.account_type as side, sum(l.debit - l.credit) as paisa')->get();
        $out = array_fill_keys($ids, ['spent' => 0, 'given' => 0]);

        foreach ($rows as $row) {
            $row->side === 'expense' ? $out[$row->operation_id]['spent'] = (int) $row->paisa : $out[$row->operation_id]['given'] = -(int) $row->paisa;
        }

        return $out;
    }

    /** What was spent on it, by heading, the most first. @return list<array{name: string, paisa: int}> */
    public static function spentByHead(CommunityWork $project): array
    {
        $name = app()->getLocale() === 'en' ? 'a.name_en' : 'a.name_bn';

        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $project->business_id)->where('l.operation_id', $project->getKey())->where('a.account_type', 'expense')->where('l.is_closing', false)
            ->groupBy('a.id', $name)->selectRaw($name.' as name, sum(l.debit - l.credit) as paisa')->get()->map(fn ($r) => ['name' => (string) $r->name, 'paisa' => (int) $r->paisa])->filter(fn (array $r) => $r['paisa'] !== 0)->sortByDesc('paisa')->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data  name, is_event (an event, not a project; only of a club), place, fund_id, budget_paisa, starts_on, ends_on, notes; for a new one form_key and started (bool)
     *
     * @throws CommunityException fund, days, day_late, over
     */
    public static function save(Business $business, string $type, ?CommunityWork $project, array $data, string $userId): CommunityWork
    {
        return DB::transaction(function () use ($business, $type, $project, $data, $userId) {
            $business = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

            if ($project === null && filled($data['form_key'] ?? null) && ($old = self::query($business, $type)->where('form_key', $data['form_key'])->first()) !== null) {
                return $old->load('operation');
            }

            $started = $project === null && ($data['started'] ?? false);
            self::check($business, $project, $data, $started);
            $values = ['name' => trim((string) $data['name']), 'starts_on' => $data['starts_on'], 'is_event' => $type === self::PROGRAM && (bool) ($data['is_event'] ?? false)];

            foreach (['fund_id', 'budget_paisa', 'ends_on', 'place', 'notes'] as $key) {
                $values[$key] = filled($data[$key] ?? null) ? $data[$key] : null;
            }

            if ($project === null) {
                $operation = Operations::create($business, $type, ['title' => $values['name'], 'planned_start_on' => $values['starts_on'], 'planned_end_on' => $values['ends_on']], $userId);
                $row = (new CommunityWork)->forceFill($values + ['id' => $operation->getKey(), 'operation_id' => $operation->getKey(), 'business_id' => $business->getKey(), 'type' => $type, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId]);
                $row->save();
                $row->setRelation('operation', $operation);
                Audit::record(self::TYPES[$type][1].'.work_created', $row, summary: __('community_works.audit.created', ['name' => $row->auditLabel()], 'bn'), changes: Audit::compare([], self::facts($row)), business: $business);

                return $started ? self::move($row, CommunityWork::ACTIVE, ['on' => $values['starts_on']]) : $row;
            }

            $row = self::lock($project);

            if (! $row->isOpen()) {
                throw new CommunityException('over', ['state' => $row->stateLabel()], 'name', 'community_works');
            }

            $before = self::facts($row);
            $row->forceFill($values)->save();
            $row->state() === CommunityWork::PLANNED && $row->operation->planned_start_on?->toDateString() !== $values['starts_on'] && Operations::movePlannedStart($row->operation, $values['starts_on']);
            $row->operation->forceFill(['title' => $row->name, 'starts_on' => $values['starts_on'], 'planned_end_on' => $values['ends_on']])->save();
            $changes = Audit::compare($before, self::facts($row->unsetRelation('fund')));
            $changes === [] || Audit::record(self::TYPES[$type][1].'.work_updated', $row, summary: __('community_works.audit.updated', ['name' => $row->auditLabel()], 'bn'), changes: $changes, business: $business);

            return $row;
        });
    }

    /**
     * One step on, or back.
     *
     * @param  array<string, mixed>  $data  on (day, today when empty), reason (to cancel and to go back), sure (seen that money stands on it)
     *
     * @throws CommunityException step, day_late, day_early, reason, booked
     */
    public static function move(CommunityWork $project, string $to, array $data = []): CommunityWork
    {
        return DB::transaction(function () use ($project, $to, $data) {
            $row = self::lock($project);
            $from = $row->state();
            $no = fn (string $reason, array $values = [], string $field = 'step') => throw new CommunityException($reason, $values, $field, 'community_works');

            if ($from === $to) {
                return $row;
            }

            StatusFlow::for('operation', (string) $row->type)->allows($from, $to) || $no('step', ['from' => $row->stateLabel()]);
            $today = CommunitySettings::today();
            $on = filled($data['on'] ?? null) ? (string) $data['on'] : $today;
            $reason = trim((string) ($data['reason'] ?? ''));
            $on > $today && $no('day_late', [], 'on');
            $to === CommunityWork::COMPLETED && $on < $row->starts_on->toDateString() && $no('day_early', ['date' => Display::date($row->starts_on)], 'on');
            self::needsReason($from, $to) && mb_strlen($reason) < 3 && $no('reason', [], 'reason');

            if ($to === CommunityWork::CANCELLED && ! ($data['sure'] ?? false) && array_filter(self::figures($row)) !== []) {
                $no('booked', [], 'sure');
            }

            Operations::transition($row->operation, $to, $to === CommunityWork::CANCELLED ? max($on, min($row->starts_on->toDateString(), $today)) : $on, $reason === '' ? null : $reason, true);

            if ($from === CommunityWork::PLANNED && $to === CommunityWork::ACTIVE) {
                $row->starts_on = $on;
                $row->ends_on !== null && $row->ends_on->toDateString() < $on && $row->ends_on = null;
                $row->save();
            }

            return $row;
        });
    }

    /** Cancelling and every step back say why. */
    public static function needsReason(string $from, string $to): bool
    {
        return $to === CommunityWork::CANCELLED || in_array([$from, $to], [[CommunityWork::ACTIVE, CommunityWork::PLANNED], [CommunityWork::COMPLETED, CommunityWork::ACTIVE], [CommunityWork::CANCELLED, CommunityWork::PLANNED]], true);
    }

    /** Steps open to it now. @return list<string> */
    public static function steps(CommunityWork $project): array
    {
        return array_values(array_filter(CommunityWork::STATES, fn (string $to) => $to !== $project->state() && StatusFlow::for('operation', (string) $project->type)->allows($project->state(), $to)));
    }

    private static function lock(CommunityWork $project): CommunityWork
    {
        return CommunityWork::query()->withoutGlobalScope('business')->whereKey($project->getKey())->lockForUpdate()->firstOrFail()->load('operation');
    }

    /** @param array<string, mixed> $data @throws CommunityException */
    private static function check(Business $business, ?CommunityWork $project, array $data, bool $started): void
    {
        $no = fn (string $reason, string $field) => throw new CommunityException($reason, [], $field, 'community_works');
        filled($data['ends_on'] ?? null) && $data['ends_on'] < $data['starts_on'] && $no('days', 'ends_on');
        $begun = $started || ($project !== null && $project->loadMissing('operation')->state() !== CommunityWork::PLANNED);
        $begun && $data['starts_on'] > CommunitySettings::today() && $no('day_late', 'starts_on');

        if (filled($data['fund_id'] ?? null) && ! Fund::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($data['fund_id'])->where(fn ($q) => $q->where('active', true)->when($project?->fund_id, fn ($k) => $k->orWhere('id', $project->fund_id)))->exists()) {
            $no('fund', 'fund_id');
        }
    }

    /** @return array<string, mixed> */
    private static function facts(CommunityWork $row): array
    {
        return ['name' => $row->name, 'is_event' => $row->is_event, 'place' => $row->place, 'fund' => Funds::name($row->fund_id), 'budget_taka' => $row->budget_paisa === null ? null : Money::toTaka($row->budget_paisa), 'starts_on' => $row->starts_on?->toDateString(), 'ends_on' => $row->ends_on?->toDateString(), 'notes' => $row->notes];
    }
}
