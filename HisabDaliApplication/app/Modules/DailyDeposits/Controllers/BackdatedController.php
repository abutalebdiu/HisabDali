<?php

namespace App\Modules\DailyDeposits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DailyDeposits\Support\BackdatedList;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M38.05 What was written later than its day, by whom and why; print=1 is the page for paper. Added by hand (batch 22). */
class BackdatedController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $id = (string) $business->getKey();
        $today = DailySettings::today();
        $to = self::date($request->query('to'), $today) ?? $today;
        $from = self::date($request->query('from'), $today) ?? CarbonImmutable::parse($to)->subDays(29)->toDateString();
        [$from, $to] = [min($from, $to), max($from, $to)];
        $people = BackdatedList::people($id, $from, $to);
        $by = is_string($request->query('by')) && Str::isUuid($request->query('by')) && isset($people[$request->query('by')]) ? $request->query('by') : null;
        $print = $request->boolean('print');
        $query = BackdatedList::query($id, $from, $to, $by);
        $sums = BackdatedList::sums($query);
        $sorted = (clone $query)->orderByDesc('x.written_at')->orderBy('x.kind')->orderBy('x.party_id')->orderBy('x.day')->orderBy('x.voucher_id');
        $rows = $print ? $sorted->limit((int) DailySettings::get('late_print_max'))->get() : $sorted->paginate((int) DailySettings::get('late_per_page'))->withQueryString();

        return view($print ? 'daily_deposits::backdated.print' : 'daily_deposits::backdated.index', [
            'business' => $business, 'from' => $from, 'to' => $to, 'today' => $today, 'by' => $by, 'people' => $people, 'rows' => $rows, 'sums' => $sums, 'names' => BackdatedList::names($id, $print ? $rows : $rows->getCollection()),
        ]);
    }

    private static function date(mixed $given, string $today): ?string
    {
        $day = is_string($given) ? trim((string) BanglaInput::digits($given)) : '';

        return preg_match('/^20\d{2}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) ? min($day, $today) : null;
    }
}
