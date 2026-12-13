<?php

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Reports\Support\ReportSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M23.06 Report hub (PG-W19 left column, the web form of PG-A54). Added by hand.
 *
 * Lists the registry's report entries this person may open in this business
 * (FR-M23.06-03): module on, business type, view key. Grouped by
 * BR-M23.06-03 (a group with nothing visible is not shown), with group chips
 * and a search box q (1–40 characters, Bangla and English names, digits
 * normalized). Each entry shows its one-line description, the "internet
 * ছাড়াও চলে" badge when offline = local, and the file types this person may
 * export. No key of its own: any active member may open the hub, and with
 * nothing to show it says MSG-M23.06-01.
 */
class ReportHubController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $all = ReportRegistry::reports($business, $request->user());
        $groups = ReportRegistry::groupsOf($all);

        $group = (string) $request->query('group', '');
        $group = in_array($group, array_column($groups, 'key'), true) ? $group : null;

        $q = self::fold(Str::limit(trim((string) $request->query('q', '')), (int) ReportSettings::get('report.search_max'), ''));

        $items = array_values(array_filter($all, fn (array $e) => ($group === null || $e['group'] === $group)
            && ($q === '' || str_contains(self::fold($e['label_bn'].' '.$e['label_en'].' '.$e['description_bn'].' '.$e['description_en'].' '.($e['doc_id'] ?? '')), $q))));

        $byGroup = [];
        foreach ($items as $e) {
            $byGroup[$e['group']][] = $e;
        }

        return view('reports::reports.index', [
            'business' => $business,
            'groups' => $groups,
            'group' => $group,
            'q' => trim((string) $request->query('q', '')),
            'byGroup' => $byGroup,
            'total' => count($all),
        ]);
    }

    /** Lower case with Bangla digits as Latin, so "রিপোর্ট ২" and "report 2" are compared alike (BR-TXT-03). */
    private static function fold(string $text): string
    {
        return mb_strtolower(strtr($text, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
    }
}
