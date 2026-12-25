<?php

namespace App\Modules\MyBills\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Reports\Support\ReportAccess;

/** M56.01 Bills to pay for the page of today and the calendar, late ones too. No sums. Added by hand (batch 34). */
final class Today
{
    /** @return list<array{day: string, time: ?string, title: string, url: string, late: bool, kind: string}> */
    public static function rows(Business $b, User $u, string $until): array
    {
        if (! ReportAccess::holds($b, $u, 'home.assistant.bill.view')) {
            return [];
        }

        return array_map(fn (object $r) => ['day' => $r->day, 'time' => null, 'title' => (string) __('my_bills.today', ['name' => $r->title]), 'url' => $r->url, 'late' => $r->late, 'kind' => 'bill'], BillList::until($b, $until, self::loans($b, $u)));
    }

    /** May this person see what is borrowed? */
    public static function loans(Business $b, User $u): bool
    {
        return ReportAccess::holds($b, $u, 'core.ledger.loan.view');
    }
}
