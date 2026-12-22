<?php

namespace App\Modules\Agents\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Support\AgentException;
use App\Modules\Agents\Support\AgentJobs;
use App\Modules\Agents\Support\AgentPapers;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** M19.06 On the seller's order page: offer the order to agents, take it back, another code for giving the goods. Added by hand (batch 17). */
class OrderAgentController extends Controller
{
    public function offer(Request $request, SellerOrder $sellerOrder): RedirectResponse
    {
        $agent = $request->input('agent_id');

        if ($agent !== 'all' && ! (is_string($agent) && Str::isUuid($agent))) {
            return $this->to($sellerOrder)->withErrors(['agent_id' => __('agent_jobs.seller.pick')]);
        }

        return $this->act($sellerOrder, 'offered', fn () => AgentJobs::offer(CurrentBusiness::get(), $sellerOrder, $agent === 'all' ? null : $agent, (string) $request->user()->getKey()));
    }

    public function withdraw(Request $request, SellerOrder $sellerOrder): RedirectResponse
    {
        return $this->act($sellerOrder, 'withdrawn', fn () => AgentJobs::withdraw(CurrentBusiness::get(), $sellerOrder, (string) $request->user()->getKey()));
    }

    public function code(SellerOrder $sellerOrder): RedirectResponse
    {
        return $this->act($sellerOrder, 'new_code', fn () => AgentJobs::newCode(CurrentBusiness::get(), $sellerOrder));
    }

    /** The goods at the door, when the buyer had no code. */
    public function photo(SellerOrder $sellerOrder, string $job): Response
    {
        return AgentPapers::show(AgentJob::query()->where('seller_order_id', $sellerOrder->getKey())->whereKey($job)->value('proof_path'));
    }

    private function to(SellerOrder $order): RedirectResponse
    {
        return redirect()->to(route('panel.seller_orders.show', $order).'#agent');
    }

    private function act(SellerOrder $order, string $done, Closure $step): RedirectResponse
    {
        try {
            $step();
        } catch (AgentException $e) {
            return $this->to($order)->with('error', $e->userMessage());
        }

        return $this->to($order)->with('success', __('agent_jobs.done.'.$done, ['number' => $order->number]));
    }
}
