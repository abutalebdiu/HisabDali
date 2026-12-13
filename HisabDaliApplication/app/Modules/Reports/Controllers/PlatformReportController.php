<?php

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Business\BusinessSetup;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * M23.06 Admin: platform reports (PG-D22 list in R1) and the read-only
 * catalogue of every report and card (FR-M23.06-05, -12). Added by hand.
 *
 *  - "প্ল্যাটফর্ম রিপোর্ট": the platform entries the admin's keys open
 *    (ReportRegistry::platformReports), for the admin menu item "report"
 *    (admin.report.view).
 *  - "রিপোর্ট ও কার্ডের তালিকা": every entry of every module with its keys,
 *    formats and offline mode and the number of businesses where its module
 *    is on. Shown to holders of admin.module.update (stand-in for
 *    admin.module.view, which does not exist yet). Nothing can be changed here.
 */
class PlatformReportController extends Controller
{
    public function index(Request $request): View
    {
        $admin = $request->user('admin') ?? $request->user();
        $reports = ReportRegistry::platformReports($admin);
        $showCatalogue = ReportAccess::adminHolds($admin, 'admin.module.update');

        $catalogue = [];
        if ($showCatalogue) {
            $all = ReportRegistry::all();
            $counts = self::businessesOn();

            foreach ([...$all['reports'], ...$all['cards']] as $e) {
                $code = ModuleSwitch::code($e['module']);
                $catalogue[] = $e + ['businesses_on' => $code === null ? null : ($counts[$code] ?? 0)];
            }
        }

        return view('reports::admin.index', [
            'reports' => $reports,
            'catalogue' => $catalogue,
            'showCatalogue' => $showCatalogue,
            'registryErrors' => $showCatalogue ? ReportRegistry::errors() : [],
        ]);
    }

    /** Plan code => number of businesses where it is on (always-on codes: every business). @return array<string, int> */
    private static function businessesOn(): array
    {
        $counts = BusinessModule::query()->where('enabled', true)->selectRaw('module, count(*) as n')->groupBy('module')->pluck('n', 'module')->map(fn ($n) => (int) $n)->all();
        $total = Business::query()->count();

        try {
            $always = ModuleCatalog::alwaysOn();
        } catch (Throwable) {
            $always = [];
        }

        foreach (array_unique([...$always, ...BusinessSetup::CORE_MODULES]) as $code) {
            $counts[$code] = $total;
        }

        return $counts;
    }
}
