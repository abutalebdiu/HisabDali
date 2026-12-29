<?php

namespace App\Modules\HotelAgents\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\HotelAgents\Requests\AgentMoneyRequest;
use App\Modules\HotelAgents\Support\AgentBook;
use App\Modules\HotelAgents\Support\AgentMoney;
use App\Modules\HotelAgents\Support\AgentReport;
use App\Modules\HotelAgents\Support\Agents;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M69.05 Settling with an agent, its statement, and what was agreed for one stay. A process, so written by hand (batch 41). */
class AgentMoneyController extends Controller
{
    use RefusesAgent;

    public function settle(AgentMoneyRequest $request, string $hotelAgent): RedirectResponse
    {
        return $this->doing(function () use ($request, $hotelAgent) {
            $b = self::business();
            $agent = Agents::find($b, $hotelAgent);
            $done = AgentMoney::settle($b, $agent, $request->validated(), (string) $request->user()->getKey());
            $said = array_filter([$done['off'] > 0 ? __('hotel_agents.settle.done_off', ['sum' => Money::show($done['off'])]) : null, $done['got'] > 0 ? __('hotel_agents.settle.done_got', ['sum' => Money::show($done['got'])]) : null, $done['gave'] > 0 ? __('hotel_agents.settle.done_gave', ['sum' => Money::show($done['gave'])]) : null,
                __('hotel_agents.settle.'.($done['left'] === 0 ? 'done_even' : ($done['left'] > 0 ? 'done_left' : 'done_less')), ['sum' => Money::show(abs($done['left']))])]);

            return redirect()->route('panel.hotel_agents.show', $agent)->with('success', implode(' ', $said));
        });
    }

    public function agree(AgentMoneyRequest $request, string $hotelStay): RedirectResponse
    {
        return $this->doing(function () use ($request, $hotelStay) {
            Agents::agree(Stays::find(self::business(), $hotelStay), $request->validated(), (string) $request->user()->getKey());

            return back()->with('success', __('hotel_agents.stay.saved'));
        });
    }

    public function guestPaid(AgentMoneyRequest $request, string $hotelStay): RedirectResponse
    {
        return $this->doing(function () use ($request, $hotelStay) {
            $data = $request->validated();
            AgentMoney::guestPaid(Stays::find(self::business(), $hotelStay), Money::toPaisa((string) $data['agent']), $data['form_key'], (string) $request->user()->getKey());

            return back()->with('success', __('hotel_agents.stay.paid_saved'));
        });
    }

    public function statement(Request $request, string $hotelAgent): View|Response
    {
        $b = self::business();
        $agent = Agents::find($b, $hotelAgent);
        $period = ReportPeriod::fromRequest($request);
        $entry = ReportRegistry::find(AgentReport::REPORT);
        $statement = AgentBook::statement($b, $agent, $period->from->toDateString(), $period->to->toDateString());
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return AgentReport::respond($b, $request->user(), $entry, $period, $agent, $statement, $format);
        }

        return view('hotel_agents::hotel_agents.statement', ['hotelAgent' => $agent, 'entry' => $entry, 'period' => $period, 'columns' => AgentReport::columns(), 'rows' => AgentReport::rows($statement), 'totals' => AgentReport::after($statement), 'statement' => $statement]);
    }
}
