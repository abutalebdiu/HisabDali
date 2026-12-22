<?php

namespace App\Modules\AiCredits\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\AiCredits\Models\AiCreditEntry;
use App\Modules\AiCredits\Models\AiCreditOrder;
use App\Modules\AiCredits\Models\AiCreditPack;
use App\Modules\AiCredits\Models\AiCreditPayment;
use App\Modules\AiCredits\Support\AiCreditOrders;
use App\Modules\AiCredits\Support\AiCreditWallet;

/** Shared rows of the AI credit tests (M32.07). Added by hand. */
trait AiCreditTestSetup
{
    protected function pack(int $credits = 100, int $bonus = 0, int $paisa = 10000, string $status = AiCreditPack::ACTIVE): AiCreditPack
    {
        $pack = new AiCreditPack(['name_bn' => $credits.' ক্রেডিট', 'name_en' => $credits.' credits', 'credits' => $credits, 'bonus_credits' => $bonus, 'sort' => 0]);
        $pack->forceFill(['price_paisa' => $paisa, 'status' => $status])->save();

        return $pack;
    }

    protected function order(Business $business, User $user, ?AiCreditPack $pack = null, int $quantity = 1): AiCreditOrder
    {
        return AiCreditOrders::place($business, $pack ?? AiCreditPack::query()->where('status', AiCreditPack::ACTIVE)->first() ?? $this->pack(), $quantity, (string) $user->getKey());
    }

    protected function payment(AiCreditOrder $order, User $user, string $txn = 'BK9ABC1234'): AiCreditPayment
    {
        return AiCreditOrders::pay($order, [
            'method' => 'bkash', 'sender_account' => '+8801711000001', 'txn_id' => $txn,
            'amount_paid_paisa' => (int) $order->total_paisa, 'paid_on' => now('Asia/Dhaka')->toDateString(),
        ], null, (string) $user->getKey());
    }

    /** Credit put in the wallet without an order, for the tests of using it. */
    protected function credit(Business $business, int $credits): void
    {
        AiCreditWallet::add($business, $credits, AiCreditEntry::GRANT, $business, null, 'পরীক্ষা');
    }
}
