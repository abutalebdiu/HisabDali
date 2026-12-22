<?php

namespace App\Modules\ShopOrders\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\PrintTemplates\Support\PrintTemplateSettings;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Models\SellerOrderLine;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vat\Support\VatLines;
use App\Modules\Vat\Support\VatSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M17.05 The paper of one seller's part of an order, the same for the buyer
 * (their order page) and the seller (the panel). Added by hand (batch 13).
 *
 * Once the goods are sold it is the invoice and carries the number of the
 * sale in the seller's books; before that it is an order slip that says it
 * is not a paid invoice; an order that was refused, called off or came back
 * has none. It prints on the seller's own print template (M12.08, document
 * "invoice"), but in the language of the page. The owner's own mobile is
 * never shown to buyers: only a phone the seller put on the template, the
 * memo or the store page. No cost and no profit is read here.
 */
final class OrderInvoice
{
    public static function exists(SellerOrder $part): bool
    {
        return ! $part->isLost() && $part->state !== SellerOrder::UNPAID;
    }

    /**
     * @return array<string, mixed> layout, sold, reversed, title, docNumber, docDate, part, order, rows, sums, vat_inside_paisa, returned
     */
    public static function for(SellerOrder $part, ?string $paper = null): array
    {
        $part->loadMissing(['lines.unit', 'shopOrder', 'business']);
        /** @var Business $business */
        $business = $part->business;
        $sale = $part->sale_voucher_id === null ? null : Voucher::withoutGlobalScope('business')->where('business_id', $part->business_id)->find($part->sale_voucher_id);
        $sold = $part->isSold() && $sale !== null;
        $layout = self::layout($business, $sold, $paper);
        $vat = $sold ? VatLines::sums(VoucherLine::withoutGlobalScope('business')->where('voucher_id', $sale->getKey())->get()) : ['inclusive' => 0];

        return [
            'layout' => $layout,
            'lang' => $layout['language'],
            'sold' => $sold,
            'reversed' => $sold && ! $sale->isPosted(),
            'title' => __($sold ? 'order_invoice.title' : 'order_invoice.slip'),
            'docNumber' => (string) ($sold ? $sale->number : $part->number),
            'docDate' => ($sold ? $sale->voucher_date : $part->placed_at->copy()->timezone('Asia/Dhaka'))->format('d/m/Y'),
            'part' => $part,
            'order' => $part->shopOrder,
            'rows' => $part->takenLines()->map(fn (SellerOrderLine $l) => [
                'name' => $l->title(), 'qty' => $l->qtyText(), 'rate_paisa' => (int) $l->rate_paisa, 'amount_paisa' => (int) $l->amount_paisa,
            ])->all(),
            // VAT inside the prices is only told; VAT on top is a row of its own and in the total.
            'vat_inside_paisa' => (int) $vat['inclusive'],
            'returned' => self::returned($part),
        ];
    }

    /**
     * The seller as buyers may see them: the name and phone of the invoice
     * template, else of the memo and the store page.
     *
     * @return array{name: string, phone: string, area: string}
     */
    public static function seller(Business $business): array
    {
        $template = PrintLayout::template($business, 'invoice');
        $public = PublicListings::seller($business);
        $store = $public['store'];

        return [
            'name' => trim((string) $template?->business_name) ?: $public['name'],
            'phone' => trim((string) $template?->phone) ?: trim((string) SalesSettings::memo($business, 'phone')) ?: ($store?->show_phone ? (string) $store->phone : ''),
            'area' => (string) $store?->areaLabel(),
        ];
    }

    /** @return array<string, mixed> PrintLayout's array with the page's language and what a buyer may see */
    private static function layout(Business $business, bool $sold, ?string $paper): array
    {
        $template = PrintLayout::template($business, 'invoice');
        $layout = PrintLayout::for($business, 'invoice', null, $paper);
        $seller = self::seller($business);
        $lang = app()->getLocale() === 'en' ? 'en' : 'bn';
        $bin = $layout['bin'] !== '' ? $layout['bin'] : (string) VatSettings::bin($business);

        return array_replace($layout, [
            'language' => $lang,
            'business_name' => $seller['name'],
            'address' => $layout['address'] !== '' ? $layout['address'] : $seller['area'],
            'phone' => (string) preg_replace('/^\+88/', '', $seller['phone']),
            'bin' => VatBook::enabled($business) ? $bin : '',
            // The seller's own signature lines stay as written; the standard ones follow the page's language.
            'signatures' => $template !== null ? $layout['signatures'] : (array) PrintTemplateSettings::get('default_signatures.'.$lang),
            'show_signature' => $sold && $layout['show_signature'],
        ]);
    }

    /**
     * Goods and money already given back (M17.04), when that module is there:
     * its table keeps one row per finished return of a part.
     */
    private static function returned(SellerOrder $part): int
    {
        if (! Schema::hasTable('order_returns') || ! Schema::hasColumns('order_returns', ['seller_order_id', 'state', 'refund_paisa'])) {
            return 0;
        }

        return (int) DB::table('order_returns')->where('seller_order_id', $part->getKey())->where('state', 'done')->sum('refund_paisa');
    }
}
