<?php

namespace App\Modules\BakeDays\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BakeDays\Support\Shelf;
use App\Modules\BakeGoods\Controllers\BakeRefuses;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeGoods\Support\BakeSettings;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M67.02 "মেয়াদ": how old what stands there is by an estimate, and labels with the days for packed goods. Added by hand (batch 40). */
class BakeShelfController extends Controller
{
    use BakeRefuses;

    /** Labels on one page. */
    private const LABELS_MAX = 100;

    public function index(): View
    {
        $b = CurrentBusiness::get();

        return view('bake_days::bake_days.shelf', ['rows' => Shelf::of($b, (string) Stores::ensureDefault($b)->getKey()), 'goods' => BakeBook::made($b), 'today' => BakeSettings::today(), 'mayWrite' => Access::allows('commerce.bakery.batch.record')]);
    }

    /** Name, made on, packed on, last day: as many as asked for. */
    public function label(Request $request, string $item): View
    {
        $b = CurrentBusiness::get();
        $good = BakeBook::find($b, $item);
        abort_unless($good?->isMade() ?? false, 404);
        $made = $this->day($request);
        $packed = is_string($v = $request->query('packed')) ? ReportPeriod::date($v) : null;
        // Packed on the day it was made or after it.
        $packed = $packed === null || $packed < $made || $packed > BakeSettings::today() ? $made : $packed;
        $n = is_string($v = $request->query('n')) ? BanglaInput::number($v) : null;

        return view('bake_days::bake_days.label', ['good' => $good, 'business' => $b, 'made' => CarbonImmutable::parse($made), 'packed' => CarbonImmutable::parse($packed), 'last' => $good->shelf_days === null ? null : CarbonImmutable::parse($made)->addDays($good->shelf_days), 'n' => is_numeric($n) ? max(1, min(self::LABELS_MAX, (int) $n)) : 12, 'max' => self::LABELS_MAX]);
    }
}
