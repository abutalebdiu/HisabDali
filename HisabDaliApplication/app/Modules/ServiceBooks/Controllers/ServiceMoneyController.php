<?php

namespace App\Modules\ServiceBooks\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\ServiceBooks\Requests\BooksSettingsRequest;
use App\Modules\ServiceBooks\Support\BooksSettings;
use App\Modules\ServiceBooks\Support\ServiceMoney;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M81.11 /panel/service_money: what services brought in a month, what buyers owe, what HisabDali gets, and how it goes into the books. Added by hand (batch 23). */
class ServiceMoneyController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $month = ServiceMoney::month($request->query('month'));
        $may = Access::allows('core.business.settings.update');

        return view('service_books::money.index', $this->data($business, $month) + [
            'troubled' => ServiceMoney::troubled($business),
            'may' => $may,
            'settings' => BooksSettings::of($business),
            'accounts' => $may ? MoneyAccounts::options() : [],
            'usual' => $may ? collect(BooksSettings::METHODS)->mapWithKeys(fn (string $m) => [$m => BooksSettings::accountId($business, $m)])->all() : [],
        ]);
    }

    public function paper(Request $request): View
    {
        $business = CurrentBusiness::get();

        return view('service_books::money.print', ['business' => $business] + $this->data($business, ServiceMoney::month($request->query('month')), 500));
    }

    public function settings(BooksSettingsRequest $request): RedirectResponse
    {
        BooksSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->to(route('panel.service_money.index').'#books')->with('success', __('service_books.done.settings'));
    }

    /** @return array<string, mixed> */
    private function data(Business $business, CarbonImmutable $month, int $limit = 50): array
    {
        return [
            'month' => $month, 'figures' => ServiceMoney::figures($business, $month), 'services' => ServiceMoney::byService($business, $month), 'owed' => ServiceMoney::owed($business, $limit),
            'balance' => (int) SellerLedger::account($business)->balance_paisa, 'online' => ServiceMoney::onTheWay($business),
        ];
    }
}
