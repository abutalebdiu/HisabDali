<?php

namespace App\Modules\ConBills\Support;

use App\Models\Business;
use App\Modules\ConBills\Models\ConBill;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** M45.05 The list of running bills, of projects the signed in member may see. Added by hand (batch 28). */
final class BillList
{
    /** What the list can show: a state, or passed bills with money still to come. */
    public const SHOW = ['draft', 'sent', 'due', 'certified', 'cancelled'];

    public static function page(Business $business, ?ConProject $project, ?string $show): LengthAwarePaginator
    {
        // Paid on a bill: entries whose voucher stands.
        $paid = "(select coalesce(sum(p.amount_paisa), 0) from con_bill_payments p join con_money_entries e on e.id = p.entry_id join vouchers v on v.id = e.voucher_id where p.bill_id = con_bills.id and v.status = 'posted')";

        return ConBill::query()->withoutGlobalScope('business')->where('con_bills.business_id', $business->getKey())->whereIn('project_id', Projects::seen($business)->select('con_projects.id'))
            ->when($project, fn ($q) => $q->where('project_id', $project->getKey()))
            ->when($show === 'due', fn ($q) => $q->where('state', ConBill::CERTIFIED)->whereRaw('certified_paisa - retention_paisa - advance_paisa - other_paisa > '.$paid))
            ->when($show !== null && $show !== 'due', fn ($q) => $q->where('state', $show))
            ->when($show === null, fn ($q) => $q->where('state', '!=', ConBill::CANCELLED))
            ->with(['project.party', 'project.operation'])->orderByDesc('billed_on')->orderByDesc('no')->orderByDesc('created_at')->paginate((int) BillSettings::get('per_page'))->withQueryString();
    }

    /** Projects for a picker, also those that are over: bills and money of a finished work are looked at too. @return array<string, string> */
    public static function projects(Business $business): array
    {
        return Projects::seen($business)->with('party')->orderByRaw("case con_projects.state when 'active' then 0 when 'completed' then 1 when 'paused' then 2 when 'planned' then 3 else 4 end")->orderByDesc('starts_on')->limit(300)->get()
            ->mapWithKeys(fn (ConProject $p) => [(string) $p->getKey() => $p->label().($p->isOpen() ? '' : ' ('.$p->stateLabel().')')])->all();
    }

    /** What stands now over all projects the member may see. @return array{due: int, retention: int, security: int, advance_left: int} */
    public static function sums(Business $business): array
    {
        $all = Bills::figuresMany(Projects::seen($business)->get(['id', 'business_id', 'operation_id']));

        return collect(['due', 'retention', 'security', 'advance_left'])->mapWithKeys(fn (string $k) => [$k => (int) array_sum(array_column($all, $k))])->all();
    }
}
