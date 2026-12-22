<?php

namespace App\Modules\Commission\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commission\Models\CommissionInvoice;
use App\Modules\Commission\Support\CommissionInvoices;
use App\Modules\Commission\Support\CommissionSettings;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M18.12 The commission invoices of every seller (admin): the list, the paper, and making last month's now. Added by hand (batch 14). */
class CommissionInvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $tab = in_array($request->query('show'), ['unpaid', 'overdue'], true) ? (string) $request->query('show') : 'all';

        return view('commission::invoices.index', [
            'invoices' => CommissionInvoice::query()->with('business')->search($search)
                ->when($tab !== 'all', fn ($q) => $q->where('unpaid_paisa', '>', 0))
                ->when($tab === 'overdue', fn ($q) => $q->where('due_on', '<', now('Asia/Dhaka')->toDateString()))
                ->orderByDesc('period')->orderByDesc('number')->paginate((int) CommissionSettings::get('per_page'))->withQueryString(),
            'tab' => $tab,
            'search' => $search,
        ]);
    }

    public function print(CommissionInvoice $commissionInvoice): View
    {
        return view('commission::invoices.print', ['invoice' => $commissionInvoice->load(['entries.order', 'entries.orderReturn', 'entries.payment']), 'back' => route('admin.commission_invoices.index')]);
    }

    public function make(Request $request): RedirectResponse
    {
        $made = CommissionInvoices::make(null, $request->user('admin')?->getKey());

        return redirect()->route('admin.commission_invoices.index')->with('success', $made > 0 ? __('seller_dues.invoices.made', ['count' => Display::number($made)]) : __('seller_dues.invoices.none_to_make'));
    }
}
