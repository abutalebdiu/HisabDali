<?php

namespace App\Modules\CompanyDues\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CompanyDues\Models\CompanyTarget;
use App\Modules\CompanyDues\Requests\CompanyBonusRequest;
use App\Modules\CompanyDues\Requests\UndoBonusRequest;
use App\Modules\CompanyDues\Support\Bonuses;
use App\Modules\CompanyDues\Support\Companies;
use App\Modules\CompanyDues\Support\CompanySettings;
use App\Modules\CompanyDues\Support\Targets;
use App\Modules\CompanyDues\Support\Words;
use App\Modules\Purchases\Support\PurchaseForm;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M60.03 Commission of a company, and taking it back. Written by hand (batch 36). */
class CompanyBonusController extends Controller
{
    use CompanyRefuses;

    public function create(Request $request, string $party): View
    {
        $business = CurrentBusiness::get();
        $company = Companies::find($business, $party);
        $cash = Access::allows('core.ledger.income.create');

        return view('company_dues::bonuses.create', [
            'company' => $company, 'most' => Bonuses::most($business, $party), 'today' => CompanySettings::today(), 'formKey' => (string) Str::uuid(), 'mayCash' => $cash, 'accounts' => $cash ? PurchaseForm::paymentAccounts($business) : [], 'cashAccount' => Suppliers::accountId($business, PurchaseSettings::account('cash')),
            'targets' => Targets::of($business, $party)->mapWithKeys(fn (CompanyTarget $t) => [(string) $t->getKey() => Words::target($t)])->all(), 'target' => is_string($request->query('target')) ? $request->query('target') : null,
        ]);
    }

    public function store(CompanyBonusRequest $request, string $party): RedirectResponse
    {
        return $this->doing(function () use ($request, $party) {
            $business = CurrentBusiness::get();
            Bonuses::write($business, Companies::find($business, $party), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.company_dues.show', $party)->with('success', __('company_dues.bonus.saved'));
        });
    }

    public function undo(UndoBonusRequest $request, string $party, string $voucher): RedirectResponse
    {
        return $this->doing(function () use ($request, $party, $voucher) {
            $business = CurrentBusiness::get();
            Companies::find($business, $party);
            $row = collect(Bonuses::of($business, $party))->first(fn (array $r) => (string) $r['voucher']->getKey() === $voucher) ?? abort(404);

            // The same keys as on the page of the voucher itself.
            if (($no = VoucherAccess::reverseBlock($row['voucher'])) !== null) {
                return back()->with('error', $no);
            }

            Bonuses::undo($business, $party, $voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.company_dues.show', $party)->with('success', __('company_dues.bonus.undone'));
        });
    }
}
