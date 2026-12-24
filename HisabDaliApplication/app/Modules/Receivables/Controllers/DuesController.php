<?php

namespace App\Modules\Receivables\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Parties\Models\Party;
use App\Modules\Receivables\Support\DuesBook;
use App\Modules\Receivables\Support\ReceivablesSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * M13.04 "পাওনা-দেনা" (PG-W17): who owes the farm and whom the farm owes,
 * with ages, and one party's open items (SRS R1 Part 4b FR-M13.04-01 to
 * -08, -12, -13). Read only. Export (FR-M13.04-11) and the weekly summary
 * (FR-M13.04-09) are not built.
 */
class DuesController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $filters = $this->filters($request);
        $all = DuesBook::rows((string) $business->getKey(), $filters['as_of']);
        $result = DuesBook::filter($all, $filters);

        $perPage = (int) ReceivablesSettings::get('per_page');
        $page = max(1, (int) $request->query('page', 1));
        $rows = new LengthAwarePaginator(
            array_slice($result['rows'], ($page - 1) * $perPage, $perPage),
            count($result['rows']),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('receivables::dues.index', [
            'rows' => $rows,
            'totals' => $result['totals'],
            'filters' => $filters,
            'anyAtAll' => $all !== [],
            'locked' => $this->locked($business, $filters['as_of']),
            'groups' => array_keys(ReceivablesSettings::groups()),
        ]);
    }

    public function show(Request $request, Party $party): View
    {
        $business = CurrentBusiness::get();
        $asOf = LedgerReport::pickDate($request->query('as_of'), LedgerReport::today());
        $rows = DuesBook::forParty((string) $business->getKey(), (string) $party->getKey(), $asOf);
        // Batch 30 (M48.01): that somebody is a donor or a member is told only to who may see that list; whoever owes something stands in the list of dues anyway.
        abort_if($rows === [] && Party::query()->shown()->whereKey($party->getKey())->doesntExist(), 404);
        $reminderGroups = (array) ReceivablesSettings::get('reminder_groups');

        // FR-M13.04-08: the reminder text for a পাবো row of a customer or a loan given.
        $owed = array_sum(array_map(fn ($r) => $r['amount'], array_filter($rows, fn ($r) => $r['side'] === DuesBook::RECEIVE && ! $r['advance'] && in_array($r['group'], $reminderGroups, true))));

        return view('receivables::dues.show', [
            'party' => $party,
            'rows' => $rows,
            'asOf' => $asOf,
            'locked' => $this->locked($business, $asOf),
            'reminder' => $owed > 0 ? __('dues.reminder_text', [
                'party' => $party->name,
                'business' => $business->name,
                'date' => \App\Support\Display::date(\Illuminate\Support\Carbon::parse($asOf)),
                'amount' => \App\Modules\Ledger\Support\Money::show($owed),
            ]) : null,
        ]);
    }

    /** The page's filters (PG-W17 input fields). */
    private function filters(Request $request): array
    {
        $groups = array_keys(ReceivablesSettings::groups());
        $q = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, (int) ReceivablesSettings::get('q_max')) : '';

        return [
            'as_of' => LedgerReport::pickDate($request->query('as_of'), LedgerReport::today()),
            'group' => in_array($request->query('group'), $groups, true) ? $request->query('group') : 'all',
            'side' => in_array($request->query('side'), [DuesBook::RECEIVE, DuesBook::PAY], true) ? $request->query('side') : null,
            'bucket' => in_array($request->query('bucket'), DuesBook::BUCKETS, true) ? $request->query('bucket') : null,
            'q' => $q,
            'sort' => in_array($request->query('sort'), (array) ReceivablesSettings::get('sorts'), true) ? $request->query('sort') : (string) ReceivablesSettings::get('default_sort'),
        ];
    }

    /** MSG-M13.04-13: the date is on or before the lock date. */
    private function locked($business, string $asOf): bool
    {
        $lock = $business->getAttribute('lock_date');

        return $lock && $asOf <= \Carbon\Carbon::parse($lock)->toDateString();
    }
}
