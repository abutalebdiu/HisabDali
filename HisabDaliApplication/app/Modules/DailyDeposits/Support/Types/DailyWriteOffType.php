<?php

namespace App\Modules\DailyDeposits\Support\Types;

use App\Modules\DailyDeposits\Support\DailySettings;

/**
 * DB · daily_write_off (daily_write_off.v1, M38.04): what a driver owes and will never bring (আদায়-অযোগ্য): Dr 5950 bad debts (vehicle, when it is known) / Cr 1100 (driver).
 * No money moves. [To confirm with the accountant, G4.] Added by hand (batch 22).
 */
final class DailyWriteOffType extends LetOffType
{
    public function key(): string
    {
        return 'daily_write_off';
    }

    protected function accountCode(): string
    {
        return DailySettings::WRITE_OFF_ACCOUNT;
    }
}
