<?php

namespace App\Modules\ConLabour\Support;

use App\Models\Business;
use App\Modules\ConLabour\Models\ConLabourAdvance;
use App\Modules\ConLabour\Models\ConWageRun;
use App\Modules\ConLabour\Models\ConWageRunRow;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Labour\Support\WageOverpaid;
use App\Modules\Labour\Support\WagePosting;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Money;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M45.03 Wages paid, to one or to many at once: for each person a wage
 * payment of M07 (Dr 2020 the worker / Cr the account), all or none, once
 * for a form_key. More than is owed is refused: money before the work is an
 * advance (WorkerAdvances), and of it so much as is told is taken off the
 * wages here (Dr 2020 / Cr 1110). Added by hand (batch 28, batch 29).
 */
final class WageRuns
{
    /**
     * @param  array<string, int>  $sums  party id => paisa
     * @param  array{account_id: string, day: string, key: string, note?: ?string, project_id?: ?string}  $form
     * @param  array<string, int>  $off  party id => paisa taken off his advance, besides the money
     *
     * @throws LabourException|\App\Modules\Ledger\Support\PostingException
     */
    public static function pay(Business $business, array $sums, array $form, string $userId, array $off = []): ConWageRun
    {
        return DB::transaction(function () use ($business, $sums, $form, $userId, $off) {
            $id = (string) $business->getKey();
            Once::hold($id, $form['key']);

            if (($old = ConWageRun::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $form['key'])->first()) !== null) {
                return $old;
            }

            $sums = array_filter($sums, fn (int $v) => $v > 0);
            $off = array_filter($off, fn (int $v) => $v > 0);
            $sums += array_fill_keys(array_keys($off), 0);
            $sums === [] && throw new LabourException('nobody_paid', [], 'pay');
            // All of them first, by id: two payments to many never wait for each other the wrong way round.
            BooksLock::take($id); // batch 47: before the workers
            $workers = Worker::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('party_id', array_keys($sums))->with('party')->orderBy('id')->lockForUpdate()->get();
            $workers->count() === count($sums) || throw new LabourException('not_worker', [], 'pay');

            $run = new ConWageRun;
            $run->forceFill(['business_id' => $id, 'project_id' => $form['project_id'] ?? null, 'paid_on' => $form['day'], 'account_id' => $form['account_id'], 'note' => $form['note'] ?? null, 'form_key' => $form['key'], 'created_by' => $userId])->save();

            foreach ($workers as $worker) {
                $partyId = (string) $worker->party_id;
                $more = fn () => new LabourException('more_than_owed', ['name' => $worker->name(), 'owed' => Money::show(max(0, WageBook::shown($id, [$partyId])[$partyId] ?? 0))], 'pay.'.$partyId);

                if (isset($off[$partyId])) {
                    $off[$partyId] + $sums[$partyId] > WageBook::owedTo($id, $partyId) && throw $more();
                    WorkerAdvances::take($run, $worker, $off[$partyId], $userId);
                }

                if ($sums[$partyId] === 0) {
                    continue;
                }

                $payment = new WagePayment(['notes' => $form['note'] ?? null]);
                $payment->forceFill(['business_id' => $id, 'party_id' => $partyId, 'paid_on' => $form['day'], 'amount_paisa' => $sums[$partyId], 'account_id' => $form['account_id'], 'created_by' => $userId]);
                $payment->setRelation('party', $worker->party);

                try {
                    WagePosting::pay($payment);
                } catch (WageOverpaid) {
                    throw $more();
                }

                (new ConWageRunRow)->forceFill(['business_id' => $id, 'run_id' => $run->getKey(), 'wage_payment_id' => $payment->getKey()])->save();
            }

            Audit::record('service.contractor.labour.paid', $run, summary: __('con_labour.audit.paid', ['count' => Display::number($workers->count()), 'date' => Display::date($run->paid_on)], 'bn'), business: $id);

            return $run;
        });
    }

    /** One payment was a mistake: the money is back in the account and owed again. @throws LabourException|\App\Modules\Ledger\Support\PostingException */
    public static function undo(WagePayment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason) {
            $row = WagePayment::query()->withoutGlobalScope('business')->whereKey($payment->getKey())->with('party')->lockForUpdate()->firstOrFail();
            $row->isReversed() && throw new LabourException('payment_undone');
            $row->isLinked() && throw new LabourException('payment_linked');
            WagePosting::reversePayment($row, $reason);
            Audit::record('service.contractor.labour.payment_undone', $row, summary: __('con_labour.audit.payment_undone', ['name' => (string) $row->party?->name], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
        });
    }

    /** All that still stands of one time of paying, also what was taken off advances. @return int people */
    public static function undoAll(ConWageRun $run, string $reason, ?string $userId = null): int
    {
        return DB::transaction(function () use ($run, $reason, $userId) {
            ConWageRun::query()->withoutGlobalScope('business')->whereKey($run->getKey())->lockForUpdate()->firstOrFail();
            $left = $run->rows()->with('payment')->get()->pluck('payment')->filter(fn (WagePayment $p) => ! $p->isReversed());
            $off = $run->advances()->whereNull('undone_at')->get();
            $left->isEmpty() && $off->isEmpty() && throw new LabourException('payment_undone');
            $left->each(fn (WagePayment $p) => self::undo($p, $reason));
            $off->each(fn (ConLabourAdvance $a) => WorkerAdvances::undo($a, $reason, $userId ?? (string) auth()->id()));

            return $left->toBase()->map(fn (WagePayment $p) => (string) $p->party_id)->merge($off->map(fn (ConLabourAdvance $a) => (string) $a->party_id))->unique()->count();
        });
    }
}
