<?php

namespace App\Modules\BrickGoods\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\BrickGoods\Models\BrickSorting;
use App\Modules\BrickGoods\Requests\BrickSortingRequest;
use App\Modules\BrickGoods\Support\Classes;
use App\Modules\BrickGoods\Support\GoodsSettings;
use App\Modules\BrickGoods\Support\Sortings;
use App\Modules\BrickSeasons\Controllers\KilnPages;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M72.04 "শ্রেণি ভাগ": ready bricks of a season into classes and a store, what was sorted, taking back. Written by hand, for it is a step of a process and no list with a form (batch 43). */
class BrickSortingController extends Controller
{
    use KilnPages;

    public function index(): View
    {
        $b = self::business();

        return view('brick_goods::sortings.index', ['sortings' => BrickSorting::query()->with(['season', 'lines.good.item', 'creator', 'voucher'])->orderByDesc('day')->orderByDesc('created_at')->orderBy('id')->paginate((int) GoodsSettings::get('per_page')), 'mayManage' => Access::allows('commerce.brick.stock.manage'), 'costs' => Access::allows('commerce.brick.cost.view')]);
    }

    /** ?season=(id): the one that runs, else the last with bricks that wait */
    public function create(Request $request): View|RedirectResponse
    {
        $b = self::business();
        $seasons = self::seasons($b);

        if ($seasons === []) {
            return redirect()->route('panel.brick_seasons.index')->with('error', __('brick_goods.none.season'));
        }

        $wanted = old('season', $request->query('season'));
        $id = is_string($wanted) && isset($seasons[$wanted]) ? $wanted : (string) (Seasons::running($b)?->getKey() ?? array_key_first($seasons));
        $season = Seasons::find($b, isset($seasons[$id]) ? $id : (string) array_key_first($seasons));

        return view('brick_goods::sortings.create', ['seasons' => $seasons, 'season' => $season, 'waits' => Sortings::waiting($season), 'classes' => Classes::all($b), 'stores' => Stores::options($b, withField: false), 'store' => (string) Stores::ensureDefault($b)->getKey(), 'today' => Seasons::today(), 'formKey' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid()]);
    }

    public function store(BrickSortingRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = self::business();
            $row = Sortings::write($b, Seasons::find($b, (string) $request->validated('season')), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.brick_goods.index', ['season' => $row->season_id])->with('success', __('brick_goods.done.sorted', ['n' => Display::quantity($row->good + $row->broken)]));
        });
    }

    public function undo(Request $request, string $sorting): RedirectResponse
    {
        return $this->doing(function () use ($request, $sorting) {
            Sortings::undo(Sortings::find(self::business(), $sorting), $this->reason($request), (string) $request->user()->getKey());

            return redirect()->route('panel.brick_goods.sortings')->with('success', __('brick_goods.done.undone'));
        });
    }

    /** Seasons with ready bricks, the newest first. @return array<string, string> id => name */
    private static function seasons(Business $b): array
    {
        return Seasons::query($b)->whereIn('state', [BrickSeason::RUNNING, BrickSeason::CLOSED])->orderByDesc('starts_on')->orderBy('id')->pluck('name', 'id')->all();
    }
}
