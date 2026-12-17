<?php

namespace App\Modules\Sales\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\PrintTemplates\Models\PrintTemplate;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\MemoData;
use App\Modules\Sales\Support\SalesSettings;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * M12.04 Memo (মেমো / রসিদ): a print page in Bangla with Bangla digits,
 * small receipt (80 mm) or A4. There is no PDF library in the project, so
 * "save as PDF" is the browser's print dialog. Sharing makes a signed
 * link that expires (memo.link_days); the public page shows the same memo
 * to whoever has the link, nothing else. Written by hand (a print page,
 * not a CRUD).
 *
 * Added by hand (batch 9, M12.08): the memo prints with the business's
 * default "memo" print template (a collection uses a "receipt" template
 * when the business has one): paper (A4, A5 or 80 mm), language, logo,
 * letterhead (name, address, phone, TIN/BIN, header), footer and signature
 * lines. ?size=receipt|a4|a5 still picks the paper on the panel page;
 * without it the template's paper is used. With no template the memo is
 * as before: Bangla, the business profile, the sales memo footer setting.
 */
class MemoController extends Controller
{
    /** The memo inside the panel (any member who may see sales). */
    public function show(Request $request, Voucher $voucher): View
    {
        abort_unless(in_array($voucher->voucher_type, MemoData::TYPES, true), 404);

        return $this->render($voucher, (string) $request->query('size', 'receipt'), shared: false);
    }

    /** Make a share link (FR-M12.04-05); it opens the memo without signing in until it expires. */
    public function link(Voucher $voucher): RedirectResponse
    {
        abort_unless(in_array($voucher->voucher_type, MemoData::TYPES, true), 404);
        $days = (int) SalesSettings::get('memo.link_days');

        $url = URL::temporarySignedRoute('sales.memo_public', now()->addDays($days), ['voucher' => $voucher->getKey()]);

        Audit::record('core.sales.memo.shared', $voucher,
            summary: __('sales.memo.audit_shared', ['number' => $voucher->number, 'days' => $days], 'bn'),
            meta: ['days' => $days]);

        return back()->with('memo_link', $url)->with('success', __('sales.memo.link_made', ['days' => $days]));
    }

    /** The shared memo, outside the panel: the signature (and its expiry) is the only key. */
    public function shared(Request $request, string $voucher): View
    {
        $found = Voucher::withoutGlobalScope('business')->whereKey($voucher)->first();
        abort_unless($found && in_array($found->voucher_type, MemoData::TYPES, true), 404);

        return $this->render($found, (string) $request->query('size', 'receipt'), shared: true);
    }

    private function render(Voucher $voucher, string $size, bool $shared): View
    {
        $data = MemoData::for($voucher);
        /** @var Business $business */
        $business = $data['business'];

        // Added by hand (batch 9, M12.08): the print template. A size asked for on the panel page wins.
        $paper = ['receipt' => 'thermal80', 'a4' => 'a4', 'a5' => 'a5'][$size] ?? null;
        $layout = PrintLayout::for($business, $this->docType($business, (string) $voucher->voucher_type), null, $shared ? null : $paper);

        if ($layout['template_id'] === null) {
            // FR-M12.04-02: with no template the memo is in Bangla with Bangla digits whatever the page language.
            $layout['language'] = 'bn';
        }

        // Footer and phone: the template's own, else the sales memo settings (as before).
        $layout['footer_text'] = $layout['footer_text'] !== '' ? $layout['footer_text'] : (string) $data['footer'];
        $layout['phone'] = $layout['template_id'] !== null && $layout['phone'] !== '' ? $layout['phone'] : (string) ($data['phone'] ?? '');

        // The template's language decides the words and the digits (Display follows the page language).
        App::setLocale($layout['language']);

        return view('sales::memo.memo', $data + [
            'layout' => $layout,
            'size' => $layout['paper'] === 'thermal80' ? 'receipt' : $layout['paper'],
            'shared' => $shared,
            // Contract 3 (package D adds vat_total_paisa to MemoData): VAT row when above 0.
            'vatTotal' => (int) ($data['vat_total_paisa'] ?? 0),
        ]);
    }

    /** Added by hand (batch 9): a collection uses a "receipt" template when the business has one, else the memo's. */
    private function docType(Business $business, string $voucherType): string
    {
        if ($voucherType !== 'collection') {
            return 'memo';
        }

        $hasReceipt = PrintTemplate::query()->withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->where('active', true)->where('doc_type', 'receipt')->exists();

        return $hasReceipt ? 'receipt' : 'memo';
    }
}
