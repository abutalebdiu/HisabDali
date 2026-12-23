<?php

namespace App\Modules\FreeProjects\Support;

use App\Models\Business;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Models\FreeInvoiceLine;
use App\Modules\FreeInvoices\Support\ClientBooks;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeProjects\Models\FreeClient;
use App\Modules\FreeProjects\Models\FreeMilestone;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeTime\Models\FreeTime;
use App\Modules\FreeTime\Support\Time;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M47.01 What of a project stands on no invoice yet, and one draft made of
 * what the person picked: finished milestones, months of a project paid by
 * the month, hours, and the rest of one whole price. Added by hand (batch 29).
 */
final class ToBill
{
    /** @return array{milestones: Collection<int, FreeMilestone>, months: list<string>, time: Collection<int, FreeTime>, minutes: int, rest: int, minor: int} minor: what is ready now, in the currency of the project */
    public static function of(FreeProject $project, ?string $until = null): array
    {
        $milestones = Milestones::unbilled($project);
        $time = Time::unbilled($project, $until);
        $rest = self::rest($project);
        $hours = collect(Time::lines($project, $time))->sum(fn (array $l) => Invoices::amount($l['qty'], $l['price_minor']));

        return ['milestones' => $milestones, 'months' => Milestones::monthsToBill($project), 'time' => $time, 'minutes' => (int) $time->sum('minutes'), 'rest' => $rest, 'minor' => (int) $milestones->sum('price_minor') + $hours + ($project->state === FreeProject::COMPLETED ? $rest : 0)];
    }

    /** What of one whole price stands on no invoice, when the price is not split into milestones. */
    public static function rest(FreeProject $project): int
    {
        if ($project->kind !== FreeProject::FIXED || $project->price_minor === null || $project->milestones()->exists()) {
            return 0;
        }

        // Before the discount: what was let go is not asked for again. Hours and renewals come on top of the price, they are no part of it.
        $there = (int) FreeInvoiceLine::query()->withoutGlobalScope('business')->where(fn ($q) => $q->whereNull('source')->orWhereNotIn('source', ['time', 'renewal']))
            ->whereHas('invoice', fn ($q) => $q->where('project_id', $project->getKey())->where('state', '!=', FreeInvoice::CANCELLED)->where('currency', $project->currency))->sum('amount_minor');

        return max(0, $project->price_minor - $there);
    }

    /** Projects with something ready for an invoice: a finished milestone, hours, a month that is over, or a handed over work with one price. */
    public static function scope(Builder $query, Business $business, string $today): Builder
    {
        $lastMonth = CarbonImmutable::parse($today)->startOfMonth()->subDay()->toDateString();
        $months = "(extract(year from coalesce(free_projects.completed_on, ?::date)) - extract(year from free_projects.starts_on)) * 12 + extract(month from coalesce(free_projects.completed_on, ?::date)) - extract(month from free_projects.starts_on) + 1";

        return $query->inState(...FreeProject::OPEN)->where(fn (Builder $q) => $q
            ->whereExists(fn ($m) => $m->selectRaw('1')->from('free_milestones')->whereColumn('free_milestones.project_id', 'free_projects.id')->whereNull('free_milestones.invoice_id')->whereNotNull('free_milestones.done_on'))
            ->orWhereIn('free_projects.id', Time::unbilledQuery($business)->select('project_id'))
            ->orWhere(fn (Builder $f) => $f->where('kind', FreeProject::MONTHLY)->whereNotNull('price_minor')->where('state', '!=', FreeProject::PLANNED)
                ->whereRaw($months.' > (select count(*) from free_milestones m where m.project_id = free_projects.id and m.month is not null)', [$lastMonth, $lastMonth]))
            ->orWhere(fn (Builder $f) => $f->where('kind', FreeProject::FIXED)->where('state', FreeProject::COMPLETED)->whereNotNull('price_minor')
                ->whereNotExists(fn ($m) => $m->selectRaw('1')->from('free_milestones')->whereColumn('free_milestones.project_id', 'free_projects.id'))
                ->whereRaw("price_minor > (select coalesce(sum(n.amount_minor), 0) from free_invoice_lines n join free_invoices i on i.id = n.invoice_id where i.project_id = free_projects.id and i.state <> 'cancelled' and i.currency = free_projects.currency and coalesce(n.source, '') not in ('time', 'renewal'))")));
    }

    /**
     * One draft of what was picked. The same form twice gives the same draft.
     *
     * @param  array<string, mixed>  $data  milestones (ids), months (first days), time (bool), until (day), one_line (bool), rest (bool), form_key
     *
     * @throws FreeException nothing_picked, changed, and those of Invoices::draft()
     */
    public static function draft(FreeProject $project, array $data, string $userId): FreeInvoice
    {
        return DB::transaction(function () use ($project, $data, $userId) {
            // The client before the project: the order of every step of the invoices.
            ClientBooks::client((string) $project->business_id, (string) $project->party_id);

            if (filled($data['form_key'] ?? null) && ($old = FreeInvoice::query()->withoutGlobalScope('business')->where('business_id', $project->business_id)->where('form_key', $data['form_key'])->first()) !== null) {
                return $old;
            }

            $row = Projects::lock($project)->load(['operation', 'party']);
            $lang = FreeClient::of($row->party)->paperLang();
            $picked = array_values(array_unique((array) ($data['milestones'] ?? [])));
            $milestones = Milestones::unbilled($row)->filter(fn (FreeMilestone $m) => in_array((string) $m->getKey(), $picked, true));

            if ($milestones->count() !== count($picked)) {
                throw new FreeException('changed', [], 'bill');
            }

            $lines = [...Milestones::lines($milestones), ...Milestones::lines(Milestones::addMonths($row, (array) ($data['months'] ?? []), $userId))];
            ($data['time'] ?? false) && $lines = [...$lines, ...Time::lines($row, Time::unbilled($row, $data['until'] ?? null), (bool) ($data['one_line'] ?? true), $lang)];
            $rest = ($data['rest'] ?? false) ? self::rest($row) : 0;
            $rest > 0 && $lines[] = ['words' => $row->name, 'qty' => '1', 'price_minor' => $rest, 'source' => null, 'source_ids' => null];

            if ($lines === []) {
                throw new FreeException('nothing_picked', [], 'bill');
            }

            return Invoices::draft(Business::query()->findOrFail($row->business_id), ['party_id' => (string) $row->party_id, 'project_id' => (string) $row->getKey(), 'currency' => $row->currency, 'lines' => $lines, 'form_key' => $data['form_key'] ?? null], $userId);
        });
    }
}
