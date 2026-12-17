<?php

namespace App\Modules\Quotations\Support;

use App\Models\Business;
use App\Modules\Quotations\Models\Quotation;
use App\Support\Display;
use Illuminate\Support\Facades\URL;

/**
 * M12.07 What is sent to the customer: the print page's data (through the
 * M12.08 layout, doc type "quotation"), the signed share link (like the
 * sales memo, M12.04) and the SMS text the user sees before sending.
 * Added by hand.
 */
final class QuotationPaper
{
    /**
     * Everything the print page needs.
     *
     * @return array<string, mixed>
     */
    public static function data(Quotation $quotation, ?string $paper = null): array
    {
        $business = Business::query()->findOrFail($quotation->business_id);
        $layout = Bridges::layout($business, 'quotation', $paper);
        $lang = (string) $layout['language'];
        $isOrder = $quotation->isOrder();

        return [
            'quotation' => $quotation,
            'lines' => $quotation->lines()->with(['unit'])->get(),
            'layout' => $layout,
            'lang' => $lang,
            'title' => __($isOrder ? 'quotations.print.title_order' : 'quotations.print.title_'.$quotation->doc_kind, [], $lang),
            'docNumber' => Bridges::num($layout, $quotation->displayNumber()),
            'docDate' => Bridges::num($layout, ($isOrder && $quotation->ordered_on ? $quotation->ordered_on : $quotation->quote_date)->format('d-m-Y')),
            'showVat' => (int) $quotation->vat_paisa > 0,
            'advance' => $isOrder ? Quotations::advancePaisa($quotation) : 0,
        ];
    }

    /** A signed link that opens the quotation without signing in until it expires. */
    public static function link(Quotation $quotation): string
    {
        $days = (int) QuotationSettings::get('link_days');

        return URL::temporarySignedRoute('quotations.public', now()->addDays($days), ['quotation' => $quotation->getKey()]);
    }

    /** The SMS text the preview starts with (the user may change it). */
    public static function smsText(Business $business, Quotation $quotation, ?string $link = null): string
    {
        $text = __('quotations.send.sms_text', [
            'business' => $business->name,
            'kind' => __($quotation->isOrder() ? 'quotations.print.title_order' : 'quotations.print.title_'.$quotation->doc_kind),
            'number' => $quotation->displayNumber(),
            'total' => \App\Modules\Ledger\Support\Money::show($quotation->grandPaisa()),
            'date' => Display::date($quotation->valid_until),
        ]);

        return trim($text.($link ? ' '.$link : ''));
    }
}
