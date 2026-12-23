<?php

namespace App\Modules\FreeTeam\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\FreeTeam\Models\FreeTeamPayment;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\FreeTeam\Models\FreeTeamRun;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M47.04 The only writer of free_team_runs and free_team_payments: money
 * given to one or to many of the team, all or nobody, once for a form.
 *
 *     free_team_pay: Dr 2020 or 2010 the person / Cr cash, bank or wallet
 *
 * Nobody gets more than is owed for work written here: money before the
 * work is written as money lent (M23), as with the workers of a contractor.
 * Undone by taking the voucher back. Added by hand (batch 29).
 */
final class Pays
{
    /**
     * @param  array<string, int>  $sums  person id => paisa
     * @param  array{account_id: string, day: string, key: string, reference?: ?string, note?: ?string}  $form
     *
     * @throws \App\Modules\FreeProjects\Support\FreeException|\App\Modules\Ledger\Support\PostingException nobody_paid, person, more_than_owed
     */
    public static function pay(Business $business, array $sums, array $form, string $userId): FreeTeamRun
    {
        return DB::transaction(function () use ($business, $sums, $form, $userId) {
            $id = (string) $business->getKey();
            // The same form at the same moment waits here and then finds what the first one did.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['free_team.pay.'.$id.'.'.$form['key']]);

            if (($old = FreeTeamRun::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $form['key'])->first()) !== null) {
                return $old;
            }

            $sums = array_filter($sums, fn (int $v) => $v > 0);
            $sums === [] && throw Refuse::because('nobody_paid', [], 'pay');
            // All of them first, by id: two payments to many never wait for each other the wrong way round.
            $people = FreeTeamPerson::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('id', array_keys($sums))->with('party')->orderBy('id')->lockForUpdate()->get();
            $people->count() === count($sums) || throw Refuse::because('person', [], 'pay');
            $owed = Team::balances($id, $people);

            $run = new FreeTeamRun;
            $run->forceFill(['business_id' => $id, 'paid_on' => $form['day'], 'account_id' => $form['account_id'], 'reference' => $form['reference'] ?? null, 'note' => $form['note'] ?? null, 'form_key' => $form['key'], 'created_by' => $userId])->save();

            foreach ($people as $person) {
                $key = (string) $person->getKey();
                $sums[$key] > $owed[$key]['owed'] && throw Refuse::because('more_than_owed', ['name' => $person->name(), 'owed' => Money::show($owed[$key]['owed'])], 'pay.'.$key);
                $voucher = Vouchers::create($business, 'free_team_pay', [
                    'voucher_date' => $form['day'], 'party_id' => (string) $person->party_id, 'notes' => mb_substr(implode(', ', array_filter([$form['reference'] ?? null, $form['note'] ?? null])), 0, 200) ?: null, 'meta' => ['free_team_person_id' => $key],
                ], [
                    ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, $person->account())->getKey(), 'side' => 'debit', 'amount_paisa' => $sums[$key]],
                    ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $form['account_id'], 'amount_paisa' => $sums[$key]],
                ], $userId);
                (new FreeTeamPayment)->forceFill(['business_id' => $id, 'run_id' => $run->getKey(), 'person_id' => $key, 'amount_paisa' => $sums[$key], 'voucher_id' => $voucher->getKey()])->save();
            }

            Audit::record('service.freelance.team.paid', $run, summary: __('free_team.audit.paid', ['count' => Display::number($people->count()), 'date' => Display::date($run->paid_on)], 'bn'), business: $id);

            return $run;
        });
    }

    /** One payment was a mistake: the money is back in the account and owed again. @throws \App\Modules\Vouchers\Support\VoucherException */
    public static function undo(FreeTeamPayment $payment, string $reason, string $userId): void
    {
        DB::transaction(function () use ($payment, $reason, $userId) {
            $person = People::lock($payment->person);
            $payment->refresh()->load('voucher');
            $payment->stands() || throw Refuse::because('undone');
            Vouchers::reverse($payment->voucher, $reason, $userId);
            Audit::record('service.freelance.team.payment_undone', $payment, summary: __('free_team.audit.payment_undone', ['name' => $person->name()], 'bn'), meta: ['reason' => $reason], business: (string) $payment->business_id);
        });
    }

    /** All that still stands of one time of paying. */
    public static function undoAll(FreeTeamRun $run, string $reason, string $userId): int
    {
        return DB::transaction(function () use ($run, $reason, $userId) {
            FreeTeamRun::query()->withoutGlobalScope('business')->whereKey($run->getKey())->lockForUpdate()->firstOrFail();
            $left = $run->payments()->standing()->with('person')->orderBy('person_id')->get();
            $left->isEmpty() && throw Refuse::because('undone');
            $left->each(fn (FreeTeamPayment $p) => self::undo($p, $reason, $userId));

            return $left->count();
        });
    }
}
