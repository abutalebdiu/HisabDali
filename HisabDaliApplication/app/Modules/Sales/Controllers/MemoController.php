<?php

namespace App\Modules\Sales\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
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
        // FR-M12.04-02: the memo is in Bangla with Bangla digits whatever the page language.
        App::setLocale('bn');

        return view('sales::memo.memo', MemoData::for($voucher) + [
            'size' => $size === 'a4' ? 'a4' : 'receipt',
            'shared' => $shared,
        ]);
    }
}
