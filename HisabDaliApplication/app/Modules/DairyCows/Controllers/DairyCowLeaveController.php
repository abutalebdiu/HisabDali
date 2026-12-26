<?php

namespace App\Modules\DairyCows\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DairyCows\Requests\LeaveRequest;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyCows\Support\DairyException;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Requests\ReasonRequest;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Models\LivestockTradeLine;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\LivestockBooks\Support\Waiting;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M58.01 A cow leaves (sold, died, given, slaughtered) and comes back when that was written wrongly. The writing is the engine's: Trades, or a record of death. A fattening farm uses it too, with its own pages (FatCattle's FatLeaveController, batch 36). Added by hand (batch 35). */
class DairyCowLeaveController extends Controller
{
    use RefusesDairy;

    /** Route names of the farm. */
    protected const HOME = 'panel.dairy_cows';

    /** Ways to leave that this page offers. */
    protected const HOWS = LeaveRequest::HOWS;

    /** Rights by what happened; the same keys as the pages of the engine. */
    private const NEEDS = ['sold' => 'agri.livestock.money.create', 'given' => 'agri.livestock.money.create', 'eaten' => 'agri.livestock.money.create', 'died' => 'agri.livestock.record.create'];

    public function create(Request $request, string $cow): View
    {
        $unit = $this->here($cow);
        $hows = static::hows();
        abort_if($hows === [], 403);
        $how = old('how', $request->query('how'));
        $how = is_string($how) && in_array($how, $hows, true) ? $how : null;

        return view('dairy_cows::dairy_cows.leave', $this->payments() + ['home' => static::HOME, 'cow' => $unit, 'how' => $how, 'hows' => $hows, 'today' => LivestockSettings::today(), 'formKey' => (string) Str::uuid(), 'parties' => in_array($how, ['sold', 'given'], true) ? $this->parties() : [], 'mayParty' => Access::allows(TradeRequest::PARTY_KEY),
            'wait' => in_array($how, ['sold', 'given', 'eaten'], true) ? Waiting::on(CurrentBusiness::get(), $unit, null, 'heads', LivestockSettings::today()) : []]);
    }

    public function store(LeaveRequest $request, string $cow): RedirectResponse
    {
        $how = (string) $request->validated('how');
        abort_unless(in_array($how, static::HOWS, true) && Access::allows(self::NEEDS[$how]), 403);
        $b = CurrentBusiness::get();
        $unit = Cows::find($b, $cow);

        return $this->doing(function () use ($request, $b, $unit, $how) {
            $by = (string) $request->user()->getKey();
            $data = $request->trade();
            $how === 'died' ? Records::write($unit, null, 'death', ['form_key' => $data['form_key'], 'done_on' => $data['done_on'], 'heads' => 1, 'cause' => $request->validated('cause'), 'note' => $data['note']], $by) : Trades::write($b, $unit, $data, $by);

            return redirect()->route(static::HOME.'.show', $unit)->with('success', __('dairy_cows.done.left', ['name' => $unit->asset->name]));
        });
    }

    public function back(ReasonRequest $request, string $cow): RedirectResponse
    {
        $unit = Cows::find(CurrentBusiness::get(), $cow);
        $last = self::left($unit);
        abort_unless($last === null || Access::allows($last->kind === LivestockRecord::DEATH ? 'agri.livestock.record.cancel' : 'agri.livestock.money.reverse'), 403);
        $trade = $last === null ? null : self::trade($last);

        if ($trade !== null && ($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $unit, $last, $trade) {
            $last ?? throw new DairyException('not_gone', [], 'reason');
            $reason = (string) $request->validated('reason');
            $by = (string) $request->user()->getKey();

            match (true) {
                $trade !== null => Trades::undo($trade, $reason, $by),
                $last->kind === LivestockRecord::DEATH => Records::cancel($last, $reason, $by),
                default => throw new DairyException('no_way_back', [], 'reason'),
            };

            return redirect()->route(static::HOME.'.show', $unit)->with('success', __('dairy_cows.done.back', ['name' => $unit->asset->name]));
        });
    }

    /** The row with which she left, or null while she is here. */
    public static function left(LivestockUnit $cow): ?LivestockRecord
    {
        return $cow->asset->isActive() ? null : $cow->records()->standing()->whereIn('kind', [LivestockRecord::OUT, LivestockRecord::DEATH])->first();
    }

    public static function trade(LivestockRecord $left): ?LivestockTrade
    {
        $id = LivestockTradeLine::query()->withoutGlobalScope('business')->where('livestock_record_id', $left->getKey())->value('livestock_trade_id');

        return $id === null ? null : LivestockTrade::query()->standing()->find($id);
    }

    /** @return list<string> */
    public static function hows(): array
    {
        return array_values(array_filter(static::HOWS, fn (string $h) => Access::allows(self::NEEDS[$h])));
    }

    private function here(string $cow): LivestockUnit
    {
        $unit = Cows::find(CurrentBusiness::get(), $cow);
        abort_unless($unit->asset->isActive(), 404);

        return $unit;
    }
}
