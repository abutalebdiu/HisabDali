<?php

namespace App\Modules\Commission\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Commission\Models\CommissionInvoice;
use App\Modules\Commission\Models\SellerAccount;
use App\Modules\Commission\Models\SellerLedgerEntry;
use App\Modules\Commission\Models\SellerPayment;
use App\Modules\Commission\Requests\LedgerAdjustmentRequest;
use App\Modules\Commission\Requests\SellerLimitRequest;
use App\Modules\Commission\Requests\SellerPaymentRequest;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Commission\Support\SellerPayments;
use App\Modules\Commission\Support\SellerStanding;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M18.05, M18.09 What every seller owes (/admin/seller_dues): the list, one seller's ledger, an adjustment, their own limit or time, and money already received. Added by hand (batch 14). */
class AdminDuesController extends Controller
{
    public const TABS = ['owing', 'stopped', 'over', 'credit', 'all'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $tab = in_array($request->query('show'), self::TABS, true) ? (string) $request->query('show') : ($search === '' ? 'owing' : 'all');
        $which = fn ($q, string $tab) => match ($tab) {
            'owing' => $q->where('balance_paisa', '>', 0),
            'stopped' => $q->whereNotNull('stopped_at'),
            'over' => $q->whereNotNull('over_since'),
            'credit' => $q->where('balance_paisa', '<', 0),
            default => $q,
        };

        return view('commission::dues.index', [
            'accounts' => $which(SellerAccount::query(), $tab)->with(['business', 'profile', 'provider'])->search($search)->orderByDesc('balance_paisa')->orderBy('id')
                ->paginate((int) CommissionSettings::get('per_page'))->withQueryString(),
            'counts' => collect(self::TABS)->mapWithKeys(fn ($t) => [$t => $which(SellerAccount::query(), $t)->count()])->all(),
            'total' => (int) SellerAccount::query()->where('balance_paisa', '>', 0)->sum('balance_paisa'),
            'waiting' => SellerPayment::query()->where('status', SellerPayment::PENDING)->count(),
            'tab' => $tab,
            'search' => $search,
        ]);
    }

    public function show(Business $business): View
    {
        $this->mustSell($business);
        $profile = SellerProfile::query()->where('business_id', $business->getKey())->first();

        return view('commission::dues.show', [
            'business' => $business,
            'profile' => $profile,
            'provider' => Provider::query()->where('business_id', $business->getKey())->first(),
            'account' => SellerLedger::account($business),
            'entries' => SellerLedgerEntry::query()->where('business_id', $business->getKey())->with(['order', 'orderReturn', 'payment'])->orderByDesc('entry_no')
                ->paginate((int) CommissionSettings::get('per_page')),
            'invoices' => CommissionInvoice::query()->where('business_id', $business->getKey())->orderByDesc('period')->limit(12)->get(),
            'payments' => SellerPayment::query()->where('business_id', $business->getKey())->orderByDesc('created_at')->limit(12)->get(),
            'methods' => array_values((array) BillingSettings::get('admin_methods')),
        ]);
    }

    public function adjust(LedgerAdjustmentRequest $request, Business $business): RedirectResponse
    {
        $this->mustSell($business);
        SellerLedger::adjust($business, $request->paisa(), (string) $request->validated('reason'), $request->user('admin')?->getKey());

        return $this->back($business, __('seller_dues.adjust.done'));
    }

    public function limit(SellerLimitRequest $request, Business $business): RedirectResponse
    {
        $this->mustSell($business);
        SellerStanding::allow($business, $request->limitPaisa(), $request->validated('extra_until') ?: null, (string) $request->validated('limit_note'));

        return $this->back($business, __('seller_dues.limit.done'));
    }

    /** Money already received: written down and approved at once. */
    public function record(SellerPaymentRequest $request, Business $business): RedirectResponse
    {
        $this->mustSell($business);
        $data = $request->paymentData();

        if (! SellerPayments::record($business, $data, $request->validated('note'), $request->user('admin')?->getKey())) {
            return redirect()->route('admin.seller_dues.show', $business)->with('error', __('seller_dues.errors.one_waits'));
        }

        return $this->back($business, __('seller_dues.pay.recorded', ['amount' => Money::show($data['amount_paid_paisa'])]));
    }

    /** A seller, or a provider of services (batch 23). */
    private function mustSell(Business $business): void
    {
        abort_unless(SellerProfile::query()->where('business_id', $business->getKey())->exists() || Provider::query()->where('business_id', $business->getKey())->exists(), 404);
    }

    private function back(Business $business, string $message): RedirectResponse
    {
        return redirect()->route('admin.seller_dues.show', $business)->with('success', $message);
    }
}
