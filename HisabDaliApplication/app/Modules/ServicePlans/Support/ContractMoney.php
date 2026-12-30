<?php

namespace App\Modules\ServicePlans\Support;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServicePlans\Models\ContractPayment;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;

/**
 * M81.16 Money for a contract goes by hand from the buyer to the provider,
 * and the provider writes it down: the only writer of
 * service_contract_payments. A table of its own and not a service bill,
 * because a bill belongs to one finished booking, is income at once and
 * brings commission; none of the three is true here. Never more than is
 * owed; undone, never deleted. Added by hand (batch 48).
 */
final class ContractMoney
{
    /** @param array{amount_paisa: int, method: string, taken_on: string, note?: ?string, form_key: string} $data @throws ContractException|\Throwable */
    public static function take(string $businessId, string $number, array $data, User $by): ContractPayment
    {
        $payment = null;
        Contracts::under(Contracts::asked($businessId, $number), function (ServiceContract $c) use ($businessId, $data, $by, &$payment) {
            $payment = ContractPayment::query()->where('form_key', $data['form_key'])->first();

            if ($payment !== null) {
                (string) $payment->service_contract_id === (string) $c->getKey() || throw new ContractException('again');

                return;
            }

            $c->ran() || throw new ContractException('not_yet');
            $owed = $c->owed();
            $owed > 0 || throw new ContractException('nothing_owed', field: 'amount');
            $data['amount_paisa'] <= $owed || throw new ContractException('too_much', ['most' => Money::show($owed)], 'amount');
            $payment = (new ContractPayment)->forceFill($data + ['service_contract_id' => $c->getKey(), 'no' => (int) $c->payments()->max('no') + 1, 'taken_by' => $by->getKey()]);
            $payment->save();
            ContractBooks::paid($c, $payment, (string) $by->getKey());
            Contracts::audit($c, 'paid', $businessId, ['no' => $payment->no]);
            DB::afterCommit(fn () => ContractNotices::buyer($c, 'paid', '.'.$payment->no));
        });

        return $payment;
    }

    /** It was written by mistake. @throws ContractException|\Throwable */
    public static function undo(string $businessId, string $number, string $paymentId, string $why, User $by): ContractPayment
    {
        $payment = null;
        Contracts::under(Contracts::asked($businessId, $number), function (ServiceContract $c) use ($businessId, $paymentId, $why, $by, &$payment) {
            $payment = ContractPayment::query()->where('service_contract_id', $c->getKey())->findOrFail($paymentId);

            if ($payment->undone_at !== null) {
                return;
            }

            // What went back was worked out from what was paid.
            $c->backIsSettled() && throw new ContractException('undo_first');
            $payment->forceFill(['undone_at' => now(), 'undone_by' => $by->getKey(), 'undone_why' => mb_substr($why, 0, 200)])->save();
            $voucher = $payment->voucher_id === null ? null : Voucher::withoutGlobalScope('business')->find($payment->voucher_id);
            $voucher === null || $voucher->isReversed() || Vouchers::reverse($voucher, $why, (string) $by->getKey());
            self::again($c->refresh());
            Contracts::audit($c, 'undone', $businessId, ['no' => $payment->no]);
            DB::afterCommit(fn () => ContractNotices::buyer($c, 'undone', '.'.$payment->no));
        });

        return $payment;
    }

    /**
     * A payment was taken out after an early end, here or on the page of vouchers, before anything went back: what goes back is worked out
     * again from what was really paid, and the provider says again how much. Nothing left to go back = settled. The contract is locked.
     */
    public static function again(ServiceContract $c): void
    {
        if ($c->state !== ServiceContract::CANCELLED || ! $c->ran() || $c->settled_at !== null) {
            return;
        }

        $worked = max(0, $c->paid() - $c->worked());

        if ($worked === (int) $c->back_worked_paisa) {
            return;
        }

        $c->forceFill(['back_worked_paisa' => $worked, 'back_said_at' => null, 'back_agreed_at' => null, 'back_paisa' => $worked > 0 ? null : 0, 'settled_at' => $worked > 0 ? null : now()])->save();
        $worked > 0 || DB::afterCommit(fn () => ContractBooks::follow((string) $c->getKey()));
    }

    /** What was given back was written by mistake: the end is open again. @throws ContractException|\Throwable */
    public static function undoBack(string $businessId, string $number, string $why, User $by): ServiceContract
    {
        return Contracts::under(Contracts::asked($businessId, $number), function (ServiceContract $c) use ($businessId, $why, $by) {
            $c->state === ServiceContract::CANCELLED && $c->settled_at !== null && $c->back_paisa > 0 || throw new ContractException('state');
            $voucher = $c->end_voucher_id === null ? null : Voucher::withoutGlobalScope('business')->find($c->end_voucher_id);
            $voucher === null || $voucher->isReversed() || Vouchers::reverse($voucher, $why, (string) $by->getKey());
            $c->refresh()->forceFill(['end_voucher_id' => null, 'settled_at' => null, 'settled_by' => null, 'back_method' => null])->save();
            Contracts::audit($c, 'back_undone', $businessId);
            DB::afterCommit(fn () => ContractNotices::buyer($c, 'undone', '.back.'.now()->timestamp));
        });
    }
}
