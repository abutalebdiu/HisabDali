<?php

namespace App\Modules\ServiceWarranty\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Complaints\Support\ComplaintException;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceWarranty\Requests\AgreeRequest;
use App\Modules\ServiceWarranty\Requests\CheckRequest;
use App\Modules\ServiceWarranty\Requests\GoodsRequest;
use App\Modules\ServiceWarranty\Support\Goods;
use App\Modules\ServiceWarranty\Support\Pictures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M81.13 The list of goods for the buyer; somebody else's booking is not found (404). Added by hand (batch 24). */
class BuyerGoodsController extends Controller
{
    public function add(GoodsRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'goods_added', fn () => Goods::add($request->user(), $number, $request->lines(), $request->file('goods_photo')));
    }

    public function remove(Request $request, string $number, string $line): RedirectResponse
    {
        return $this->act($number, 'goods_removed', fn () => Goods::remove($request->user(), $number, $line));
    }

    public function agree(AgreeRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'goods_agreed', fn () => Goods::agree($request->user(), $number, (int) $request->validated('version')));
    }

    public function check(CheckRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'goods_checked', fn () => Goods::check($request->user(), $number, $request->results()));
    }

    public function complain(Request $request, string $number): RedirectResponse
    {
        $data = $request->validate(['complain_words' => ['nullable', 'string', 'max:1000']]);

        try {
            $complaint = Goods::complain($request->user(), $number, $data['complain_words'] ?? null);
        } catch (BookingException|ComplaintException $e) {
            return redirect()->route('services.booking', $number)->withFragment('goods')->withInput()->withErrors(['goods' => $e->userMessage()]);
        }

        return redirect()->route('complaints.show', $complaint->number)->with('status', __('complaint.done.opened', ['number' => $complaint->number]));
    }

    public function photo(Request $request, string $number, string $line): FileResponse
    {
        return Pictures::show(Goods::of($this->own($request, $number))?->lines->firstWhere('id', $line)?->photo_path);
    }

    public function paper(Request $request, string $number): Response
    {
        $booking = $this->own($request, $number);
        $list = Goods::of($booking) ?? abort(404);

        return response()->view('service_warranty::goods_paper', ['booking' => $booking, 'list' => $list, 'back' => route('services.booking', $number)])->header('Cache-Control', 'no-store, private');
    }

    private function own(Request $request, string $number): ServiceBooking
    {
        return ServiceBooking::query()->findOrFail(Bookings::own($request->user(), $number));
    }

    private function act(string $number, string $done, callable $do): RedirectResponse
    {
        $back = redirect()->route('services.booking', $number)->withFragment('goods');

        try {
            $do();
        } catch (BookingException $e) {
            return $back->withInput(request()->except('goods_photo'))->withErrors([$e->field => $e->userMessage()]);
        }

        return $back->with('status', __('service_warranty.done.'.$done));
    }
}
