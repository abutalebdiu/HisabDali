<?php

namespace App\Modules\SellerPayouts\Support;

use App\Models\Business;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\SellerPayouts\Models\SellerPayout;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M18.08, M18.11 Sending sellers their money: the only place that writes
 * seller_payouts. One payout has the orders of one seller at one gateway
 * whose money may go (Holds::whyNot): made as a draft, agreed to by one
 * admin, sent by another one from the company's or bank's own page, whose
 * reference is written here. This program moves no money.
 *
 * Who sends it says the gateway's settle_mode: the licensed provider that
 * keeps the money and splits off the commission, or HisabDali itself, only
 * with a written legal answer (Plan A-01, G1).
 *
 * The figures of a draft are looked at again at every step: an order with a
 * return, a complaint or a dispute meanwhile falls out, and a payout that
 * is not what was agreed to goes back to draft. Orders are locked before
 * their holds, the seller's account last. Added by hand (batch 16). Bills of
 * services paid online go the same way (M81.09, batch 23).
 */
final class Payouts
{
    /**
     * A draft for every seller with money that may go.
     *
     * @return array{made: int, no_account: int, small: int, open: int}
     */
    public static function make(?string $adminId = null): array
    {
        $done = ['made' => 0, 'no_account' => 0, 'small' => 0, 'open' => 0];

        foreach (self::ready() as $group) {
            try {
                $done[self::makeOne((string) $group->business_id, (string) $group->gateway, $adminId)]++;
            } catch (Throwable $e) {
                Log::warning('payouts.make failed', ['business_id' => (string) $group->business_id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    /** Sellers with money that may go and is in no payout yet: business_id, gateway, n, paisa. @return Collection<int, object> */
    public static function ready(): Collection
    {
        return Holds::ready()->whereNull('payout_id')->join('online_payments as p', 'p.id', '=', 'payment_holds.online_payment_id')
            // Pretend money of the time before the real keys is never sent.
            ->join('payment_gateways as g', fn ($j) => $j->on('g.key', '=', 'p.gateway')->on('g.sandbox', '=', 'p.sandbox'))->groupBy('payment_holds.business_id', 'p.gateway')
            ->orderBy('payment_holds.business_id')->orderBy('p.gateway')->toBase()->selectRaw('payment_holds.business_id, p.gateway, count(*) as n, sum(payment_holds.amount_paisa - payment_holds.refund_paisa) as paisa')->get();
    }

    /** One admin agrees. @throws PayoutException state, changed, account, empty */
    public static function approve(SellerPayout $payout, ?string $adminId): SellerPayout
    {
        $row = self::step($payout, [SellerPayout::DRAFT], function (SellerPayout $row) use ($adminId) {
            // What changed is saved and shown before anybody can agree to it.
            if (self::refresh($row)) {
                return false;
            }

            self::mustHaveAccount($row);
            $row->forceFill(['state' => SellerPayout::APPROVED, 'approved_by' => $adminId, 'approved_at' => now()])->save();
            self::audit($row, 'approved', ['net_paisa' => $row->net_paisa]);

            return true;
        });

        return $row ?? throw new PayoutException('changed');
    }

    /**
     * It was sent: every order in it is settled at once, or none.
     *
     * @throws PayoutException state, changed, account, same_person
     */
    public static function sent(SellerPayout $payout, ?string $reference, string $sentOn, ?string $adminId): SellerPayout
    {
        $row = self::step($payout, [SellerPayout::APPROVED], function (SellerPayout $row) use ($reference, $sentOn, $adminId) {
            if (PayoutSettings::get('two_people') && $adminId !== null && (string) $row->approved_by === $adminId) {
                throw new PayoutException('same_person');
            }

            if (self::refresh($row)) {
                // It is not what was agreed to any more: somebody has to agree again.
                $row->state === SellerPayout::APPROVED && $row->forceFill(['state' => SellerPayout::DRAFT, 'approved_by' => null, 'approved_at' => null])->save();

                return false;
            }

            self::mustHaveAccount($row);

            if ($row->net_paisa > 0 && blank($reference)) {
                throw new PayoutException('reference', [], 'reference');
            }

            $reference = blank($reference) ? $row->number : (string) $reference;
            $rest = $row->offset_paisa;

            foreach ($row->holds()->with(['order', 'bill.booking'])->get() as $hold) {
                $offset = min($rest, Holds::figures($hold)['net']);
                $rest -= $offset;
                Holds::release($hold, $reference, $sentOn, $adminId, $offset, (string) $row->getKey());
            }

            if ($row->offset_paisa > 0) {
                SellerLedger::offset((string) $row->business_id, $row->offset_paisa, $row->number, $adminId);
            }

            $row->forceFill(['state' => SellerPayout::SENT, 'reference' => $reference, 'sent_on' => $sentOn, 'sent_at' => now(), 'sent_by' => $adminId])->save();
            self::audit($row, 'sent', ['net_paisa' => $row->net_paisa, 'reference' => $reference]);
            PayoutNotices::tell($row->business, 'sent', (string) $row->getKey(), ['number' => $row->number, 'amount' => $row->net_paisa, 'account' => (string) $row->account?->short(), 'reference' => $reference]);

            return true;
        });

        return $row ?? throw new PayoutException('changed');
    }

    /** The orders in it can go into another one. @throws PayoutException state */
    public static function cancel(SellerPayout $payout, string $note, ?string $adminId): SellerPayout
    {
        return self::step($payout, SellerPayout::OPEN, function (SellerPayout $row) use ($note, $adminId) {
            self::close($row, $note);
            self::audit($row, 'cancelled', ['reason' => $note, 'admin' => $adminId]);

            return true;
        });
    }

    /** The job, once a day. */
    public static function run(): array
    {
        return PayoutSettings::get('auto_make') ? self::make() : [];
    }

    // -------------------------------------------------------------- inside

    private static function makeOne(string $businessId, string $gateway, ?string $adminId): string
    {
        return DB::transaction(function () use ($businessId, $gateway, $adminId) {
            Business::query()->whereKey($businessId)->lockForUpdate()->first();

            if (SellerPayout::query()->where('business_id', $businessId)->where('gateway', $gateway)->whereIn('state', SellerPayout::OPEN)->exists()) {
                return 'open';
            }

            $account = PayoutAccounts::current($businessId);

            if ($account === null || ! $account->isUsable()) {
                return 'no_account';
            }

            $holds = Holds::ready()->where('business_id', $businessId)->whereNull('payout_id')->whereHas('payment', fn ($q) => $q->where('gateway', $gateway)->where('sandbox', Gateways::row($gateway)->sandbox))->with(['order', 'bill.booking'])->orderBy('release_from')->orderBy('id')->lockForUpdate()->get()
                ->filter(fn (PaymentHold $h) => Holds::whyNot($h) === null)->values();
            $f = self::figures($businessId, $holds);

            if ($holds->isEmpty() || $f['left_paisa'] - $f['withheld_paisa'] - $f['fee_paisa'] < (int) PayoutSettings::get('min_taka') * 100) {
                return 'small';
            }

            $row = new SellerPayout;
            $row->forceFill($f + [
                'number' => self::nextNumber(), 'business_id' => $businessId, 'gateway' => $gateway, 'settle_mode' => Gateways::row($gateway)->settle_mode, 'payout_account_id' => $account->getKey(), 'made_by' => $adminId,
            ])->save();
            PaymentHold::query()->withoutGlobalScope('business')->whereKey($holds->modelKeys())->update(['payout_id' => $row->getKey(), 'updated_at' => now()]);
            self::audit($row, 'made', ['net_paisa' => $row->net_paisa, 'orders' => $row->orders]);

            return 'made';
        });
    }

    /** @param Collection<int, PaymentHold> $holds @return array<string, int> columns of seller_payouts */
    private static function figures(string $businessId, Collection $holds): array
    {
        $sum = ['left' => 0, 'withheld' => 0, 'fee' => 0, 'net' => 0];

        foreach ($holds as $hold) {
            foreach (Holds::figures($hold) as $key => $paisa) {
                $sum[$key] += $paisa;
            }
        }

        // What they owe for orders paid at the door; commission that will be kept out of held money is not in it.
        $dues = PayoutSettings::get('offset_dues') ? max(0, (int) SellerLedger::account($businessId)->balance_paisa - Holds::covers($businessId)) : 0;
        $offset = min($dues, $sum['net']);

        return ['orders' => $holds->count(), 'left_paisa' => $sum['left'], 'withheld_paisa' => $sum['withheld'], 'fee_paisa' => $sum['fee'], 'offset_paisa' => $offset, 'net_paisa' => $sum['net'] - $offset];
    }

    /** Orders that may not go any more fall out, the figures and the account are those of now. True when something is not as it was. */
    private static function refresh(SellerPayout $row): bool
    {
        $holds = $row->holds()->with(['order', 'bill.booking'])->get();
        [$go, $stay] = $holds->partition(fn (PaymentHold $h) => Holds::whyNot($h) === null);

        if ($stay->isNotEmpty()) {
            PaymentHold::query()->withoutGlobalScope('business')->whereKey($stay->modelKeys())->update(['payout_id' => null, 'updated_at' => now()]);
        }

        if ($go->isEmpty()) {
            self::close($row, (string) __('seller_payout.nothing_left', [], 'bn'));

            return true;
        }

        $account = PayoutAccounts::current((string) $row->business_id);
        $row->forceFill(self::figures((string) $row->business_id, $go->values()) + ['payout_account_id' => $account?->getKey() ?? $row->payout_account_id, 'settle_mode' => Gateways::row($row->gateway)->settle_mode]);
        $changed = $row->isDirty();
        $row->save();

        return $changed;
    }

    private static function close(SellerPayout $row, string $note): void
    {
        PaymentHold::query()->withoutGlobalScope('business')->where('payout_id', $row->getKey())->update(['payout_id' => null, 'updated_at' => now()]);
        $row->forceFill(['state' => SellerPayout::CANCELLED, 'cancelled_at' => now(), 'note' => mb_substr($note, 0, 300)])->save();
    }

    private static function mustHaveAccount(SellerPayout $row): void
    {
        if (! $row->account()->first()?->isUsable()) {
            throw new PayoutException('account');
        }
    }

    /**
     * Under the locks: the orders in it, then the payout. Null when $do said no; what it wrote stays.
     *
     * @param  list<string>  $from
     * @param  callable(SellerPayout): bool  $do
     */
    private static function step(SellerPayout $payout, array $from, callable $do): ?SellerPayout
    {
        return DB::transaction(function () use ($payout, $from, $do) {
            DB::table('seller_orders')->whereIn('id', PaymentHold::query()->withoutGlobalScope('business')->where('payout_id', $payout->getKey())->select('seller_order_id'))->orderBy('id')->lockForUpdate()->pluck('id');
            // Bills of services in it (M81.09, batch 23).
            DB::table('service_bills')->whereIn('id', PaymentHold::query()->withoutGlobalScope('business')->where('payout_id', $payout->getKey())->select('service_bill_id'))->orderBy('id')->lockForUpdate()->pluck('id');
            $row = SellerPayout::query()->lockForUpdate()->findOrFail($payout->getKey());

            if (! in_array($row->state, $from, true)) {
                throw new PayoutException('state', ['number' => $row->number, 'state' => $row->stateLabel()]);
            }

            return $do($row) ? $row : null;
        });
    }

    /** @param array<string, mixed> $meta */
    private static function audit(SellerPayout $row, string $action, array $meta): void
    {
        Audit::record('platform.payout.'.$action, $row, summary: __('seller_payout.audit.'.$action, ['number' => $row->number, 'seller' => $row->business?->name], 'bn'), meta: $meta, business: (string) $row->business_id);
    }

    /** PO-26-000001. */
    private static function nextNumber(): string
    {
        $stem = PayoutSettings::get('number_prefix').'-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('seller_payouts.number'))");
        $last = DB::table('seller_payouts')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) PayoutSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
