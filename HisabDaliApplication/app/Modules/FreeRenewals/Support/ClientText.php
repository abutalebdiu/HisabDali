<?php

namespace App\Modules\FreeRenewals\Support;

use App\Models\Business;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\FreeRenewals\Models\FreeRenewal;
use App\Modules\Notifications\Support\Render;

/** M47.05 Words for the client to copy into a mail or a message; nothing is sent by the software. Added by hand (batch 29). */
final class ClientText
{
    public static function of(FreeRenewal $renewal, Business $business, string $lang): string
    {
        $left = $renewal->daysLeft();
        $words = [
            (string) __('free_renewals.text.'.($left < 0 ? 'ended' : 'ends'), ['name' => $renewal->name, 'kind' => $renewal->kindLabel($lang), 'date' => Render::digits($renewal->ends_on->format('d-m-Y'), $lang)], $lang),
            $renewal->price_minor === null ? null : (string) __('free_renewals.text.price', ['sum' => Fx::showFull($renewal->price_minor, $renewal->price_currency, $lang), 'length' => Renewals::length($renewal->months, $lang)], $lang),
            (string) __('free_renewals.text.ask', [], $lang),
        ];

        return implode(' ', array_filter($words))."\n".$business->name;
    }
}
