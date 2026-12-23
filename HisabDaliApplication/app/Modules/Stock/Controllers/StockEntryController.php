<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Requests\ReverseRequest;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\StockException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M09.01 / M09.02 Stock papers: list, one paper with its lines, movements
 * and ledger entry, and reverse (FR-M09.02-04, MSG-M09.02-08/09). Papers
 * are never edited. Written by hand (batch 3).
 */
class StockEntryController extends Controller
{
    public function index(Request $request): View
    {
        $type = in_array($request->query('type'), ['opening', ...StockEntry::KINDS], true) ? $request->query('type') : null;

        $entries = StockEntry::query()
            ->when($type === 'opening', fn ($q) => $q->where('entry_type', StockEntry::OPENING))
            ->when($type && $type !== 'opening', fn ($q) => $q->where('kind', $type))
            ->withCount('lines')
            ->with(['lines' => fn ($q) => $q->orderBy('line_no')->limit(1), 'lines.item'])
            ->orderByDesc('entry_date')->orderByDesc('created_at')
            ->paginate(config('hisabdali.lists.per_page'))
            ->withQueryString();

        return view('stock::papers.index', compact('entries', 'type'));
    }

    public function show(StockEntry $stockEntry): View
    {
        $business = CurrentBusiness::get();
        $stockEntry->load(['lines' => fn ($q) => $q->orderBy('line_no'), 'lines.item.baseUnit', 'lines.item.packUnit', 'lines.store', 'lines.toStore', 'lines.unit', 'creator', 'reverser']);

        $movements = StockMovement::query()
            ->where('source_type', $stockEntry->getMorphClass())->where('source_id', $stockEntry->id)
            ->with(['item.baseUnit', 'store'])
            ->orderBy('created_at')->get();

        $journal = $stockEntry->journal_entry_id
            ? JournalEntry::query()->with('lines.account')->find($stockEntry->journal_entry_id)
            : null;

        return view('stock::papers.show', compact('stockEntry', 'movements', 'journal', 'business'));
    }

    public function reverse(ReverseRequest $request, StockEntry $stockEntry): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        // Who may reverse is checked on the route (permission:core.inventory.stock.reverse).
        try {
            Adjustments::reverse($stockEntry, $request->validated('reason'));
        } catch (StockException $e) {
            return back()->withInput()->with('error', $e->userMessage());
        } catch (PostingException $e) {
            return back()->withInput()->with('error', $e->message());
        }

        return redirect()->route('panel.stock.paper', $stockEntry)
            ->with('success', __('stock.voucher.reversed', ['number' => $stockEntry->number]));
    }
}
