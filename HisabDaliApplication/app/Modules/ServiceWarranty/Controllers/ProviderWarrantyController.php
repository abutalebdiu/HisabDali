<?php

namespace App\Modules\ServiceWarranty\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceWarranty\Models\WarrantyClaim;
use App\Modules\ServiceWarranty\Models\WarrantyPhoto;
use App\Modules\ServiceWarranty\Requests\AcceptRequest;
use App\Modules\ServiceWarranty\Requests\RefuseRequest;
use App\Modules\ServiceWarranty\Support\Claims;
use App\Modules\ServiceWarranty\Support\Pictures;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M81.13 The provider answers a buyer who asks to come again: a day, or a reason. A claim of another business is not found (404). Added by hand (batch 24). */
class ProviderWarrantyController extends Controller
{
    /** Every claim of the open business, the newest first; what waits for a day stands above (batch 51). */
    public function index(): View
    {
        return view('service_warranty::panel.index', [
            'claims' => WarrantyClaim::query()->where('business_id', CurrentBusiness::get()->getKey())->with(['booking', 'visit'])
                ->orderByDesc('asked_at')->orderByDesc('id')->paginate((int) BookingRules::get('per_page')),
        ]);
    }

    public function accept(AcceptRequest $request, string $claim): RedirectResponse
    {
        return $this->act($claim, 'accepted', fn (string $id) => Claims::accept($id, $claim, $request->user(), (string) $request->validated('visit_day'), (string) $request->validated('visit_slot'))->number);
    }

    public function refuse(RefuseRequest $request, string $claim): RedirectResponse
    {
        return $this->act($claim, 'refused', function (string $id) use ($request, $claim) {
            Claims::refuse($id, $claim, $request->user(), (string) $request->validated('refuse_reason'), (string) $request->validated('refuse_words'));

            return null;
        });
    }

    public function photo(string $photo): Response
    {
        $id = (string) CurrentBusiness::get()->getKey();

        return Pictures::show(WarrantyPhoto::query()->whereKey($photo)->whereHas('claim', fn ($q) => $q->where('business_id', $id))->value('file_path'));
    }

    /** @param Closure(string): ?string $do the number of the booking to go to; null = the first one */
    private function act(string $claimId, string $done, Closure $do): RedirectResponse
    {
        $id = (string) CurrentBusiness::get()->getKey();
        $number = (string) WarrantyClaim::query()->whereKey($claimId)->where('business_id', $id)->with('booking')->firstOrFail()->booking->number;

        try {
            $to = $do($id) ?? $number;
        } catch (BookingException $e) {
            return redirect()->route('panel.service_bookings.show', $number)->withFragment('warranty')->withInput()->withErrors([['day' => 'visit_day'][$e->field] ?? $e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.service_bookings.show', $to)->with('success', __('service_warranty.done.'.$done));
    }
}
