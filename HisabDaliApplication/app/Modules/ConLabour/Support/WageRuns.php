<?php

namespace App\Modules\ConLabour\Support;

use App\Models\Business;
use App\Modules\ConLabour\Models\ConWageRun;
use App\Modules\ConLabour\Models\ConWageRunRow;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Labour\Support\WageOverpaid;
use App\Modules\Labour\Support\WagePosting;
use App\Modules\Ledger\Support\Money;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M45.03 Wages paid, to one or to many at once: for each person a wage
 * payment of M07 (Dr 2020 the worker / Cr the account), all or none, once
 * for a form_key. More than is owed is refused: M07 has no advance of its
 * own and that of M79 is for employees only, so money before the work is
 * written as money lent (M23). Added by hand (batch 28).
 */
final class WageRuns
{
    /**
     * @param  array<string, int>  $sums  party id => paisa
     * @param  array{account_id: string, day: string, key: string, note?: ?string, project_id?: ?string}  $form
     *
     * @throws LabourException|\App\Modules\Ledger\Support\PostingException
     */
    public static function pay(Business $business, array $sums, array $form, string $userId): ConWageRun
    {
        return DB::transaction(function () use ($business, $sums, $form, $userId) {
            $id = (string) $business->getKey();
            Once::hold($id, $form['key']);

            if (($old = ConWageRun::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $form['key'])->first()) !== null) {
                return $old;
            }

            $sums = array_filter($sums, fn (int $v) => $v > 0);
            $sums === [] && throw new LabourException('nobody_paid', [], 'pay');
            // All of them first, by id: two payments to many never wait for each other the wrong way round.
            $workers = Worker::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('party_id', array_keys($sums))->with('party')->orderBy('id')->lockForUpdate()->get();
            $workers->count() === count($sums) || throw new LabourException('not_worker', [], 'pay');

            $run = new ConWageRun;
            $run->forceFill(['business_id' => $id, 'project_id' => $form['project_id'] ?? null, 'paid_on' => $form['day'], 'account_id' => $form['account_id'], 'note' => $form['note'] ?? null, 'form_key' => $form['key'], 'created_by' => $userId])->save();

            foreach ($workers as $worker) {
                $partyId = (string) $worker->party_id;
                $payment = new WagePayment(['notes' => $form['note'] ?? null]);
                $payment->forceFill(['business_id' => $id, 'party_id' => $partyId, 'paid_on' => $form['day'], 'amount_paisa' => $sums[$partyId], 'account_id' => $form['account_id'], 'created_by' => $userId]);
                $payment->setRelation('party', $worker->party);

                try {
                    WagePosting::pay($payment);
                } catch (WageOverpaid) {
                    throw new LabourException('more_than_owed', ['name' => $worker->name(), 'owed' => Money::show(max(0, WageBook::shown($id, [$partyId])[$partyId] ?? 0))], 'pay.'.$partyId);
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

    /** All that still stands of one time of paying. */
    public static function undoAll(ConWageRun $run, string $reason): int
    {
        return DB::transaction(function () use ($run, $reason) {
            ConWageRun::query()->withoutGlobalScope('business')->whereKey($run->getKey())->lockForUpdate()->firstOrFail();
            $left = $run->rows()->with('payment')->get()->pluck('payment')->filter(fn (WagePayment $p) => ! $p->isReversed());
            $left->isEmpty() && throw new LabourException('payment_undone');
            $left->each(fn (WagePayment $p) => self::undo($p, $reason));

            return $left->count();
        });
    }
}
