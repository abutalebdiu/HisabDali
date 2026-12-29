<?php

namespace App\Modules\HotelGuests\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\HotelGuests\Models\HotelGuestPaper;
use App\Modules\HotelGuests\Models\HotelPaperGate;
use App\Modules\HotelGuests\Requests\PaperGateRequest;
use App\Modules\HotelGuests\Support\GuestException;
use App\Modules\HotelGuests\Support\GuestSettings;
use App\Modules\HotelGuests\Support\PaperGate;
use App\Modules\HotelGuests\Support\PaperGates;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** M69.03 /admin/hotel_papers: the lawyer's opinion without which no hotel keeps the number or picture of an identity paper. How many are kept, never whose. On the pattern of SackAdvancePermitController. Added by hand (batch 41). */
class HotelPaperGateController extends Controller
{
    public function index(): View
    {
        return view('hotel_guests::admin.index', [
            'gate' => PaperGate::row(), 'past' => HotelPaperGate::query()->whereNotNull('shut_at')->with(['opener:id,name', 'shutter:id,name'])->latest()->limit(20)->get(),
            'kept' => HotelGuestPaper::query()->withoutGlobalScope('business')->count(), 'today' => GuestSettings::today(), 'may' => Access::allows('admin.hotel_paper.update'),
        ]);
    }

    public function open(PaperGateRequest $request): RedirectResponse
    {
        return $this->trying(fn () => PaperGates::open($request->validated(), self::admin()), 'opened');
    }

    public function shut(Request $request, string $gate): RedirectResponse
    {
        $row = HotelPaperGate::query()->findOrFail($gate);
        $reason = $request->validate(['reason' => ['required', ...FieldRules::shortText(500), 'min:5']], attributes: ['reason' => __('hotel_papers.fields.reason')])['reason'];

        return $this->trying(fn () => PaperGates::shut($row, $reason, self::admin()), 'shut');
    }

    private static function admin(): User
    {
        $user = Auth::guard('admin')->user();
        assert($user instanceof User);

        return $user;
    }

    /** @param Closure(): HotelPaperGate $do */
    private function trying(Closure $do, string $done): RedirectResponse
    {
        $to = redirect()->route('admin.hotel_papers.index');

        try {
            $do();
        } catch (GuestException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return $to->with('success', __('hotel_papers.done.'.$done));
    }
}
