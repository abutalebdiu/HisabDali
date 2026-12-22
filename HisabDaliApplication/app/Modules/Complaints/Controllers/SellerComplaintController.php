<?php

namespace App\Modules\Complaints\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Requests\ComplaintMessageRequest;
use App\Modules\Complaints\Support\ComplaintException;
use App\Modules\Complaints\Support\ComplaintPhotos;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Complaints\Support\ComplaintSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M20.01 Complaints about the open business's own orders: read and answer. Added by hand (batch 15). */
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
            'complaints' => $this->of($tab)->search($search)->with('order')->orderBy('opened_at', $tab === 'closed' ? 'desc' : 'asc')->orderBy('id')
                ->paginate((int) ComplaintSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'counts' => $counts, 'search' => $search,
        ]);
    }

    public function show(string $complaint): View
    {
        $row = $this->find($complaint);

        return view('complaints::panel.show', ['complaint' => $row, 'messages' => $row->messages()->with(['photos', 'writer'])->get()]);
    }

    public function write(ComplaintMessageRequest $request, string $complaint): RedirectResponse
    {
        $row = $this->find($complaint);
        $to = redirect()->route('panel.complaints.show', $row->number);

        try {
            Complaints::write($row, Complaint::SELLER, $request->words(), $request->photos(), $request->user()?->getKey());
        } catch (ComplaintException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('success', __('complaint.done.sent', ['number' => $row->number]));
    }

    public function photo(string $complaint, string $photo): FileResponse
    {
        return ComplaintPhotos::show((string) $this->find($complaint)->getKey(), $photo);
    }

    private function of(string $tab)
    {
        $rows = Complaint::query()->ofSeller(CurrentBusiness::get());

        return match ($tab) {
            'mine' => $rows->where('state', Complaint::OPEN)->where('waits_on', Complaint::SELLER),
            'others' => $rows->where('state', Complaint::OPEN)->where('waits_on', '!=', Complaint::SELLER),
            default => $rows->where('state', '!=', Complaint::OPEN),
        };
    }

    private function find(string $number): Complaint
    {
        return Complaint::query()->ofSeller(CurrentBusiness::get())->where('number', $number)->with('order')->firstOrFail();
    }
}
