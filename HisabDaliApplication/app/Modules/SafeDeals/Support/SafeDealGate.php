<?php

namespace App\Modules\SafeDeals\Support;

use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\SafeDeals\Models\SafeDealOpinion;
use Illuminate\Support\Facades\DB;

/**
 * M80.18 May two people make a safe deal here? HisabDali may hold no money of
 * anybody (Payment and Settlement Systems Act 2024, section 4), and whether a
 * licensed company may keep it for private sellers a lawyer or Bangladesh Bank
 * has to say in writing. So the answer is no for everybody until a super admin
 * wrote that down (SafeDealGates), somebody typed the sums and switched it on,
 * and a payment company is there that itself keeps the money and pays it out.
 * Asked by every step that begins something, not only by the pages. Added by
 * hand (batch 48).
 */
final class SafeDealGate
{
    /** Section 4(2), 6(1)(gha), 37(1). */
    public const ACT = 'https://bdlaws.minlaw.gov.bd/act-details-1496.html';

    /** PSD Circular 10/2023, Guidelines for Merchant Acquiring and Escrow Services 2023. */
    public const CIRCULAR = 'https://www.bb.org.bd/mediaroom/circulars/psd/sep262023psd10.pdf';

    public static function open(): bool
    {
        return ! self::stopped() && self::missing() === [];
    }

    /** @throws SafeDealException shut */
    public static function assertOpen(): void
    {
        self::open() || throw new SafeDealException('shut');
    }

    /** The opinion was taken back, or the switch is off: what has no money yet ends. A company that does not answer today ends nothing. */
    public static function stopped(): bool
    {
        return self::row() === null || ! SafeDealSettings::get('on');
    }

    /** Inside a transaction the row is held until it ends, so shutting waits for a deal that is being made, and one that begins later sees it shut. */
    public static function row(): ?SafeDealOpinion
    {
        return SafeDealOpinion::query()->notShut()->when(DB::transactionLevel() > 0, fn ($q) => $q->sharedLock())->first();
    }

    /** What stands between the switch and "on" (lang safe_deals_admin.missing.*). @param array<string, mixed>|null $with settings that are about to be saved @return list<string> */
    public static function missing(?array $with = null): array
    {
        $s = $with ?? SafeDealSettings::all();

        return array_keys(array_filter([
            'opinion' => self::row() === null,
            'company' => self::ways() === [],
            'limits' => (int) $s['min_taka'] < 1 || (int) $s['max_taka'] < (int) $s['min_taka'],
            'fee' => $s['fee_on'] && ((int) $s['fee_bp'] < 1 || ! in_array($s['fee_by'], ['buyer', 'seller'], true)),
        ]));
    }

    /** Payment companies that keep the money themselves until it goes to the seller. One whose money HisabDali would pass on is never enough. @return list<string> */
    public static function ways(?int $paisa = null): array
    {
        return array_values(array_filter(Gateways::forOrder($paisa), self::keeps(...)));
    }

    /** This company itself keeps the money and pays it out. */
    public static function keeps(string $key): bool
    {
        $row = Gateways::row($key);

        return $row->settle_mode === Gateways::PROVIDER && $row->holds_money;
    }
}
