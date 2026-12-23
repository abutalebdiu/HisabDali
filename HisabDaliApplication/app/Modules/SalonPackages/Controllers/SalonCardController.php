<?php

namespace App\Modules\SalonPackages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonPackages\Controllers\Concerns\SaysNo;
use App\Modules\SalonPackages\Models\SalonCard;
use App\Modules\SalonPackages\Models\SalonPlanEvent;
use App\Modules\SalonPackages\Requests\SalonGiveBackRequest;
use App\Modules\SalonPackages\Requests\SalonReasonRequest;
use App\Modules\SalonPackages\Support\Cards;
use App\Modules\SalonPackages\Support\PlanMoney;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M42.03 Membership cards: the list, one card with its times, the card on paper, cancelling and undoing that. Added by hand (batch 26). */
class SalonCardController extends Controller
{
    use SaysNo;

    private const FILTERS = ['valid', 'over', 'cancelled'];

    public function index(Request $request): View
    {
        $show = in_array($request->query('show'), self::FILTERS, true) ? (string) $request->query('show') : 'valid';
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $today = PlanMoney::today();
        $digits = preg_replace('/\D/', '', (string) BanglaInput::digits($words));
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';
        $running = fn ($q) => $q->where('state', 'running')->where('ends_on', '>=', $today);

        $rows = SalonCard::query()->with(['party:id,name', 'terms'])
            ->when($show === 'valid', fn ($q) => $q->where('state', SalonCard::OPEN)->whereHas('terms', $running))
            ->when($show === 'over', fn ($q) => $q->where('state', SalonCard::OPEN)->whereDoesntHave('terms', $running))
            ->when($show === 'cancelled', fn ($q) => $q->where('state', SalonCard::CANCELLED))
            // The scanner types the number and presses Enter: found in whatever state the card is.
            ->when($words !== '', fn ($q) => $q->where(fn ($w) => $w->whereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]))->when($digits !== '', fn ($w) => $w->orWhere('number', 'like', '%'.$digits.'%'))))
            ->orderByDesc('number')->paginate(30)->withQueryString();

        return view('salon_packages::cards.index', ['rows' => $rows, 'show' => $show, 'filters' => self::FILTERS, 'words' => $words,
            'takenOff' => Cards::takenOff(CurrentBusiness::get(), substr($today, 0, 8).'01', $today)]);
    }

    public function show(SalonCard $salonCard): View
    {
        $business = CurrentBusiness::get();

        return view('salon_packages::cards.show', [
            'card' => $salonCard->load(['party', 'terms.voucher', 'terms.creator:id,name']), 'events' => $salonCard->events()->with('creator:id,name')->orderByDesc('created_at')->get(),
            'most' => Cards::mostBack($salonCard), 'due' => PlanMoney::due($business, (string) $salonCard->party_id), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => SalesBook::cashAccountId($business),
        ]);
    }

    /** The card itself, the size of a bank card, with the bars of its number. */
    public function print(SalonCard $salonCard): View
    {
        return view('salon_packages::cards.print', ['card' => $salonCard->load(['party', 'terms']), 'business' => CurrentBusiness::get()]);
    }

    public function cancel(SalonGiveBackRequest $request, SalonCard $salonCard): RedirectResponse
    {
        return $this->trying(function () use ($request, $salonCard) {
            Cards::cancel($salonCard, $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.salon_packages.cards.show', $salonCard)->with('success', __('salon_packages.done.cancelled', ['number' => Display::digits($salonCard->number)]));
        });
    }

    public function undo(SalonReasonRequest $request, SalonCard $salonCard): RedirectResponse
    {
        return $this->trying(function () use ($request, $salonCard) {
            $event = $salonCard->events()->whereNull('undone_at')->where('kind', SalonPlanEvent::CANCELLED)->latest()->firstOrFail();
            $event->voucher === null || VoucherAccess::assertMayTakeBack();
            $event->voucher === null ? Cards::reopen($event) : Vouchers::reverse($event->voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.salon_packages.cards.show', $salonCard)->with('success', __('salon_packages.done.reopened', ['number' => Display::digits($salonCard->number)]));
        });
    }
}
