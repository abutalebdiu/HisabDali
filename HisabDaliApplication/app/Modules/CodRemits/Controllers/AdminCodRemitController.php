<?php

namespace App\Modules\CodRemits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CodRemits\Requests\RemitSettingsRequest;
use App\Modules\CodRemits\Support\CarriedMoney;
use App\Modules\CodRemits\Support\CodRemitSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/** M18.07 For HisabDali: which carrier keeps which seller's money too long or gives less. No buyers and nothing of the books; mobiles are masked. Added by hand (batch 16). */
class AdminCodRemitController extends Controller
{
    public const TABS = ['late', 'short', 'all'];

    public function index(Request $request): View
    {
        $show = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : 'late';
        $search = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $all = CarriedMoney::overview($search);
        $rows = ['late' => $all->where('late_n', '>', 0)->values(), 'short' => $all->where('short_n', '>', 0)->values(), 'all' => $all];
        $per = (int) CodRemitSettings::get('per_page');
        $page = max(1, (int) $request->query('page', '1'));

        return view('cod_remits::admin.index', [
            'rows' => new LengthAwarePaginator($rows[$show]->forPage($page, $per)->values(), $rows[$show]->count(), $per, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'tab' => $show, 'search' => $search, 'counts' => array_map(fn ($r) => $r->count(), $rows),
            'sums' => ['all' => (int) $all->sum('paisa'), 'late' => (int) $all->sum('late_paisa'), 'short' => (int) $all->sum('short_paisa')],
        ]);
    }

    public function settings(): View
    {
        return view('cod_remits::admin.settings', ['settings' => CodRemitSettings::all(), 'defaults' => CodRemitSettings::defaults()]);
    }

    public function saveSettings(RemitSettingsRequest $request): RedirectResponse
    {
        CodRemitSettings::save($request->values());

        return redirect()->route('admin.cod_remits.settings')->with('success', __('cod_remit.settings.saved'));
    }
}
