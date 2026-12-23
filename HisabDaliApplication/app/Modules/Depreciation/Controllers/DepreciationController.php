<?php

namespace App\Modules\Depreciation\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Assets\Support\AssetTypes;
use App\Modules\Depreciation\Requests\SettingsRequest;
use App\Modules\Depreciation\Support\DepreciationReport;
use App\Modules\Depreciation\Support\DepreciationSettings;
use App\Modules\Depreciation\Support\Register;
use App\Modules\Depreciation\Support\Runs;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\YearClose\Support\FiscalYear;
use App\Modules\YearClose\Support\Years;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M33.05 The register of assets with their value in the books, and the rules of the business. Added by hand (batch 25). */
class DepreciationController extends Controller
{
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $today = DepreciationSettings::today();
        $years = self::years($business);
        $start = is_string($request->query('year')) && isset($years[$request->query('year')]) ? $request->query('year') : FiscalYear::start($today, $business);
        $to = min(FiscalYear::end($start), $today);
        $types = array_diff_key(AssetTypes::forBusiness($business), array_flip((array) DepreciationSettings::get('not_types')));
        $type = is_string($request->query('type')) && isset($types[$request->query('type')]) ? $request->query('type') : null;
        $register = Register::of($business, $start, $to, $type);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return DepreciationReport::register($business, $request->user(), $start, $to, $register, array_filter([__('depreciation.fields.year') => $years[$start], __('depreciation.fields.type') => $type === null ? null : $types[$type]]), $format);
        }

        $missing = Register::missing($business);

        return view('depreciation::books.index', [
            'years' => $years, 'year' => $start, 'to' => $to, 'types' => $types, 'type' => $type, 'register' => $register, 'waiting' => Runs::waiting($business), 'missingCount' => (clone $missing)->count(),
            'missing' => $missing->limit((int) DepreciationSettings::get('per_page'))->get(), 'formats' => $register['rows'] === [] ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(DepreciationReport::REGISTER)),
        ]);
    }

    public function settings(): View
    {
        $business = CurrentBusiness::get();
        $start = FiscalYear::start(DepreciationSettings::today(), $business);
        $years = [];

        for ($i = 0; $i < (int) DepreciationSettings::get('start_years'); $i++) {
            $years[$start] = self::yearName($start);
            $start = CarbonImmutable::parse($start)->subYearNoOverflow()->toDateString();
        }

        $settings = DepreciationSettings::of($business);

        return view('depreciation::settings.edit', ['settings' => $settings, 'years' => $years + [$settings['start_on'] => self::yearName($settings['start_on'])]]);
    }

    public function save(SettingsRequest $request): RedirectResponse
    {
        DepreciationSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.depreciation.settings')->with('success', __('depreciation.done.settings'));
    }

    /** First day => name, newest first, from the first year in the books. @return array<string, string> */
    private static function years(Business $business): array
    {
        $out = [];
        $first = Years::firstStart($business);

        for ($start = FiscalYear::start(DepreciationSettings::today(), $business); $start >= $first && count($out) < 20; $start = CarbonImmutable::parse($start)->subYearNoOverflow()->toDateString()) {
            $out[$start] = self::yearName($start);
        }

        return $out;
    }

    private static function yearName(string $start): string
    {
        return Display::digits(FiscalYear::name($start));
    }
}
