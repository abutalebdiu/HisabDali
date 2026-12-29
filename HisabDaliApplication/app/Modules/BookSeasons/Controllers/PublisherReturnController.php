<?php

namespace App\Modules\BookSeasons\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BookSeasons\Models\BookReturn;
use App\Modules\BookSeasons\Requests\PublisherReturnRequest;
use App\Modules\BookSeasons\Requests\PublisherTermRequest;
use App\Modules\BookSeasons\Support\PublisherReturns;
use App\Modules\BookSeasons\Support\ReturnOffer;
use App\Modules\BookSeasons\Support\SeasonException;
use App\Modules\BookSeasons\Support\SeasonReport;
use App\Modules\BookSeasons\Support\SeasonSettings;
use App\Modules\BookSeasons\Support\Terms;
use App\Modules\Purchases\Support\PurchaseForm;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M66.04 Books back to publishers: the supplier, his goods, a look before it is written, the packing list, taking it back; terms and the report by publisher. Written by hand (batch 40): a process. */
class PublisherReturnController extends Controller
{
    use SeasonPages;

    public function index(): View
    {
        return view('book_seasons::publisher_returns.index', ['returns' => PublisherReturns::query(CurrentBusiness::get())->with(['party', 'vouchers'])->orderByDesc('returned_on')->orderByDesc('created_at')->paginate((int) SeasonSettings::get('per_page'))]);
    }

    /** ?supplier=… his goods; without one: whose. */
    public function create(Request $request): View
    {
        $b = CurrentBusiness::get();

        if (! is_string($request->query('supplier')) || $request->query('supplier') === '') {
            return view('book_seasons::publisher_returns.who', ['suppliers' => Terms::suppliers($b, $q = is_string($request->query('q')) ? trim($request->query('q')) : ''), 'search' => $q, 'terms' => Terms::all($b)]);
        }

        $party = Terms::supplier($b, $request->query('supplier'));

        return view('book_seasons::publisher_returns.create', ['party' => $party, 'offer' => ReturnOffer::of($b, $party), 'soon' => (int) SeasonSettings::get('notice_days'), 'key' => (string) (Str::isUuid(old('form_key')) ? old('form_key') : Str::uuid())]);
    }

    /** What would go back from which purchase and for how much; nothing is written. */
    public function check(PublisherReturnRequest $request): View|RedirectResponse
    {
        $b = CurrentBusiness::get();
        $party = Terms::supplier($b, (string) $request->validated('supplier'));
        $data = $request->values();
        $view = null;
        $back = $this->doing(function () use ($b, $party, $data, &$view) {
            $offer = ReturnOffer::of($b, $party, $data['returned_on']);
            $data['qty'] === [] && throw new SeasonException('nothing', [], 'qty');
            // Looking may show the late ones; writing asks for the yes.
            $shares = $offer->share($data['qty'], true);
            $parts = collect($shares)->flatten(1);
            $value = (int) $parts->sum('value');
            $view = view('book_seasons::publisher_returns.check', ['party' => $party, 'offer' => $offer, 'data' => $data, 'shares' => $shares, 'value' => $value, 'late' => $parts->contains(fn (array $p) => $p['late']), 'over' => $offer->over($value),
                'owed' => max(0, Suppliers::owed($b, (string) $party->getKey())), 'accounts' => PurchaseForm::paymentAccounts($b), 'cash' => Suppliers::accountId($b, PurchaseSettings::account('cash'))]);

            return back();
        }, route('panel.publisher_returns.create', ['supplier' => $party->getKey()]));

        return $view ?? $back;
    }

    public function store(PublisherReturnRequest $request): RedirectResponse
    {
        $b = CurrentBusiness::get();
        $party = Terms::supplier($b, (string) $request->validated('supplier'));

        return $this->doing(function () use ($b, $party, $request) {
            $row = PublisherReturns::write($b, $party, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.publisher_returns.show', $row)->with('success', __('publisher_returns.done.saved'));
        }, route('panel.publisher_returns.create', ['supplier' => $party->getKey()]));
    }

    public function show(BookReturn $bookReturn): View
    {
        return view('book_seasons::publisher_returns.show', ['return' => $this->filled($bookReturn), 'mayUndo' => Access::allows('core.purchase.return.reverse')]);
    }

    /** What is in the parcel, without any price. */
    public function slip(BookReturn $bookReturn): View
    {
        return view('book_seasons::publisher_returns.slip', ['return' => $this->filled($bookReturn), 'business' => CurrentBusiness::get()]);
    }

    public function undo(Request $request, BookReturn $bookReturn): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        $word = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], [], ['reason' => __('publisher_returns.fields.reason')])['reason'];

        return $this->doing(function () use ($bookReturn, $word, $request) {
            PublisherReturns::undo(CurrentBusiness::get(), $bookReturn, trim($word), (string) $request->user()->getKey());

            return redirect()->route('panel.publisher_returns.show', $bookReturn)->with('success', __('publisher_returns.done.undone'));
        });
    }

    public function terms(Request $request): View
    {
        $b = CurrentBusiness::get();
        $q = is_string($request->query('q')) ? trim($request->query('q')) : '';

        return view('book_seasons::publisher_returns.terms', ['suppliers' => Terms::suppliers($b, $q), 'terms' => Terms::all($b), 'search' => $q, 'manage' => Access::allows('commerce.book_shop.season.manage')]);
    }

    public function editTerms(string $party): View
    {
        $b = CurrentBusiness::get();

        return view('book_seasons::publisher_returns.term', ['party' => Terms::supplier($b, $party), 'term' => Terms::of($b, $party)]);
    }

    public function saveTerms(PublisherTermRequest $request, string $party): RedirectResponse
    {
        $b = CurrentBusiness::get();
        Terms::save($b, $row = Terms::supplier($b, $party), $request->values(), (string) $request->user()->getKey());

        return redirect()->route('panel.publisher_returns.terms')->with('success', __('ui.updated', ['item' => $row->name]));
    }

    /** By publisher: bought, sold, sent back, left; what it is worth with the key of costs. */
    public function report(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $rows = SeasonReport::byPublisher($b, $period);
        $costs = Access::allows('core.ledger.account.view');

        if (($format = $this->export($request)) !== '') {
            return SeasonReport::publishers($b, $request->user(), $period, $rows, $costs, $format);
        }

        return view('book_seasons::publisher_returns.report', ['period' => $period, 'rows' => $rows, 'costs' => $costs, 'formats' => $rows === [] ? [] : $this->formats(SeasonReport::PUBLISHERS, $request)]);
    }

    private function filled(BookReturn $r): BookReturn
    {
        return $r->load(['party', 'vouchers' => fn ($q) => $q->with(['ref:id,number,voucher_date', 'lines' => fn ($l) => $l->withoutGlobalScope('business')->where('line_kind', 'item')->orderBy('line_no'), 'lines.item.baseUnit'])]);
    }
}
