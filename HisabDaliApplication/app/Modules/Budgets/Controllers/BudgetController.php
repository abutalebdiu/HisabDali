<?php

namespace App\Modules\Budgets\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Modules\Budgets\Models\Budget;
use App\Modules\Budgets\Requests\BudgetRequest;
use App\Modules\Budgets\Support\BudgetException;
use App\Modules\Budgets\Support\BudgetReport;
use App\Modules\Budgets\Support\Budgets;
use App\Modules\Budgets\Support\BudgetSettings;
use App\Modules\Budgets\Support\Headings;
use App\Modules\Budgets\Support\MonthList;
use App\Modules\Budgets\Support\Months;
use App\Modules\Budgets\Support\Sheet;
use App\Modules\Budgets\Support\Suggestions;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M23.07 The budget of a month next to its spending, the months there are, and the form. Added by hand (batch 23). */
class BudgetController extends Controller
{
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $month = $this->month($request);
        $asset = $this->asset($request);
        $entry = ReportRegistry::find(BudgetReport::KEY);
        $sheet = Sheet::of($business, $month, $asset?->getKey());
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            // A month that has not begun has nothing to print.
            return $month > Months::now() ? redirect()->route('panel.budgets.index', $this->query($month, $asset))->with('error', __('budgets.errors.future'))
                : BudgetReport::respond($business, $request->user(), $entry, $sheet, $asset, $format);
        }

        $first = Months::first($month);

        return view('budgets::budgets.index', [
            'sheet' => $sheet, 'month' => $month, 'asset' => $asset, 'home' => BudgetSettings::isHome($business), 'query' => $this->query($month, $asset),
            // Assets that have a budget of their own this month.
            'assets' => Asset::query()->whereIn('id', Budget::query()->where('month', $first)->whereNotNull('asset_id')->select('asset_id'))->orderBy('code')->get(['id', 'code', 'name']),
            'copy' => $sheet->isEmpty() && Budgets::lines((string) $business->getKey(), Months::add($month, -1), $asset?->getKey()) !== [],
            'formats' => $month > Months::now() || $sheet->isEmpty() ? [] : ReportAccess::exportFormats($business, $request->user(), $entry),
        ]);
    }

    public function months(Request $request): View
    {
        return view('budgets::budgets.months', ['months' => MonthList::page(CurrentBusiness::get(), (int) $request->query('page', 1))]);
    }

    public function edit(Request $request): View
    {
        $business = CurrentBusiness::get();
        $id = (string) $business->getKey();
        $month = $this->month($request);
        $asset = $this->asset($request);
        $headings = Headings::of($id);
        $lines = Budgets::lines($id, $month, $asset?->getKey());
        $found = Suggestions::for($id, $month, $headings, $asset?->getKey());

        return view('budgets::budgets.edit', [
            'month' => $month, 'asset' => $asset, 'home' => BudgetSettings::isHome($business), 'query' => $this->query($month, $asset),
            // The headings a person can pick, and any other that has a budget or cost something lately.
            'rows' => array_filter($headings->rows, fn (array $h) => $h['offered'] || isset($lines[$h['id']]) || ($found['rows'][$h['id']]['average'] ?? 0) > 0),
            'headings' => $headings, 'lines' => $lines, 'found' => $found,
            'choices' => collect(range(0, 12))->map(fn (int $n) => Months::add(Months::now(), $n - 1))->push($month)->unique()->sort()->mapWithKeys(fn (string $m) => [$m => Months::label($m)])->all(),
            'assets' => Asset::options(),
            'copy' => Budgets::lines($id, Months::add($month, -1), $asset?->getKey()) !== [],
        ]);
    }

    public function save(BudgetRequest $request): RedirectResponse
    {
        try {
            $filled = Budgets::save(CurrentBusiness::get(), $request->month(), $request->asset(), $request->amounts(), $request->fill(), (string) $request->user()->getKey());
        } catch (BudgetException $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        $query = array_filter(['month' => $request->month(), 'asset' => $request->asset()]);

        if ($request->fill() === null) {
            return redirect()->route('panel.budgets.index', $query)->with('success', __('budgets.done.saved', ['month' => Months::label($request->month())]));
        }

        return redirect()->route('panel.budgets.edit', $query)->with($filled > 0 ? 'success' : 'error', $filled > 0 ? __('budgets.done.filled', ['count' => Display::number($filled)]) : __('budgets.errors.nothing'));
    }

    private function month(Request $request): string
    {
        $month = Months::parse($request->query('month')) ?? Months::now();

        return Months::inReach($month) ? $month : Months::now();
    }

    /** An asset of this business; of another it is not found. */
    private function asset(Request $request): ?Asset
    {
        $id = $request->query('asset');

        if ($id === null || $id === '') {
            return null;
        }

        abort_unless(is_string($id) && Str::isUuid($id), 404);

        return Asset::query()->findOrFail($id);
    }

    /** @return array<string, string> */
    private function query(string $month, ?Asset $asset): array
    {
        return array_filter(['month' => $month, 'asset' => $asset === null ? null : (string) $asset->getKey()]);
    }
}
