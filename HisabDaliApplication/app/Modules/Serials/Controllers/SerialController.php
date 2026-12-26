<?php

namespace App\Modules\Serials\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\PhoneGoods\Support\ShopSettings;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Serials\Requests\UnitRequest;
use App\Modules\Serials\Support\Missing;
use App\Modules\Serials\Support\SerialBook;
use App\Modules\Serials\Support\SerialReport;
use App\Modules\Serials\Support\Serials;
use App\Modules\Serials\Support\StockCount;
use App\Modules\Warranties\Models\Warranty;
use App\Modules\Warranties\Models\WarrantyClaim;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M63.01 Pieces by their IMEI or serial: look one up, the list, the numbers
 * beside the stock, one piece with all that happened to it. Written by hand
 * (batch 38): SerialBook and Serials do the work.
 */
class SerialController extends Controller
{
    use SerialRefuses;

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $text = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $goods = PhoneGood::query()->withoutGlobalScope('business')->join('items', 'items.id', '=', 'phone_goods.item_id')->where('phone_goods.business_id', $business->getKey())->where('number_kind', '!=', 'none')->orderByRaw('lower(items.name)')->toBase()->pluck('items.name', 'items.id')->all();
        $filters = ['q' => mb_substr($text('q'), 0, 60), 'item' => isset($goods[$text('item')]) ? $text('item') : '', 'state' => in_array($text('state'), SerialUnit::STATES, true) && $text('state') !== SerialUnit::DROPPED ? $text('state') : ''];

        // A whole number: straight to its page.
        if ($filters['q'] !== '' && ! $request->has('export') && ($unit = Serials::find($business, $filters['q'])) !== null) {
            return redirect()->route('panel.serials.show', $unit);
        }

        $query = $this->filtered($business, $filters);

        if (is_string($format = $request->query('export')) && $format !== '') {
            return SerialReport::numbers($business, $request->user(), $query->limit(20000)->get(), array_filter([__('serials.good') => $goods[$filters['item']] ?? null, __('serials.state') => $filters['state'] === '' ? null : __('serials.states.'.$filters['state']), __('ui.search') => $filters['q']]), $format);
        }

        $units = $query->paginate((int) ShopSettings::get('per_page'))->withQueryString();

        return view('serials::serials.index', ['units' => $units, 'goods' => $goods, 'filters' => $filters, 'filtered' => array_filter($filters) !== [],
            'purchases' => Access::allows('commerce.phone_shop.serial.manage') ? StockCount::purchases($business, 10) : [], 'sales' => Access::allows('commerce.phone_shop.serial.manage') ? array_slice(Missing::ofSales($business), 0, 20) : [],
            'formats' => $units->isEmpty() ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(SerialReport::NUMBERS))]);
    }

    public function count(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $rows = StockCount::of($business);

        if (is_string($format = $request->query('export')) && $format !== '') {
            return SerialReport::count($business, $request->user(), $rows, $format);
        }

        return view('serials::serials.count', ['rows' => $rows, 'formats' => $rows === [] ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(SerialReport::COUNT))]);
    }

    public function show(string $unit): View
    {
        $business = CurrentBusiness::get();
        $row = $this->find($business, $unit)->load(['item', 'good', 'purchase.party', 'sale.party', 'moves.voucher']);
        $bought = $row->purchase_voucher_id !== null && Access::allows('core.ledger.account.view') ? VoucherLine::query()->where('voucher_id', $row->purchase_voucher_id)->where('item_id', $row->item_id)->where('line_kind', VoucherLine::ITEM)->selectRaw('sum(amount_paisa - coalesce(discount_paisa, 0)) as paisa, sum(qty_base) as qty')->toBase()->first() : null;

        return view('serials::serials.show', ['unit' => $row, 'cost' => $bought === null || (float) $bought->qty <= 0 ? null : (int) round($bought->paisa / (float) $bought->qty),
            'warranties' => Access::allows('commerce.phone_shop.warranty.view') ? Warranty::query()->where('serial_unit_id', $row->getKey())->with('center')->orderByDesc('starts_on')->orderByDesc('created_at')->get() : collect(),
            'claims' => Access::allows('commerce.phone_shop.warranty.view') ? WarrantyClaim::query()->where('serial_unit_id', $row->getKey())->orderByDesc('no')->get() : collect(),
            // The same number may have come back as another piece.
            'others' => SerialUnit::query()->whereKeyNot($row->getKey())->where('state', '!=', SerialUnit::DROPPED)->whereIn('id', DB::table('serial_numbers')->where('business_id', $business->getKey())->whereIn('number', array_filter([$row->number, $row->number2]))->select('serial_unit_id'))->with('item')->orderBy('created_at')->get()]);
    }

    public function update(UnitRequest $request, string $unit): RedirectResponse
    {
        return $this->doing(function () use ($request, $unit) {
            $v = $request->validated();
            SerialBook::renumber(CurrentBusiness::get(), $this->find(CurrentBusiness::get(), $unit), ['number' => $v['number'], 'number2' => $v['number2'] ?? null, 'anyway' => (bool) $v['anyway']], $v['word'], (string) $request->user()->getKey());

            return redirect()->route('panel.serials.show', $unit)->with('success', __('serials.renumbered'));
        });
    }

    public function gone(UnitRequest $request, string $unit): RedirectResponse
    {
        return $this->doing(function () use ($request, $unit) {
            SerialBook::gone(CurrentBusiness::get(), $this->find(CurrentBusiness::get(), $unit), $request->validated('kind'), $request->validated('word'), (string) $request->user()->getKey());

            return redirect()->route('panel.serials.show', $unit)->with('success', __('serials.gone_done'));
        });
    }

    public function found(UnitRequest $request, string $unit): RedirectResponse
    {
        return $this->doing(function () use ($request, $unit) {
            SerialBook::found(CurrentBusiness::get(), $this->find(CurrentBusiness::get(), $unit), $request->validated('word'), (string) $request->user()->getKey());

            return redirect()->route('panel.serials.show', $unit)->with('success', __('serials.found_done'));
        });
    }

    public function destroy(string $unit): RedirectResponse
    {
        return $this->doing(function () use ($unit) {
            SerialBook::drop(CurrentBusiness::get(), $this->find(CurrentBusiness::get(), $unit));

            return redirect()->route('panel.serials.index')->with('success', __('serials.dropped'));
        });
    }

    private function find(Business $business, string $id): SerialUnit
    {
        return SerialUnit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($id);
    }

    /** @param array{q: string, item: string, state: string} $f @return Builder<SerialUnit> */
    private function filtered(Business $business, array $f): Builder
    {
        $part = Serials::clean($f['q']);

        return SerialUnit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', '!=', SerialUnit::DROPPED)->with(['item', 'purchase', 'sale'])
            ->when($f['item'] !== '', fn ($q) => $q->where('item_id', $f['item']))->when($f['state'] !== '', fn ($q) => $q->where('state', $f['state']))
            ->when($part !== null, fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', '%'.addcslashes($part, '%_\\').'%')->orWhere('number2', 'like', '%'.addcslashes($part, '%_\\').'%')))
            ->orderByRaw("case when state = 'in_stock' then 0 else 1 end")->orderByDesc('created_at')->orderBy('number')->orderBy('id');
    }
}
