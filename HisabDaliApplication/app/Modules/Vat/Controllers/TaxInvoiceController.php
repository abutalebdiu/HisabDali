<?php

namespace App\Modules\Vat\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vat\Support\VatLines;
use App\Modules\Vat\Support\VatMath;
use App\Modules\Vat\Support\VatParties;
use App\Modules\Vat\Support\VatSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M13.18 Tax invoice in the Mushak 6.3 style for one sale that carries
 * VAT: seller name, address and BIN, buyer name, address and BIN,
 * invoice number, date and time, and per line the description, unit,
 * quantity, unit price, value, supplementary duty (not used: "—"), VAT
 * rate and amount, and the value with VAT, with totals. Printed through
 * package C's sheet (doc type "tax_invoice"). The field list follows the
 * printed form as far as known and is to be confirmed with a VAT
 * consultant (Plan 02 G9). Written by hand.
 */
class TaxInvoiceController extends Controller
{
    public function show(Request $request, Voucher $voucher): View
    {
        abort_unless($voucher->voucher_type === 'sale', 404);
        $business = CurrentBusiness::get();
        $voucher->load('party');

        $all = SalesBook::lines($voucher)->load(['unit', 'item']);
        $summary = VatLines::summary($voucher, $all);
        abort_unless($summary['has_vat'], 404);

        $layout = PrintLayout::for($business, 'tax_invoice', $request->query('template'), $request->query('paper'));
        if ($layout['bin'] === '' && VatSettings::bin($business) !== null) {
            $layout['bin'] = (string) VatSettings::bin($business);
        }

        $rows = [];
        $totals = ['value' => 0, 'vat' => 0, 'total' => 0];
        $n = 0;
        foreach ($all->where('line_kind', VoucherLine::ITEM) as $line) {
            $vat = VatLines::of($line) ?? ['kind' => 'none', 'percent' => '0.00', 'vat_paisa' => 0, 'inclusive' => false];
            $net = $line->netPaisa();
            $value = VatMath::valueWithoutVat($net, (int) $vat['vat_paisa'], (bool) $vat['inclusive']);
            $total = VatMath::withVat($net, (int) $vat['vat_paisa'], (bool) $vat['inclusive']);
            $qty = (float) $line->qty;
            $rows[] = [
                'no' => ++$n,
                'description' => (string) $line->description,
                'unit' => (string) ($line->unit?->symbol_bn ?: $line->unit?->name_bn ?: ''),
                'qty' => $line->qty,
                'unit_price' => $qty > 0 ? (int) round($value / $qty) : $value,
                'value' => $value,
                'kind' => (string) $vat['kind'],
                'percent' => (string) $vat['percent'],
                'vat' => (int) $vat['vat_paisa'],
                'total' => $total,
            ];
            $totals['value'] += $value;
            $totals['vat'] += (int) $vat['vat_paisa'];
            $totals['total'] += $total;
        }

        // The invoice has its own signer box below the lines.
        $layout['show_signature'] = false;
        $own = VatSettings::own($business);
        $tz = 'Asia/Dhaka';

        return view('vat::invoice.tax_invoice', [
            'layout' => $layout,
            'sale' => $voucher,
            'rows' => $rows,
            'totals' => $totals,
            'buyer' => [
                'name' => $voucher->party?->name,
                'address' => $voucher->party ? trim(implode(', ', array_filter([(string) $voucher->party->address, (string) $voucher->party->village]))) : '',
                'bin' => VatParties::binOf($business, $voucher->party_id ? (string) $voucher->party_id : null),
            ],
            'issuedAt' => $voucher->created_at?->copy()->timezone($tz),
            'signer' => ['name' => $own['signer_name'], 'title' => $own['signer_title']],
            'form' => VatSettings::formLabel('tax_invoice', $layout['language']),
            'showSd' => (bool) VatSettings::get('tax_invoice.show_supplementary_duty'),
        ]);
    }
}
