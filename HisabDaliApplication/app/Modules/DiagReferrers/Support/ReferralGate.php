<?php

namespace App\Modules\DiagReferrers\Support;

use App\Models\Business;
use App\Modules\DiagReferrers\Models\DiagReferralGate;
use Illuminate\Support\Facades\DB;

/**
 * M77.03 May a diagnostic centre reckon money for a doctor who sent a
 * patient? The code of the BMDC (4.3.1) forbids doctors to take it, and
 * whether a law punishes it a lawyer has to say. So the answer is no for
 * everybody until a super admin has written the opinion down on
 * /admin/referral_fees (ReferralGates). Asked by every step that sets a rate
 * or reckons, not only by the pages. What is owed already can be given or
 * taken back without it. Added by hand (batch 45).
 */
final class ReferralGate
{
    public const SOURCE = 'https://www.bmdc.org.bd/docs/EthicsBookMakeupfinal.pdf';

    public static function open(Business $b): bool
    {
        return in_array('M77', $b->enabledModules(), true) && self::row() !== null;
    }

    /** @throws ReferralException shut */
    public static function assertOpen(Business $b): DiagReferralGate
    {
        return (in_array('M77', $b->enabledModules(), true) ? self::row() : null) ?? throw new ReferralException('shut');
    }

    /** Inside a transaction the row is held until it ends, so shutting waits for a reckoning that is being written, and one that begins later sees it shut. */
    public static function row(): ?DiagReferralGate
    {
        return DiagReferralGate::query()->notShut()->when(DB::transactionLevel() > 0, fn ($q) => $q->sharedLock())->first();
    }
}
