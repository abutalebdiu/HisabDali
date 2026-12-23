<?php

namespace App\Modules\ConBills\Support;

use App\Models\Business;
use App\Modules\ConBills\Models\ConDeduction;
use App\Modules\ConBills\Models\ConMoneyEntry;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M45.05 VAT and income tax that clients took off: the papers that are
 * still missing, and what becomes of the sums that stand apart on 1180 and
 * 1185. Settled rows are taken whole, one line for each project, so that a
 * cost stands at its own project. How they are to be treated the accountant
 * says. Added by hand (batch 28).
 */
final class Deductions
{
    /** What the signed in member may see, of payments that stand. @return Builder<ConDeduction> */
    public static function seen(Business $business): Builder
    {
        return ConDeduction::query()->withoutGlobalScope('business')->where('con_deductions.business_id', $business->getKey())->standing()->whereIn('project_id', Projects::seen($business)->select('con_projects.id'));
    }

    /** The number and day of the client's paper, and whether it is in hand. @param array{no: ?string, on: ?string, got: bool} $data */
    public static function paper(ConDeduction $deduction, array $data, string $userId): void
    {
        DB::transaction(function () use ($deduction, $data, $userId) {
            $row = ConDeduction::query()->withoutGlobalScope('business')->whereKey($deduction->getKey())->lockForUpdate()->firstOrFail();
            $had = $row->hasPaper();
            $row->forceFill(['paper_no' => $data['no'], 'paper_on' => $data['on'], 'paper_got_at' => $data['got'] ? ($row->paper_got_at ?? now()) : null, 'paper_got_by' => $data['got'] ? ($row->paper_got_by ?? $userId) : null])->save();

            if ($had !== $data['got']) {
                Audit::record('service.contractor.deduction.paper', $row, summary: __('con_bills.audit.paper_'.($data['got'] ? 'got' : 'missing'), ['kind' => __('con_bills.deduction.'.$row->kind, [], 'bn'), 'project' => $row->project->name], 'bn'), business: (string) $row->business_id);
            }
        });
    }

    /**
     * Rows of one kind that stood apart are used in a return, or given up.
     *
     * @param  list<string>  $ids
     * @param  string  $to  cost (5996) or owner (3020: the owner's own tax)
     *
     * @throws BillException pick, settled, owner_tax
     */
    public static function settle(Business $business, string $kind, array $ids, string $to, string $day, ?string $note, string $formKey, string $userId): ConMoneyEntry
    {
        $key = ConBooks::key($formKey);

        return DB::transaction(function () use ($business, $kind, $ids, $to, $day, $note, $key, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['con.settle:'.$business->getKey()]);
            $before = ConMoneyEntry::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first();

            if ($before !== null) {
                return $before->kind === $kind.'_settled' ? $before : throw new BillException('form');
            }

            $to !== 'owner' || $kind === 'tax' || throw new BillException('owner_tax', [], 'to');
            $rows = self::seen($business)->where('kind', $kind)->whereIn('con_deductions.id', $ids)->get();
            // The projects first and in one order, as everybody who writes here.
            ConProject::query()->withoutGlobalScope('business')->whereIn('id', $rows->pluck('project_id')->unique()->all())->orderBy('id')->lockForUpdate()->get(['id']);
            $rows = self::seen($business)->where('kind', $kind)->whereIn('con_deductions.id', $ids)->with(['project', 'entry'])->orderBy('con_deductions.id')->lockForUpdate()->get();
            $rows->isNotEmpty() && $rows->count() === count(array_unique($ids)) || throw new BillException('pick', [], 'ids');
            $rows->contains(fn (ConDeduction $d) => $d->treat !== BillSettings::APART || $d->settled_entry_id !== null) && throw new BillException('settled', [], 'ids');
            $last = $rows->max(fn (ConDeduction $d) => $d->entry->day->toDateString());
            $day >= $last || throw new BillException('before_taken', ['day' => Display::date(CarbonImmutable::parse($last))], 'day');

            $sum = (int) $rows->sum('amount_paisa');
            $entry = new ConMoneyEntry;
            $entry->forceFill(['id' => $entry->newUniqueId(), 'business_id' => $business->getKey(), 'project_id' => $rows->pluck('project_id')->unique()->count() === 1 ? $rows->first()->project_id : null, 'kind' => $kind.'_settled', 'day' => $day, 'amount_paisa' => $sum, 'note' => $note, 'form_key' => $key, 'created_by' => $userId]);
            $lines = [];

            foreach ($rows->groupBy('project_id') as $of) {
                [$paisa, $operation, $name] = [(int) $of->sum('amount_paisa'), (string) $of->first()->project->operation_id, $of->first()->project->name];
                $lines[] = ConBooks::line($business, $to === 'owner' ? ConBooks::OWNER : ConBooks::TAKEN, 'debit', $paisa, $name, $operation);
                $lines[] = ConBooks::line($business, ConBooks::APART[$kind], 'credit', $paisa, $name, $operation);
            }

            $voucher = ConBooks::write($business, 'con_settle', null, $day, $lines, $userId, $note, ['con_entry_id' => (string) $entry->getKey(), 'for' => $entry->kind, 'to' => $to], $key);
            $entry->forceFill(['voucher_id' => $voucher->getKey()])->save();
            ConDeduction::query()->withoutGlobalScope('business')->whereKey($rows->modelKeys())->update(['settled_entry_id' => $entry->getKey(), 'updated_at' => now()]);

            return $entry->setRelation('voucher', $voucher);
        });
    }
}
