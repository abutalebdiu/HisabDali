<?php

namespace App\Modules\ServiceWarranty\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceWarranty\Models\GoodsList;
use App\Modules\ServiceWarranty\Requests\AgreeRequest;
use App\Modules\ServiceWarranty\Requests\GoodsRequest;
use App\Modules\ServiceWarranty\Support\Goods;
use App\Modules\ServiceWarranty\Support\Pictures;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M81.13 The list of goods for the provider's people (commerce.service.job.work to write). Pictures and the paper only while the business may see the buyer (ServiceBooking::contactOpen). Added by hand (batch 24). */
class ProviderGoodsController extends Controller
{
    public function add(GoodsRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'goods_added', fn (string $id) => Goods::add($request->user(), $number, $request->lines(), $request->file('goods_photo'), $id));
    }

    public function remove(Request $request, string $number, string $line): RedirectResponse
    {
        return $this->act($number, 'goods_removed', fn (string $id) => Goods::remove($request->user(), $number, $line, $id));
    }

    public function agree(AgreeRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'goods_agreed', fn (string $id) => Goods::agree($request->user(), $number, (int) $request->validated('version'), $id, (string) $request->validated('person')));
    }

    public function photo(string $number, string $line): FileResponse
    {
        return Pictures::show($this->seen($number)[1]->lines->firstWhere('id', $line)?->photo_path);
    }

    public function paper(string $number): Response
    {
        [$booking, $list] = $this->seen($number);

        return response()->view('service_warranty::goods_paper', ['booking' => $booking, 'list' => $list, 'back' => route('panel.service_bookings.show', $number)])->header('Cache-Control', 'no-store, private');
    }

    /** @return array{0: ServiceBooking, 1: GoodsList} */
    private function seen(string $number): array
    {
        $booking = ServiceBooking::query()->where('number', $number)->where('business_id', CurrentBusiness::get()->getKey())->firstOrFail();
        $list = $booking->contactOpen() ? Goods::of($booking) : null;

        return [$booking, $list ?? abort(404)];
    }

    /** @param Closure(string): mixed $do */
    private function act(string $number, string $done, Closure $do): RedirectResponse
    {
        $back = redirect()->route('panel.service_bookings.show', $number)->withFragment('goods');

        try {
            $do((string) CurrentBusiness::get()->getKey());
        } catch (BookingException $e) {
            return $back->withInput(request()->except('goods_photo'))->withErrors([$e->field => $e->userMessage()]);
        }

        return $back->with('success', __('service_warranty.done.'.$done));
    }
}
