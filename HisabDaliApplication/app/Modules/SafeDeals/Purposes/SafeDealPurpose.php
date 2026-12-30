<?php

namespace App\Modules\SafeDeals\Purposes;

use App\Modules\Classifieds\Models\Ad;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Purposes\Purpose;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Support\SafeDealMoney;
use App\Modules\SafeDeals\Support\SafeDealNotices;

/** M80.18 The buyer of a safe deal paid online: the money waits at the payment company until the deal is over; what comes for one that ended meanwhile, or twice, goes back. Added by hand (batch 48). */
final class SafeDealPurpose implements Purpose
{
    /** @var array<string, ?SafeDeal> by the payment's id, within one page */
    private array $found = [];

    public function lock(OnlinePayment $payment): void
    {
        $adId = SafeDeal::query()->whereKey($payment->about_id)->value('ad_id');

        // The ad before its deal, like every step.
        $adId === null || Ad::query()->whereKey($adId)->lockForUpdate()->first(['id']);
        SafeDeal::query()->whereKey($payment->about_id)->lockForUpdate()->first(['id']);
    }

    public function received(OnlinePayment $payment): int
    {
        return SafeDealMoney::received($payment);
    }

    public function about(OnlinePayment $payment): string
    {
        return (string) $this->deal($payment)?->number;
    }

    public function backUrl(OnlinePayment $payment): string
    {
        $number = $this->deal($payment)?->number;

        return $number === null ? route('account.safe_deals.index') : route('account.safe_deals.show', $number);
    }

    public function adminUrl(OnlinePayment $payment): ?string
    {
        $number = $this->deal($payment)?->number;

        return $number === null ? null : route('admin.safe_deals.show', $number);
    }

    public function mobile(OnlinePayment $payment): string
    {
        return (string) preg_replace('/^\+88/', '', (string) $this->deal($payment)?->buyer?->mobile);
    }

    public function tellRefund(PaymentRefund $refund, string $what): void
    {
        $deal = $this->deal($refund->payment);

        $deal === null || SafeDealNotices::tell($deal, SafeDeal::BUYER, $what, [], '.'.$refund->getKey());
    }

    private function deal(OnlinePayment $payment): ?SafeDeal
    {
        return $this->found[(string) $payment->getKey()] ??= SafeDeal::query()->with('buyer')->find($payment->about_id);
    }
}
