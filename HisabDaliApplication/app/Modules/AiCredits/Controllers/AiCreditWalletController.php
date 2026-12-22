<?php

namespace App\Modules\AiCredits\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\AiCredits\Models\AiCreditEntry;
use App\Modules\AiCredits\Models\AiCreditOrder;
use App\Modules\AiCredits\Models\AiCreditWalletAccount;
use App\Modules\AiCredits\Support\AiCreditSettings;
use App\Modules\AiCredits\Support\AiCreditWallet;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M32.07 The businesses' AI credit (admin), read only. Added by hand: totals
 * (credit still to be used, bought, given, used), every business with credit
 * or a past of it, and one business's credit book. A mistake is put right
 * with a correction (AiCreditGrantController), never here.
 */
class AiCreditWalletController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $sums = AiCreditEntry::withoutGlobalScope('business')->selectRaw('reason, sum(change) as total')->groupBy('reason')->pluck('total', 'reason');

        return view('ai_credits::ai_credit_wallets.index', [
            'wallets' => AiCreditWalletAccount::withoutGlobalScope('business')
                ->with('business:id,name,status')
                ->when($search !== '', fn ($q) => $q->whereHas('business', fn ($b) => $b->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($search), '%_\\').'%'])))
                ->orderByDesc('balance')->orderByDesc('updated_at')
                ->paginate(config('hisabdali.lists.per_page'))
                ->withQueryString(),
            'search' => $search,
            'totals' => [
                'left' => (int) AiCreditWalletAccount::withoutGlobalScope('business')->sum('balance'),
                'bought' => (int) ($sums[AiCreditEntry::BUY] ?? 0) + (int) ($sums[AiCreditEntry::PACK_CANCEL] ?? 0),
                'given' => (int) ($sums[AiCreditEntry::GRANT] ?? 0),
                'used' => -((int) ($sums[AiCreditEntry::USE] ?? 0) + (int) ($sums[AiCreditEntry::GIVE_BACK] ?? 0)),
            ],
            'paid' => (int) AiCreditOrder::withoutGlobalScope('business')->where('status', AiCreditOrder::PAID)->sum('total_paisa'),
        ]);
    }

    public function show(Business $business): View
    {
        return view('ai_credits::ai_credit_wallets.show', [
            'business' => $business,
            'balance' => AiCreditWallet::balance($business),
            'entries' => AiCreditEntry::withoutGlobalScope('business')->with('creator')->where('business_id', $business->getKey())
                ->orderByDesc('created_at')->orderByDesc('id')
                ->paginate((int) AiCreditSettings::get('entries_per_page')),
        ]);
    }
}
