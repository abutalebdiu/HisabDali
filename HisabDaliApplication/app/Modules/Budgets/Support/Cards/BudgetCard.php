<?php

namespace App\Modules\Budgets\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Modules\Budgets\Support\BudgetSettings;
use App\Modules\Budgets\Support\Months;
use App\Modules\Budgets\Support\Sheet;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;

/** M23.07 Dashboard card "এই মাসের বাজেট": everything, and the headings that are fullest. Not shown while the month has no budget. Reads only. Added by hand (batch 23). */
final class BudgetCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $month = Months::now();

        // Most businesses have none: one small question, and no more.
        if (! Sheet::exists((string) $b->getKey(), $month)) {
            return ['rows' => [], 'empty' => true];
        }

        $sheet = Sheet::of($b, $month);
        $rows = array_map(fn (array $l) => self::row($l), array_slice($sheet->lines, 0, (int) BudgetSettings::get('card_rows')));

        if ($sheet->whole !== null) {
            array_unshift($rows, self::row($sheet->whole) + ['strong' => true]);
        }

        return ['rows' => $rows, 'empty' => $sheet->isEmpty(), 'note' => Months::label($month)];
    }

    private static function row(array $l): array
    {
        return ['label' => $l['label'], 'sub' => __($l['left'] < 0 ? 'budgets.card_over' : 'budgets.card_left', ['used' => Money::signed($l['used']), 'limit' => Money::show($l['limit']), 'left' => Money::show(abs($l['left']))]),
            'amount' => Display::number($l['percent']).'%', 'tone' => $l['state'] === 'ok' ? null : 'bad'];
    }
}
