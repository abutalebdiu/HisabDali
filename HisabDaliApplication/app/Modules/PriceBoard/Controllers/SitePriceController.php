<?php

namespace App\Modules\PriceBoard\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PriceBoard\Support\Board;
use App\Modules\PriceBoard\Support\BoardSettings;
use App\Modules\PriceBoard\Support\Chart;
use App\Modules\PriceBoard\Support\Place;
use App\Modules\PriceBoard\Support\PublicBoard;
use App\Modules\PriceBoard\Support\Trend;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\Site\Locations;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M29.02 Prices for everybody, without an account (/market_prices). Added by hand (batch 25). */
class SitePriceController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(BoardSettings::get('public_on') === 1, 404);
        $district = $this->district($request);

        return view('price_board::site.index', ['rows' => PublicBoard::list($district), 'district' => $district, 'place' => Place::district($district), 'weight' => Board::weight($request->query('unit'))]);
    }

    public function show(Request $request, string $subject): View
    {
        abort_unless(BoardSettings::get('public_on') === 1, 404);
        $district = $this->district($request);
        $days = Trend::days($request->query('days'));
        $one = PublicBoard::one($subject, $district, $days);
        abort_if($one === null, 404);
        $weight = Board::weight($request->query('unit'));
        $unit = $weight !== null && in_array($one['subject']['unit'], Board::WEIGHTS, true) ? $weight : $one['subject']['unit'];
        $join = BoardSettings::get('join_days');

        return view('price_board::site.show', [
            'one' => $one, 'name' => $one['subject'][app()->getLocale() === 'en' ? 'en' : 'bn'], 'district' => $district, 'place' => Place::district($district), 'days' => $days, 'weight' => $weight, 'unit' => $unit, 'join' => $join,
            'chart' => $one['days'] === [] ? null : Chart::of($one['days'], $one['from'], $one['to'], $unit, $join),
        ]);
    }

    /** What the address says ("all" = the country), else where the visitor is known to be. */
    private function district(Request $request): ?string
    {
        $key = $request->query('district');

        if (is_string($key) && $key !== '') {
            return Locations::district($key) === null ? null : $key;
        }

        $own = BuyerArea::district();

        return Locations::district($own) === null ? null : $own;
    }
}
