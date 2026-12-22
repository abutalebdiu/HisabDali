<?php

namespace App\Modules\Disputes\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Disputes\Models\Dispute;
use App\Modules\Disputes\Requests\DisputeOpenRequest;
use App\Modules\Disputes\Requests\DisputeWordsRequest;
use App\Modules\Disputes\Support\DisputeAccess;
use App\Modules\Disputes\Support\DisputeException;
use App\Modules\Disputes\Support\DisputePhotos;
use App\Modules\Disputes\Support\Disputes;
use App\Modules\OrderReturns\Support\OrderReturnException;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\ShopOrders\Support\OrderAccess;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;
use Throwable;

/** M20.02 The buyer asks HisabDali to decide, reads what was decided, and says whether the money came; a visitor as well (OrderAccess). Added by hand (batch 16). */
class BuyerDisputeController extends Controller
{
    public function create(string $number, string $part): View|RedirectResponse
    {
        $row = OrderAccess::part($number, $part);
        $basis = Disputes::basis($row);

        if (is_string($basis)) {
            return redirect()->to(route('shop.order', $number).'#'.$part)->withErrors(['order' => __('dispute.errors.'.$basis)]);
        }

        return view('disputes::site.create', [
            'part' => $row, 'basis' => $basis, 'choices' => Disputes::choices($row, $basis['return']), 'most' => Disputes::most($row), 'left' => $basis['return'] === null && $row->isSold() ? OrderReturns::left($row) : [],
        ]);
    }

    public function store(DisputeOpenRequest $request, string $number, string $part): RedirectResponse
    {
        $row = OrderAccess::part($number, $part);

        try {
            $dispute = Disputes::open($row, 'buyer', (string) $request->validated('wants'), $request->paisa(), $request->lines(), $request->words(), $request->photos(), $request->user()?->getKey());
        } catch (DisputeException|OrderReturnException $e) {
            return redirect()->route('shop.order.dispute', [$number, $part])->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('disputes.show', $dispute->number)->with('status', __('dispute.done.opened', ['number' => $dispute->number]));
    }

    public function show(string $dispute): Response
    {
        $row = DisputeAccess::find($dispute);

        return response()->view('disputes::site.show', ['dispute' => $row, 'messages' => $row->messages()->with('photos')->get()])->header('Cache-Control', 'no-store, private');
    }

    public function write(DisputeWordsRequest $request, string $dispute): RedirectResponse
    {
        return $this->act($dispute, 'sent', fn (Dispute $row) => Disputes::write($row, 'buyer', $request->words(), $request->photos(), $request->user()?->getKey()));
    }

    public function withdraw(Request $request, string $dispute): RedirectResponse
    {
        return $this->act($dispute, 'withdrawn', fn (Dispute $row) => Disputes::withdraw($row, $request->user()?->getKey()));
    }

    public function agree(Request $request, string $dispute): RedirectResponse
    {
        return $this->act($dispute, 'agreed', fn (Dispute $row) => Disputes::agree($row, 'buyer', $request->user()?->getKey()));
    }

    public function appeal(DisputeWordsRequest $request, string $dispute): RedirectResponse
    {
        return $this->act($dispute, 'appealed', fn (Dispute $row) => Disputes::appeal($row, 'buyer', $request->words(), $request->photos(), $request->user()?->getKey()));
    }

    public function got(Request $request, string $dispute): RedirectResponse
    {
        return $this->act($dispute, 'got', fn (Dispute $row) => Disputes::got($row, $request->user()?->getKey()));
    }

    public function notCome(DisputeWordsRequest $request, string $dispute): RedirectResponse
    {
        return $this->act($dispute, 'not_come', fn (Dispute $row) => Disputes::notCome($row, $request->words(), $request->user()?->getKey()));
    }

    public function photo(string $dispute, string $photo): FileResponse
    {
        return DisputePhotos::show((string) DisputeAccess::find($dispute)->getKey(), $photo);
    }

    private function act(string $number, string $done, Closure $step): RedirectResponse
    {
        $row = DisputeAccess::find($number);
        $to = redirect()->route('disputes.show', $row->number);

        try {
            $step($row);
        } catch (DisputeException|OrderReturnException|SellerOrderException $e) {
            return $to->withInput()->withErrors(['dispute' => $e->userMessage()]);
        } catch (Throwable $e) {
            // The seller's books may refuse a step the buyer's answer makes final.
            return $to->withErrors(['dispute' => Vouchers::message($e) ?? throw $e]);
        }

        return $to->with('status', __('dispute.done.'.$done, ['number' => $row->number]));
    }
}
