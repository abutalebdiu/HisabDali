<?php

namespace App\Modules\Cod\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cod\Models\CodRecord;
use App\Modules\Cod\Support\CodRecords;
use App\Modules\SellerOrders\Support\SellerOrderSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M18.01 "কার হাতে টাকা": the seller's money of online orders that somebody else still has. Added by hand (batch 14). */
class CodRecordController extends Controller
{
    /** Tabs of the list => the states behind them. */
    public const TABS = ['carried' => [CodRecord::CARRIED], 'owed' => [CodRecord::OWED], 'waiting' => [CodRecord::WAITING], 'received' => [CodRecord::RECEIVED]];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $summary = CodRecords::summary($business);
        $counts = ['carried' => $summary['carried']->sum('n'), 'owed' => $summary['owed']['n'], 'waiting' => $summary['waiting']['n']];
        $tab = $request->query('tab') ?? collect($counts)->filter()->keys()->first() ?? 'carried';
        $tab = is_string($tab) && isset(self::TABS[$tab]) ? $tab : 'carried';
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 60) : '';
        $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';

        return view('cod::records.index', [
            'business' => $business,
            'summary' => $summary,
            'counts' => $counts,
            'tab' => $tab,
            'search' => $search,
            'records' => CodRecord::query()->whereIn('state', self::TABS[$tab])->with('order')
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(holder_name) like ?', [$like])
                    ->orWhereHas('order', fn ($o) => $o->whereRaw('lower(number) like ?', ['%'.addcslashes(mb_strtolower((string) BanglaInput::digits($search)), '%_\\').'%'])->orWhereRaw('lower(buyer_name) like ?', [$like]))))
                // Waiting longest first; what came in, the newest first.
                ->orderBy('since', $tab === 'received' ? 'desc' : 'asc')->orderBy('id')->paginate((int) SellerOrderSettings::get('per_page'))->withQueryString(),
        ]);
    }
}
