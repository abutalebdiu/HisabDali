<?php

namespace App\Modules\Complaints\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Requests\ComplaintMessageRequest;
use App\Modules\Complaints\Requests\ServiceComplaintRequest;
use App\Modules\Complaints\Support\ComplaintAccess;
use App\Modules\Complaints\Support\ComplaintException;
use App\Modules\Complaints\Support\ComplaintPhotos;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Complaints\Support\ComplaintSettings;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/**
 * M20.01 Complaints about the open business's own orders, and about services
 * it was booked for (M81.15, batch 23): read and answer. What it wrote itself
 * about a buyer it can also call settled, or open again. Added by hand (batch 15).
 */
class SellerComplaintController extends Controller
{
    /** Tabs => who must answer; null = closed ones. */
    public const TABS = ['mine', 'others', 'closed'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $counts = collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t)->count()])->all();
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : ($counts['mine'] === 0 && $counts['others'] > 0 ? 'others' : 'mine');

        return view('complaints::panel.index', [
            'complaints' => $this->of($tab)->search($search)->with(['order', 'booking'])->orderBy('opened_at', $tab === 'closed' ? 'desc' : 'asc')->orderBy('id')
                ->paginate((int) ComplaintSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'counts' => $counts, 'search' => $search, 'ways' => ComplaintAccess::panel(),
        ]);
    }

    public function show(string $complaint): View
    {
        $row = $this->find($complaint);

        return view('complaints::panel.show', [
            'complaint' => $row, 'messages' => $row->messages()->with(['photos', 'writer'])->get(), 'mayAnswer' => in_array($row->isService() ? 'service' : 'order', ComplaintAccess::panel(true), true),
            'mayReopen' => $row->isBy(Complaint::SELLER) && Complaints::mayReopen($row),
        ]);
    }

    public function write(ComplaintMessageRequest $request, string $complaint): RedirectResponse
    {
        return $this->act($complaint, 'sent', fn (Complaint $row) => Complaints::write($row, Complaint::SELLER, $request->words(), $request->photos(), $request->user()?->getKey()));
    }

    /** A provider writes to HisabDali about the buyer of a booking (M81.15). */
    public function storeAboutBuyer(ServiceComplaintRequest $request, string $number): RedirectResponse
    {
        $id = (string) CurrentBusiness::get()->getKey();
        $booking = ServiceBooking::query()->where('number', $number)->whereHas('asks', fn ($q) => $q->where('business_id', $id))->firstOrFail();

        try {
            $complaint = Complaints::openByProvider($booking, $id, (string) $request->validated('kind'), $request->words(), $request->photos(), $request->user()?->getKey());
        } catch (ComplaintException $e) {
            return redirect()->to(route('panel.service_bookings.show', $number).'#complaint')->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.complaints.show', $complaint->number)->with('success', __('complaint.done.opened', ['number' => $complaint->number]));
    }

    /** What this business wrote about a buyer is settled (M81.15). */
    public function solve(Request $request, string $complaint): RedirectResponse
    {
        return $this->act($complaint, 'solved', fn (Complaint $row) => Complaints::solve($row, $request->user()?->getKey(), Complaint::SELLER));
    }

    public function reopen(ComplaintMessageRequest $request, string $complaint): RedirectResponse
    {
        return $this->act($complaint, 'reopened', fn (Complaint $row) => Complaints::reopen($row, Complaint::SELLER, $request->words(), $request->user()?->getKey()));
    }

    public function photo(string $complaint, string $photo): FileResponse
    {
        return ComplaintPhotos::show((string) $this->find($complaint)->getKey(), $photo);
    }

    private function of(string $tab)
    {
        $rows = ComplaintAccess::ofPanel();

        return match ($tab) {
            'mine' => $rows->where('state', Complaint::OPEN)->where('waits_on', Complaint::SELLER),
            'others' => $rows->where('state', Complaint::OPEN)->where('waits_on', '!=', Complaint::SELLER),
            default => $rows->where('state', '!=', Complaint::OPEN),
        };
    }

    private function find(string $number, bool $answer = false): Complaint
    {
        return ComplaintAccess::ofPanel($answer)->where('number', $number)->with(['order', 'booking'])->firstOrFail();
    }

    private function act(string $number, string $done, Closure $step): RedirectResponse
    {
        $row = $this->find($number, true);
        $to = redirect()->route('panel.complaints.show', $row->number);

        try {
            $step($row);
        } catch (ComplaintException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('success', __('complaint.done.'.$done, ['number' => $row->number]));
    }
}
