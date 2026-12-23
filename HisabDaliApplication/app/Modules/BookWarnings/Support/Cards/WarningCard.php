<?php

namespace App\Modules\BookWarnings\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Modules\BookWarnings\Support\WarningAccess;
use App\Modules\BookWarnings\Support\WarningSettings;
use App\Modules\BookWarnings\Support\WarningText;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;

/** M36.06 Dashboard card "মিলিয়ে দেখুন": the newest things to look at, of those the person may see. Not shown when there are none. Reads only. Added by hand (batch 24). */
final class WarningCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $kinds = WarningAccess::of($b, $u);
        $open = fn () => BookWarning::withoutGlobalScope('business')->where('book_warnings.business_id', $b->getKey())->whereIn('kind', $kinds)->open();
        $rows = $kinds === [] ? collect() : $open()->orderByDesc('found_at')->orderByDesc('amount_paisa')->limit((int) WarningSettings::get('card_rows'))->get();

        if ($rows->isEmpty()) {
            return ['rows' => [], 'empty' => true];
        }

        WarningText::load($rows);
        $count = $open()->count();

        return [
            'rows' => $rows->map(fn (BookWarning $w) => ['label' => WarningText::name($w), 'sub' => __('book_warnings.kinds.'.$w->kind), 'amount' => $w->amount_paisa > 0 ? Money::show($w->amount_paisa) : null, 'url' => route('panel.book_warnings.index').'#w-'.$w->getKey()])->all(),
            'empty' => false,
            'note' => trans_choice('book_warnings.card_note', $count, ['count' => Display::number($count)]),
        ];
    }
}
