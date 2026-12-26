<?php

namespace App\Modules\Warranties\Support;

use App\Models\Business;
use App\Modules\Warranties\Models\Warranty;
use App\Support\Display;

/** M63.02 A warranty in words, to copy into a message: no name and no mobile of the customer. Added by hand (batch 38). */
final class WarrantyText
{
    public static function of(Business $b, Warranty $w): string
    {
        return implode("\n", array_filter([
            $b->name.': '.__('warranties.card.title'),
            $w->item?->name.($w->serial_unit_id === null && $w->qty > 1 ? ' × '.Display::number($w->qty) : ''),
            $w->unit === null ? null : __('serials.under').': '.$w->unit->label(),
            __('warranties.card.memo').': '.$w->sale?->number.', '.Display::date($w->starts_on),
            __('warranties.until', ['day' => Display::date($w->ends_on)]).' ('.__('warranties.by.'.$w->given_by).')',
            $w->replace_until === null ? null : __('warranties.replace_until', ['day' => Display::date($w->replace_until)]),
            $w->center === null ? null : __('warranties.fields.service_center_id').': '.implode(', ', array_filter([$w->center->name, $w->center->place, $w->center->phone])),
            $w->words === null ? null : __('warranties.fields.words').': '.$w->words,
        ]));
    }
}
