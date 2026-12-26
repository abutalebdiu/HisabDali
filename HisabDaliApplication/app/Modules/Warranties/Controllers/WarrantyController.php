<?php

namespace App\Modules\Warranties\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\PhoneGoods\Support\ShopSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Warranties\Models\ServiceCenter;
use App\Modules\Warranties\Models\Warranty;
use App\Modules\Warranties\Models\WarrantyClaim;
use App\Modules\Warranties\Requests\WarrantyRequest;
use App\Modules\Warranties\Support\ClaimReport;
use App\Modules\Warranties\Support\Warranties;
use App\Modules\Warranties\Support\WarrantyList;
use App\Modules\Warranties\Support\WarrantyText;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M63.02 "Is there a warranty?", one warranty, its card to print and to copy. Written by hand (batch 38): warranties come from the sale. */
class WarrantyController extends Controller
{
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $text = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $filters = ['q' => mb_substr($text('q'), 0, 60), 'tab' => in_array($text('tab'), WarrantyList::TABS, true) ? $text('tab') : ''];
        $query = WarrantyList::filtered($business, $filters);

        if (is_string($format = $request->query('export')) && $format !== '') {
            return ClaimReport::warranties($business, $request->user(), $query->limit(20000)->get(), array_filter([__('warranties.show') => $filters['tab'] === '' ? null : __('warranties.tabs.'.$filters['tab']), __('ui.search') => $filters['q']]), $format);
        }

        $rows = $query->paginate((int) ShopSettings::get('per_page'))->withQueryString();

        return view('warranties::warranties.index', ['rows' => $rows, 'filters' => $filters, 'filtered' => array_filter($filters) !== [], 'formats' => $rows->isEmpty() ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(ClaimReport::LIST))]);
    }

    public function show(string $warranty): View
    {
        $row = Warranty::query()->with(['item', 'unit', 'sale.party', 'center'])->findOrFail($warranty);

        return view('warranties::warranties.show', ['warranty' => $row, 'text' => WarrantyText::of(CurrentBusiness::get(), $row), 'centers' => ServiceCenter::options((string) CurrentBusiness::id()), 'claims' => WarrantyClaim::query()->where('warranty_id', $row->getKey())->orderByDesc('no')->get()]);
    }

    public function update(WarrantyRequest $request, string $warranty): RedirectResponse
    {
        Warranties::change(CurrentBusiness::get(), Warranty::query()->findOrFail($warranty), $request->validated());

        return redirect()->route('panel.warranties.show', $warranty)->with('success', __('warranties.changed'));
    }

    public function card(Request $request, string $warranty): View
    {
        $row = Warranty::query()->with(['item', 'unit', 'sale', 'center'])->findOrFail($warranty);

        return $this->paper($request, $row->sale, collect([$row]), ['route' => 'panel.warranties.card', 'id' => $row->getKey()]);
    }

    /** All cards of a memo on one sheet. */
    public function cards(Request $request, string $sale): View
    {
        $rows = Warranty::query()->where('voucher_id', $sale)->where('state', Warranty::ACTIVE)->with(['item', 'unit', 'sale', 'center'])->orderBy('created_at')->orderBy('id')->get();
        abort_if($rows->isEmpty(), 404);

        return $this->paper($request, $rows->first()->sale, $rows, ['route' => 'panel.warranties.cards', 'id' => $sale]);
    }

    /** @param Collection<int, Warranty> $rows @param array{route: string, id: string} $self */
    private function paper(Request $request, Voucher $sale, Collection $rows, array $self): View
    {
        $paper = in_array($request->query('paper'), ['a6', 'thermal80'], true) ? (string) $request->query('paper') : 'a6';
        // A6 is the A5 sheet made smaller (the head of the page says so).
        $layout = PrintLayout::for(CurrentBusiness::get(), 'receipt', null, $paper === 'a6' ? 'a5' : $paper);

        return view('warranties::warranties.card', ['layout' => $layout, 'paper' => $paper, 'title' => __('warranties.card.title', [], $layout['language']), 'docNumber' => $sale->number, 'docDate' => PrintLayout::num($layout, $sale->voucher_date->format('d-m-Y')), 'rows' => $rows, 'self' => $self]);
    }
}
