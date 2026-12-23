<?php

namespace App\Modules\ConLabour\Support;

use App\Models\Business;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M45.03 The workers and gang leaders of a contractor: the same list as the
 * farm's (labour_workers, one row for a party with the role worker), with a
 * trade of the building site in its skill. Added by hand (batch 28).
 */
final class Workers
{
    /**
     * A new person, or with $same the party that has the mobile already.
     *
     * @param  array{name: string, mobile?: ?string, trade: string, rate?: ?int, note?: ?string}  $data
     *
     * @throws LabourException mobile_taken, already_worker
     */
    public static function add(Business $business, array $data, string $userId, bool $same = false): Worker
    {
        return DB::transaction(function () use ($business, $data, $userId, $same) {
            $party = blank($data['mobile'] ?? null) ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('mobile', $data['mobile'])->where('status', Party::ACTIVE)->lockForUpdate()->first();

            if ($party !== null) {
                Worker::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $party->getKey())->exists()
                    && throw new LabourException('already_worker', ['name' => $party->name], 'mobile');
                $same || throw new LabourException('mobile_taken', ['name' => $party->name], 'same');
            } else {
                $party = new Party(['name' => $data['name'], 'mobile' => $data['mobile'] ?? null]);
                $party->forceFill(['business_id' => $business->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: __('workers.audit_party_created', ['name' => $party->name], 'bn'), meta: ['roles' => ['worker']], business: $business);
            }

            $party->roles()->where('role_key', 'worker')->exists() || $party->roles()->create(['role_key' => 'worker']);
            $worker = new Worker(['skill' => $data['trade'], 'note' => $data['note'] ?? null]);
            $worker->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'daily_rate_paisa' => $data['rate'] ?? null, 'created_by' => $userId])->save();
            $worker->setRelation('party', $party);
            Audit::record('service.contractor.labour.worker_added', $worker, summary: __('con_labour.audit.worker_added', ['name' => $party->name, 'trade' => ConLabourSettings::tradeLabel($data['trade'], 'bn')], 'bn'), business: $business);

            return $worker;
        });
    }

    /** @param array{name: string, mobile?: ?string, trade: string, rate?: ?int, note?: ?string} $data @throws LabourException mobile_taken_other */
    public static function change(Worker $worker, array $data): Worker
    {
        return DB::transaction(function () use ($worker, $data) {
            $party = Party::query()->withoutGlobalScope('business')->whereKey($worker->party_id)->lockForUpdate()->firstOrFail();
            $other = blank($data['mobile'] ?? null) ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $worker->business_id)->where('mobile', $data['mobile'])->where('status', Party::ACTIVE)->whereKeyNot($party->getKey())->first();
            $other === null || throw new LabourException('mobile_taken_other', ['name' => $other->name], 'mobile');
            $party->fill(['name' => $data['name'], 'mobile' => $data['mobile'] ?? null])->save();
            $party->wasChanged() && Audit::record('core.party.party.updated', $party, changes: Audit::diff($party), business: (string) $worker->business_id);

            $rate = (int) $worker->daily_rate_paisa;
            $worker->fill(['skill' => $data['trade'], 'note' => $data['note'] ?? null])->forceFill(['daily_rate_paisa' => $data['rate'] ?? null])->save();
            $worker->setRelation('party', $party);
            $rate === (int) $worker->daily_rate_paisa || Audit::record('service.contractor.labour.rate_changed', $worker, summary: __('con_labour.audit.rate', ['name' => $party->name, 'kind' => __('con_labour.fields.rate', [], 'bn')], 'bn'), business: (string) $worker->business_id);

            return $worker;
        });
    }

    /** Off the lists, or back on them; what was written stays. @throws LabourException has_balance */
    public static function archive(Worker $worker, bool $away): void
    {
        DB::transaction(function () use ($worker, $away) {
            $row = Worker::query()->withoutGlobalScope('business')->whereKey($worker->getKey())->lockForUpdate()->firstOrFail();

            if ($away && WageBook::owedTo((string) $row->business_id, (string) $row->party_id) !== 0) {
                $shown = WageBook::shown((string) $row->business_id, [(string) $row->party_id])[(string) $row->party_id] ?? 0;
                throw new LabourException('has_balance', ['name' => $worker->name(), 'sum' => Money::show(abs($shown))]);
            }

            if ($away && ($out = WorkerAdvances::left((string) $row->business_id, [(string) $row->party_id])[(string) $row->party_id] ?? 0) > 0) {
                throw new LabourException('has_advance', ['name' => $worker->name(), 'sum' => Money::show($out)]);
            }

            $row->forceFill(['archived_at' => $away ? now() : null])->save();
            Audit::record('service.contractor.labour.worker_'.($away ? 'archived' : 'restored'), $row, summary: __('con_labour.audit.'.($away ? 'archived' : 'restored'), ['name' => $worker->name()], 'bn'), business: (string) $row->business_id);
        });
    }

    /** On the list, by name. @return Collection<string, Worker> by party id */
    public static function active(Business $business): Collection
    {
        return Worker::query()->withoutGlobalScope('business')->where('labour_workers.business_id', $business->getKey())->active()->with('party')->get()
            ->sortBy(fn (Worker $w) => $w->name())->keyBy(fn (Worker $w) => (string) $w->party_id);
    }

    /** For a picker, gang leaders first. @return array<string, string> party id => name */
    public static function options(Business $business): array
    {
        return self::active($business)->sortBy(fn (Worker $w) => [$w->skill === 'sardar' ? 0 : 1, $w->name()])
            ->map(fn (Worker $w) => $w->name().' · '.ConLabourSettings::tradeLabel($w->skill))->all();
    }
}
