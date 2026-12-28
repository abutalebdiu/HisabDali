<?php

namespace App\Modules\SmallGoods\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BookGoods\Controllers\BookRefuses;
use App\Modules\BookGoods\Support\BookReport;
use App\Modules\BookGoods\Support\BookSettings;
use App\Modules\BookGoods\Support\BookShelf;
use App\Modules\BookGoods\Support\BookSold;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SmallGoods\Requests\SmallSheetRequest;
use App\Modules\SmallGoods\Support\SmallLabels;
use App\Modules\SmallGoods\Support\SmallSheet;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M66.02 Small goods: the list with labels to print, many at once, and what
 * sells. The goods are rows of book_goods beside ordinary items. Written by
 * hand (batch 39): the list is a form for labels, the sheet makes many rows.
 */
class SmallGoodController extends Controller
{
    use BookRefuses;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $text = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $filters = ['q' => mb_substr($text('q'), 0, 100), 'kind' => in_array($text('kind'), SmallSheet::KINDS, true) ? $text('kind') : ''];
        $goods = BookShelf::query($business, $filters + ['kinds' => SmallSheet::KINDS])->paginate(config('hisabdali.lists.per_page'))->withQueryString();
        $labels = ModuleSwitch::on($business, 'M14') && Access::allows('commerce.pos.label.print');

        return view('small_goods::small_goods.index', ['goods' => $goods, 'filters' => $filters, 'filtered' => array_filter($filters) !== [], 'labels' => $labels, 'came' => $labels ? SmallLabels::came($business, $goods->pluck('item_id')->map(strval(...))->all()) : []]);
    }

    /** To the common page of labels with goods and numbers chosen; one without a code gets one first. */
    public function labels(Request $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $chosen = array_filter(is_array($request->input('pick')) ? $request->input('pick') : [], fn ($id) => is_string($id) && Str::isUuid($id));
        $ids = BookShelf::of($business, array_values($chosen))->keys()->all();

        if ($ids === []) {
            return back()->with('error', __('small_goods.errors.pick'));
        }

        $typed = is_array($request->input('n')) ? $request->input('n') : [];
        $n = fn (string $id) => max(1, (int) (is_scalar($typed[$id] ?? null) ? BanglaInput::number((string) $typed[$id]) : 1));
        $given = Access::allows('core.inventory.item.update') ? SmallLabels::codes($business, $ids) : 0;
        $to = redirect()->route('panel.pos.labels', ['copies' => array_combine($ids, array_map($n, $ids))]);

        return $given === 0 ? $to : $to->with('success', trans_choice('small_goods.codes', $given, ['n' => Display::number($given)]));
    }

    public function sheet(): View
    {
        return view('small_goods::small_goods.sheet', ['count' => max(BookSettings::get('sheet_rows'), count(is_array(old('rows')) ? old('rows') : []))]);
    }

    public function storeSheet(SmallSheetRequest $request): RedirectResponse
    {
        $rows = $request->typed();

        if ($rows === []) {
            return back()->with('error', __('small_goods.errors.empty'));
        }

        return $this->doing(function () use ($request, $rows) {
            $done = SmallSheet::save(CurrentBusiness::get(), $rows, (string) $request->user()->getKey());
            $said = $done['made'] === 0 ? null : trans_choice('small_goods.sheet.made', $done['made'], ['n' => Display::number($done['made'])]);

            if ($done['refused'] === []) {
                return redirect()->route('panel.small_goods.index')->with('success', $said);
            }

            // Only what was refused stays on the page, with its reason beside it.
            $errors = [];

            foreach (array_values($done['refused']) as $i => $fields) {
                foreach ($fields as $field => $words) {
                    $errors['rows.'.$i.'.'.$field] = $words;
                }
            }

            $to = redirect()->route('panel.small_goods.sheet')->withInput(['rows' => array_values(array_intersect_key($rows, $done['refused']))])->withErrors($errors)->with('error', trans_choice('small_goods.sheet.refused', count($done['refused']), ['n' => Display::number(count($done['refused']))]));

            return $said === null ? $to : $to->with('success', $said);
        });
    }

    public function sold(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $rows = BookSold::rows($business, $period, SmallSheet::KINDS);

        if (is_string($format = $request->query('export')) && $format !== '') {
            return BookReport::small($business, $request->user(), $period, $rows, $format);
        }

        $most = BookSettings::get('top_rows');

        return view('small_goods::small_goods.sold', [
            'period' => $period, 'rows' => $rows->filter(fn (array $r) => $r['qty'] > 0)->sortByDesc('qty')->take($most)->values(), 'slow' => BookSold::slow($business, SmallSheet::KINDS)->take($most), 'low' => BookSold::low($business, SmallSheet::KINDS)->take($most),
            'slowDays' => BookSettings::get('slow_days'), 'formats' => ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(BookReport::SMALL)),
        ]);
    }
}
