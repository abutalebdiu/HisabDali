<?php

namespace App\Modules\CityBus\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Business;
use App\Modules\CityBus\Models\BusShare;
use App\Modules\CityBus\Requests\ReasonRequest;
use App\Modules\CityBus\Requests\ShareRequest;
use App\Modules\CityBus\Support\BusException;
use App\Modules\CityBus\Support\BusSettings;
use App\Modules\CityBus\Support\Sharing;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M40.03 Sharing the income of a bus: first every line on the page, then the entry; one that was shared, and taking it back. Added by hand (batch 26). */
class BusShareController extends Controller
{
    use Refuses;

    public function preview(Request $request, Asset $asset): View
    {
        abort_unless($asset->asset_type === 'vehicle', 404);
        [$from, $to] = Sharing::next((string) $asset->getKey());
        $from = BusSheetController::day($request->query('from')) ?? $from;
        $to = BusSheetController::day($request->query('to')) ?? $to;
        // "chosen" says that the ticks of the page were sent, so an empty list means none.
        $chosen = $request->boolean('chosen');
        $other = $chosen ? array_values(array_filter((array) $request->query('other', []), is_string(...))) : null;
        $wear = $chosen ? $request->boolean('wear') : null;
        [$work, $refused] = [null, null];

        try {
            $work = Sharing::work(self::business(), $asset, $from, $to, $other, $wear);
        } catch (BusException $e) {
            $refused = $e->userMessage();
        }

        return view('city_bus::shares.preview', ['asset' => $asset, 'from' => $from, 'to' => $to, 'work' => $work, 'refused' => $refused, 'today' => BusSettings::today(), 'key' => (string) Str::uuid(),
            // When the books are closed over the last shared day, the entry goes to the first open one.
            'voucherDay' => max($to, ($lock = BusSettings::lockDate(self::business())) === null ? $to : min(BusSettings::today(), CarbonImmutable::parse($lock)->addDay()->toDateString())),
            'shares' => BusShare::query()->where('asset_id', $asset->getKey())->orderByDesc('to_on')->orderByDesc('created_at')->limit(24)->get()]);
    }

    public function store(ShareRequest $request, Asset $asset): RedirectResponse
    {
        return $this->doing(function () use ($request, $asset) {
            $share = Sharing::write(self::business(), $asset, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.bus_shares.show', $share)->with('success', __($share->result_paisa < 0 ? 'bus_shares.done.loss' : 'bus_shares.done.shared'));
        }, 'share');
    }

    public function show(BusShare $busShare): View
    {
        return view('city_bus::shares.show', ['share' => $busShare->load(['asset', 'voucher', 'parts.party', 'creator:id,name']), 'isLast' => (string) Sharing::last((string) $busShare->asset_id)?->getKey() === (string) $busShare->getKey(),
            'blocked' => self::blocked(), 'reason' => VoucherSettings::range('reason')]);
    }

    public function undo(ReasonRequest $request, BusShare $busShare): RedirectResponse
    {
        if (($why = self::blocked()) !== null) {
            return back()->with('error', $why);
        }

        return $this->doing(function () use ($request, $busShare) {
            Sharing::undo($busShare, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.bus_shares.show', $busShare)->with('success', __('bus_shares.done.undone'));
        }, 'reason');
    }

    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }
}
