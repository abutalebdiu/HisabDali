<?php

namespace App\Modules\MosqueAssets\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueAssets\Models\MosqueAsset;
use App\Modules\MosqueAssets\Requests\AssetsRequest;
use App\Modules\MosqueAssets\Support\AssetsBook;
use App\Modules\MosqueAssets\Support\AssetsSettings;
use App\Modules\MosqueAssets\Support\Register;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M48.07 All assets on paper and in Excel, and the yearly look over the things. Added by hand (batch 30). */
class AssetsListController extends Controller
{
    use AssetsPages;

    public const KEY = 'community.mosque.assets';

    /** Every thing with a tick, how many, where and in what state. */
    public function look(): View
    {
        [$things, $rows] = $this->things();

        return view('mosque_assets::look', ['things' => $things, 'rows' => $rows, 'business' => self::business(), 'today' => now('Asia/Dhaka')->toDateString()]);
    }

    public function saveLook(AssetsRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $count = Register::look(self::business(), (string) $request->validated('day'), $request->looked(), (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_assets.index', ['group' => 'things'])->with('success', __('mosque_assets.done.looked', ['count' => Display::number((string) $count)]));
        }, route('panel.mosque_assets.look'));
    }

    /** The same list on paper, to go round with a pen. */
    public function lookPaper(): View
    {
        [$things, $rows] = $this->things();

        return $this->sheet('look', ['things' => $things, 'rows' => $rows]);
    }

    /** Land, buildings and things on paper, without the sums of rent. */
    public function paper(): View
    {
        $places = AssetsBook::query(self::business(), 'places')->active()->orderBy('asset_type')->orderBy('name')->get();
        [$things, $rows] = $this->things();

        return $this->sheet('list', ['places' => $places, 'things' => $things, 'rows' => $rows->union(AssetsBook::rows($places)), 'business' => self::business()]);
    }

    /** Everything in one table with what came in for each (?export=pdf|xlsx|csv). */
    public function report(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $assets = AssetsBook::query($business)->active()->orderBy('asset_type')->orderBy('name')->get();
        $own = AssetsBook::rows($assets);
        $income = AssetsBook::income($business, $period->from->toDateString(), $period->to->toDateString());
        $keys = ['code', 'name', 'type', 'came', 'mouza', 'dag', 'khatian', 'area', 'deed', 'waqf_no', 'use', 'pieces', 'kept_at', 'condition', 'agreed', 'income'];
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('mosque_assets.columns.'.$k), 'money' => in_array($k, ['agreed', 'income'], true), 'numeric' => in_array($k, ['pieces', 'agreed', 'income'], true)], $keys);
        $rows = $assets->map(fn (Asset $a) => $this->cells($a, $own[(string) $a->getKey()] ?? null, $income[(string) $a->getKey()] ?? 0))->all();
        $totals = $rows === [] ? null : ['code' => (string) __('reports.total'), 'agreed' => Money::show((int) $own->sum(fn (MosqueAsset $m) => (int) AssetsBook::agreed($m))), 'income' => Money::show(array_sum(array_intersect_key($income, array_flip($assets->map(fn (Asset $a) => (string) $a->getKey())->all()))))] + array_fill_keys($keys, '');
        $entry = ReportRegistry::find(self::KEY);
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true, []);
        }

        return view('mosque_assets::report', ['entry' => $entry, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'period' => $period, 'formats' => ReportAccess::exportFormats($business, $request->user(), $entry)]);
    }

    /** @return array<string, string> */
    private function cells(Asset $asset, ?MosqueAsset $row, int $income): array
    {
        $agreed = $row === null ? null : AssetsBook::agreed($row);

        return ['code' => (string) $asset->code, 'name' => (string) $asset->name, 'type' => $asset->typeLabel(), 'came' => implode(', ', array_filter([$row?->came ? __('mosque_assets.came.'.$row->came) : null, $row?->came_by, $row?->came_on ? Display::date($row->came_on) : null])),
            'mouza' => (string) $row?->mouza, 'dag' => Display::digits((string) $row?->dag), 'khatian' => Display::digits((string) $row?->khatian), 'area' => AssetsBook::area($asset, self::business()), 'deed' => implode(', ', array_filter([Display::digits((string) $row?->deed_no), $row?->deed_on ? Display::date($row->deed_on) : null])), 'waqf_no' => Display::digits((string) $row?->waqf_no),
            'use' => implode(', ', array_filter([$row?->used_for ? __('mosque_assets.uses.'.$row->used_for) : null, $row?->used_by])), 'pieces' => $row?->pieces === null ? '' : Display::number((string) $row->pieces), 'kept_at' => (string) $row?->kept_at, 'condition' => $row?->condition ? (string) __('mosque_assets.conditions.'.$row->condition) : '',
            'agreed' => $agreed === null ? '' : Money::show($agreed), 'income' => $income === 0 ? '' : Money::show($income)];
    }

    /** @return array{0: Collection<int, Asset>, 1: Collection<string, MosqueAsset>} */
    private function things(): array
    {
        $things = AssetsBook::query(self::business(), 'things')->active()->orderBy('name')->limit((int) AssetsSettings::get('look_max'))->get();

        return [$things, AssetsBook::rows($things)];
    }

    /** @param array<string, mixed> $with */
    private function sheet(string $page, array $with): View
    {
        $layout = PrintLayout::for(self::business(), 'receipt', null, 'a4');

        return view('mosque_assets::print.'.$page, $with + ['layout' => ['show_signature' => false] + $layout, 'title' => __('mosque_assets.paper.'.$page, [], $layout['language']), 'docNumber' => '', 'docDate' => PrintLayout::date($layout, now('Asia/Dhaka')->toDateString())]);
    }
}
