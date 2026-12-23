<?php

namespace App\Modules\Depreciation\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Depreciation\Models\AssetDisposal;
use App\Modules\Depreciation\Requests\DisposalRequest;
use App\Modules\Depreciation\Requests\ReasonRequest;
use App\Modules\Depreciation\Support\Books;
use App\Modules\Depreciation\Support\DepreciationException;
use App\Modules\Depreciation\Support\DepreciationSettings;
use App\Modules\Depreciation\Support\Disposals;
use App\Modules\Depreciation\Support\Runs;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M33.05 An asset sold, given up or lost: first what it does to the books, then the entry, and back again. Added by hand (batch 25). */
class DisposalController extends Controller
{
    use Refuses;

    public function create(AssetBook $book): View|RedirectResponse
    {
        if (! $book->isActive()) {
            return redirect()->route('panel.depreciation.books.show', $book);
        }

        $book->load(['asset', 'terms', 'lines']);
        $stop = null;

        try {
            // Anything that stands in the way whatever is typed is said before the form.
            Disposals::plan(CurrentBusiness::get(), $book, ['kind' => AssetDisposal::GIVEN_UP, 'gone_on' => DepreciationSettings::today(), 'price_paisa' => 0, 'received_paisa' => 0]);
        } catch (DepreciationException $e) {
            $stop = $e->field === 'book' ? ['words' => $e->userMessage(), 'post' => $e->reason === 'post_first'] : null;
        }

        return view('depreciation::disposals.create', ['book' => $book, 'there' => Books::ledger($book), 'stop' => $stop, 'today' => DepreciationSettings::today(), 'done' => Runs::doneThrough($book), 'money' => MoneyAccounts::options(), 'parties' => BookController::parties()]);
    }

    public function store(DisposalRequest $request, AssetBook $book): RedirectResponse|View
    {
        $data = $request->details();

        return $this->doing(function () use ($request, $book, $data) {
            $business = CurrentBusiness::get();

            if (! $request->confirmed()) {
                $book = $book->load(['asset', 'terms', 'lines']);

                return view('depreciation::disposals.check', ['book' => $book, 'data' => $data, 'plan' => Disposals::plan($business, $book, $data), 'fields' => $request->again(), 'party' => Party::query()->find($data['party_id'] ?? null)]);
            }

            $gone = Disposals::write($business, $book, $data, (string) $request->user()->getKey());

            return redirect()->route('panel.depreciation.disposals.show', $gone)->with('success', __('depreciation.done.gone', ['name' => $gone->asset->name]));
        }, 'kind', route('panel.depreciation.disposals.create', $book));
    }

    public function show(AssetDisposal $disposal): View
    {
        return view('depreciation::disposals.show', ['gone' => $disposal->load(['asset', 'book', 'party', 'voucher', 'creator:id,name'])]);
    }

    public function undo(ReasonRequest $request, AssetDisposal $disposal): RedirectResponse|View
    {
        return $this->ownersOnly() ?? $this->doing(function () use ($request, $disposal) {
            Disposals::undo($disposal, $request->reason(), (string) $request->user()->getKey());

            return redirect()->route('panel.depreciation.books.show', $disposal->asset_book_id)->with('success', __('depreciation.done.back', ['name' => $disposal->asset->name]));
        });
    }
}
