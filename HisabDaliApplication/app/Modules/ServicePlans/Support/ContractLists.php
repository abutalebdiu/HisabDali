<?php

namespace App\Modules\ServicePlans\Support;

use App\Modules\ServicePlans\Models\ContractVisit;
use App\Modules\ServicePlans\Models\ServiceContract;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** M81.16 The lists of yearly contracts, for a provider and for the admin: what waits, visits of this month, late ones, those that end soon, and who owes. Reads only. Added by hand (batch 48). */
final class ContractLists
{
    public const TABS = ['asked', 'due', 'late', 'ending', 'owed', 'back', 'running', 'all'];

    /** What a contract is worth less what was paid, after an early end only what was done. */
    private const OWED = "(case when service_contracts.starts_on is null then 0 else (case when service_contracts.state = 'cancelled' then (select coalesce(sum(v.worth_paisa), 0) from service_contract_visits v where v.service_contract_id = service_contracts.id and v.state = 'done') else service_contracts.price_paisa end)
        - (select coalesce(sum(p.amount_paisa), 0) from service_contract_payments p where p.service_contract_id = service_contracts.id and p.undone_at is null) end)";

    public static function of(string $tab, ?string $businessId = null): Builder
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $month = $today->startOfMonth()->toDateString();
        $visits = fn (Builder $q, \Closure $which) => $q->where('service_contracts.state', ServiceContract::ACTIVE)->whereHas('visits', $which);
        $query = ServiceContract::query()->when($businessId, fn (Builder $q) => $q->where('service_contracts.business_id', $businessId));

        match ($tab) {
            'asked' => $query->where('state', ServiceContract::ASKED)->orderBy('answer_by'),
            'due' => $visits($query, fn ($v) => $v->where('due_month', $month)->whereIn('state', [ContractVisit::DUE, ContractVisit::BOOKED]))->orderBy('starts_on'),
            'late' => $visits($query, fn ($v) => $v->where('state', ContractVisit::MISSED))->orderBy('ends_on'),
            'ending' => $query->where('state', ServiceContract::ACTIVE)->where('ends_on', '<=', $today->addDays(ContractRules::get('ending_days'))->toDateString())->orderBy('ends_on'),
            'owed' => $query->whereRaw(self::OWED.' > 0')->orderBy('starts_on'),
            'back' => $query->where('state', ServiceContract::CANCELLED)->whereNotNull('starts_on')->whereNull('settled_at')->orderBy('closed_at'),
            'running' => $query->where('state', ServiceContract::ACTIVE)->orderBy('ends_on'),
            default => $query->orderByDesc('created_at'),
        };

        return $query->orderBy('service_contracts.id');
    }

    /** @return array<string, int> */
    public static function counts(?string $businessId = null): array
    {
        return collect(self::TABS)->mapWithKeys(fn (string $tab) => [$tab => self::of($tab, $businessId)->reorder()->count()])->all();
    }

    /** What all buyers of this business owe for contracts, in paisa. */
    public static function owed(string $businessId): int
    {
        return (int) ServiceContract::query()->where('business_id', $businessId)->selectRaw('coalesce(sum(greatest(0, '.self::OWED.')), 0) as n')->toBase()->value('n');
    }
}
