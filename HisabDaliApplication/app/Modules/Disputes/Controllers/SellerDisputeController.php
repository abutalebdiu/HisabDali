<?php

namespace App\Modules\Disputes\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Disputes\Models\Dispute;
use App\Modules\Disputes\Requests\DisputePaidRequest;
use App\Modules\Disputes\Requests\DisputeWordsRequest;
use App\Modules\Disputes\Support\DisputeException;
use App\Modules\Disputes\Support\DisputePhotos;
use App\Modules\Disputes\Support\Disputes;
use App\Modules\Disputes\Support\DisputeSettings;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\OrderReturns\Support\OrderReturnException;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;
use Throwable;

/** M20.02 Disputes about the open business's own orders: answer, give in, appeal, give money back. Added by hand (batch 16). */
class SellerDisputeController extends Controller
{
    /** Tabs => states; "mine" is what waits for the seller. */
    public const TABS = ['mine' => [Dispute::SELLER, Dispute::PAYING], 'open' => [Dispute::SUPPORT, Dispute::DECIDED, Dispute::APPEAL, Dispute::PAID, Dispute::CHECK], 'over' => Dispute::OVER];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $search = trim((string) $request->query('q', ''));
        $counts = array_map(fn (array $states) => Dispute::query()->ofSeller($business)->whereIn('state', $states)->count(), self::TABS);
        $tab = (string) $request->query('status', '');
        $tab = isset(self::TABS[$tab]) ? $tab : ($counts['mine'] === 0 && $counts['open'] > 0 ? 'open' : 'mine');

        return view('disputes::panel.index', [
            'disputes' => Dispute::query()->ofSeller($business)->search($search)->when($search === '', fn ($q) => $q->whereIn('state', self::TABS[$tab]))->with('order')
                ->orderBy('opened_at', $tab === 'over' ? 'desc' : 'asc')->orderBy('id')->paginate((int) DisputeSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'counts' => $counts, 'search' => $search, 'stops' => Disputes::stops($business),
        ]);
    }

    public function show(string $dispute): View
    {
        $row = $this->find($dispute);
        $may = Access::allows('commerce.seller.order.cancel');

        return view('disputes::panel.show', [
            'dispute' => $row,
            'messages' => $row->messages()->with(['photos', 'writer'])->get(),
            'may' => $may,
            'accounts' => $may && $row->state === Dispute::PAYING ? MoneyAccounts::options() : [],
            'categories' => $may && ($row->state === Dispute::PAYING || Disputes::needsBooks($row)) ? CategoryVouchers::categoryOptions('expense') : [],
            'needsBooks' => Disputes::needsBooks($row),
        ]);
    }

    public function write(DisputeWordsRequest $request, string $dispute): RedirectResponse
    {
        return $this->act($dispute, 'sent', fn (Dispute $row) => Disputes::write($row, 'seller', $request->words(), $request->photos(), $request->user()?->getKey()));
    }

    public function give(Request $request, string $dispute): RedirectResponse
    {
        return $this->act($dispute, 'gave', fn (Dispute $row) => Disputes::give($row, $request->user()?->getKey()));
    }

    public function agree(Request $request, string $dispute): RedirectResponse
    {
        return $this->act($dispute, 'agreed', fn (Dispute $row) => Disputes::agree($row, 'seller', $request->user()?->getKey()));
    }

    public function appeal(DisputeWordsRequest $request, string $dispute): RedirectResponse
    {
        return $this->act($dispute, 'appealed', fn (Dispute $row) => Disputes::appeal($row, 'seller', $request->words(), $request->photos(), $request->user()?->getKey()));
    }

    public function paid(DisputePaidRequest $request, string $dispute): RedirectResponse
    {
        return $this->act($dispute, 'paid', fn (Dispute $row) => Disputes::paid(CurrentBusiness::get(), $row, $request->validated(), $request->user()?->getKey()));
    }

    /** The provider gave the money back: out of "at the payment gateway" in the seller's books as well. */
    public function books(Request $request, string $dispute): RedirectResponse
    {
        $data = $request->validate(['category_id' => ['required', ...FieldRules::oneOf(array_map(strval(...), array_keys(CategoryVouchers::categoryOptions('expense'))))]], [], (array) __('dispute.fields'));

        return $this->act($dispute, 'written', fn (Dispute $row) => Disputes::writeBooks(CurrentBusiness::get(), $row, (string) $data['category_id'], $request->user()?->getKey()));
    }

    public function photo(string $dispute, string $photo): FileResponse
    {
        return DisputePhotos::show((string) $this->find($dispute)->getKey(), $photo);
    }

    private function find(string $number): Dispute
    {
        return Dispute::query()->ofSeller(CurrentBusiness::get())->where('number', $number)->with(['order.lines.unit', 'orderReturn.lines.line', 'voucher'])->firstOrFail();
    }

    private function act(string $number, string $done, Closure $step): RedirectResponse
    {
        $row = $this->find($number);
        $to = redirect()->route('panel.disputes.show', $row->number);

        try {
            $step($row);
        } catch (DisputeException|OrderReturnException|SellerOrderException $e) {
            return $to->withInput()->with('error', $e->userMessage());
        } catch (Throwable $e) {
            // A closed month, no money in the account …: the books' own words.
            return $to->withInput()->with('error', Vouchers::message($e) ?? throw $e);
        }

        return $to->with('success', __('dispute.done.'.$done, ['number' => $row->number]));
    }
}
