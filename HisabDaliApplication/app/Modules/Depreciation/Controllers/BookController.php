<?php

namespace App\Modules\Depreciation\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Asset;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Depreciation\Requests\BookRequest;
use App\Modules\Depreciation\Requests\ReasonRequest;
use App\Modules\Depreciation\Requests\TermRequest;
use App\Modules\Depreciation\Support\BookLedger;
use App\Modules\Depreciation\Support\Books;
use App\Modules\Depreciation\Support\DepreciationReport;
use App\Modules\Depreciation\Support\DepreciationSettings;
use App\Modules\Depreciation\Support\Plan;
use App\Modules\Depreciation\Support\Runs;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportAccess;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M33.05 The cost of an asset put in the books with the rule of its depreciation, seen and confirmed first; its plan; another rule; back out again. Added by hand (batch 25). */
class BookController extends Controller
{
    use Refuses;

    public function create(Asset $asset): View|RedirectResponse
    {
        $business = CurrentBusiness::get();

        return $this->doing(function () use ($business, $asset) {
            Books::mayStand($business, $asset);
            $there = BookLedger::of((string) $business->getKey(), [(string) $asset->getKey()])[(string) $asset->getKey()];
            $accounts = Books::costAccounts($business);
            $never = in_array($asset->asset_type, (array) DepreciationSettings::get('never_types'), true);
            $wanted = $accounts->firstWhere('code', $asset->isLand() ? DepreciationSettings::get('land_account') : DepreciationSettings::get('cost_account')) ?? $accounts->firstWhere('code', DepreciationSettings::get('cost_account')) ?? $accounts->first();

            return view('depreciation::books.create', [
                'asset' => $asset, 'there' => $there, 'never' => $never, 'accounts' => $accounts->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->optionLabel()])->all(), 'account' => (string) $wanted?->getKey(),
                'untagged' => $accounts->mapWithKeys(fn (Account $a) => [$a->optionLabel() => BookLedger::untagged((string) $business->getKey(), (string) $a->getKey())])->filter(fn (int $p) => $p > 0)->all(),
                'proposal' => DepreciationSettings::proposal((string) $asset->asset_type, (string) $business->type), 'money' => MoneyAccounts::options(), 'parties' => self::parties(), 'settings' => DepreciationSettings::of($business),
            ]);
        }, 'asset', route('panel.depreciation.index'));
    }

    /** First what it would do; with the tick under it, does it. */
    public function store(BookRequest $request, Asset $asset): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $request->details();

        return $this->doing(function () use ($request, $business, $asset, $data) {
            if (! $request->confirmed()) {
                $plan = Books::plan($business, $asset, $data);

                return view('depreciation::books.check', ['asset' => $asset, 'plan' => $plan, 'fields' => $request->again(), 'ahead' => Plan::preview($business, $plan['term']), 'period' => DepreciationSettings::of($business)['period'],
                    'names' => Account::query()->get()->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->optionLabel(), (string) $a->code => $a->optionLabel()])->all(), 'party' => Party::query()->find($data['party_id'] ?? null)]);
            }

            $book = Books::open($business, $asset, $data, (string) $request->user()->getKey());

            return redirect()->route('panel.depreciation.books.show', $book)->with('success', __('depreciation.done.opened', ['name' => $asset->name]));
        }, 'way', route('panel.depreciation.books.create', $asset));
    }

    public function show(Request $request, AssetBook $book): View|Response
    {
        $business = CurrentBusiness::get();
        $book->load(['asset', 'terms.confirmer:id,name', 'lines.run.voucher', 'disposal', 'voucher', 'account', 'creator:id,name']);
        $plan = Plan::of($business, $book);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return DepreciationReport::plan($business, $request->user(), $book, $plan, $format);
        }

        return view('depreciation::books.show', ['book' => $book, 'term' => $book->term(), 'there' => Books::ledger($book), 'plan' => $plan, 'waiting' => $book->isActive() ? Runs::waiting($business, null, $book) : null, 'mayDrop' => Books::mayDrop($book),
            'mayCancel' => $book->isActive() && $book->lines->isEmpty(), 'formats' => $plan['rows'] === [] ? [] : ReportAccess::exportFormats($business, $request->user(), DepreciationReport::planEntry())]);
    }

    public function terms(AssetBook $book): View|RedirectResponse
    {
        if (! $book->isActive()) {
            return redirect()->route('panel.depreciation.books.show', $book);
        }

        $business = CurrentBusiness::get();
        $book->load(['asset', 'terms', 'lines']);
        $from = DepreciationSettings::dayAfter(Runs::doneThrough($book));
        $lock = DepreciationSettings::lockDate($business);

        return view('depreciation::books.terms', ['book' => $book, 'term' => $book->term(), 'there' => Books::ledger($book), 'closed' => $lock !== null && $from <= $lock ? $lock : null, 'from' => $lock !== null && $from <= $lock ? DepreciationSettings::dayAfter($lock) : $from,
            'never' => in_array($book->asset->asset_type, (array) DepreciationSettings::get('never_types'), true), 'proposal' => DepreciationSettings::proposal((string) $book->asset->asset_type, (string) $business->type)]);
    }

    public function change(TermRequest $request, AssetBook $book): RedirectResponse|View
    {
        return $this->doing(function () use ($request, $book) {
            $term = Books::change(CurrentBusiness::get(), $book, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.depreciation.books.show', $book)->with('success', __('depreciation.done.changed', ['rule' => Books::rule($term)]));
        }, 'method');
    }

    public function drop(ReasonRequest $request, AssetBook $book): RedirectResponse|View
    {
        return $this->ownersOnly() ?? $this->doing(function () use ($request, $book) {
            Books::dropTerm(CurrentBusiness::get(), $book, $request->reason(), (string) $request->user()->getKey());

            return redirect()->route('panel.depreciation.books.show', $book)->with('success', __('depreciation.done.dropped'));
        });
    }

    public function cancel(ReasonRequest $request, AssetBook $book): RedirectResponse|View
    {
        return $this->ownersOnly() ?? $this->doing(function () use ($request, $book) {
            Books::cancel(CurrentBusiness::get(), $book, $request->reason(), (string) $request->user()->getKey());

            return redirect()->route('panel.depreciation.index')->with('success', __('depreciation.done.cancelled', ['name' => $book->asset->name]));
        });
    }

    /** @return array<string, string> */
    public static function parties(): array
    {
        return Party::query()->shown()->orderBy('name')->limit(2000)->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => (string) $name])->all();
    }
}
