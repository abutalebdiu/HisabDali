<?php

namespace App\Modules\DailyDeposits\Support\Types;

use App\Modules\DailyDeposits\Support\DailySettings;

/**
 * DW · daily_waiver (daily_waiver.v1, M38.04): what a driver is let off (ছাড়): Dr 4960, income down on a line of its own (vehicle, when it is known) / Cr 1100 (driver).
 * No money moves. [To confirm with the accountant, G4.] Added by hand (batch 22).
 */
final class DailyWaiverType extends LetOffType
{
    public function key(): string
    {
        return 'daily_waiver';
    }

    protected function accountCode(): string
    {
        return DailySettings::WAIVER_ACCOUNT;
    }
}
