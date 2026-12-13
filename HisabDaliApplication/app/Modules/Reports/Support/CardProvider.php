<?php

namespace App\Modules\Reports\Support;

use App\Models\Business;
use App\Models\User;

/**
 * M23.03 / M23.06 One dashboard card's figures. Declared in a module's
 * reports.php under 'cards' => [[..., 'provider' => SomeCard::class]]. Added by hand.
 *
 * Return by widget:
 *  - totals      ['figures' => [['label' => .., 'value' => .., 'tone' => 'good'|'bad'|null]]]  (up to 3)
 *  - amount_rows ['rows' => [['label' => .., 'amount' => .., 'sub' => ?, 'url' => ?, 'tone' => ?]]]
 *  - list        ['rows' => [['title' => .., 'sub' => .., 'url' => ?]]]
 * plus 'empty' => bool and optional 'note' (one line under the card) and 'more' (one line link text).
 * Values are display strings (Display::money etc.). With $money = false leave
 * out every amount (count-only figures allowed). Never write anything: a
 * provider reads the figure of the feature that owns it and adds no formula.
 */
interface CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array;
}
