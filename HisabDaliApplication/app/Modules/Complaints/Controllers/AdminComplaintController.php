<?php

namespace App\Modules\Complaints\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Requests\ComplaintDecisionRequest;
use App\Modules\Complaints\Requests\ComplaintMessageRequest;
use App\Modules\Complaints\Requests\ComplaintSettingsRequest;
use App\Modules\Complaints\Requests\SupportMessageRequest;
use App\Modules\Complaints\Support\ComplaintException;
use App\Modules\Complaints\Support\ComplaintPhotos;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Complaints\Support\ComplaintSettings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M20.01 HisabDali's side of complaints (/admin/complaints): the queue, one complaint, answer, decide, open again, and the time limits. Mobiles are masked. Added by hand (batch 15). */
class AdminComplaintController extends Controller
{
    public const TABS = ['support', 'mine', 'late', 'open', 'closed'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $about = in_array($request->query('about'), Complaint::ABOUT, true) ? (string) $request->query('about') : null;
        $kind = in_array($request->query('kind'), [...Complaint::KINDS, ...Complaint::SERVICE_KINDS, Complaint::WARRANTY, ...Complaint::PROVIDER_KINDS], true) ? (string) $request->query('kind') : null;
        $adminId = (string) $request->user('admin')->getKey();
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : ($search === '' ? 'support' : 'open');

        return view('complaints::admin.index', [
            'complaints' => $this->of($tab, $adminId, $about)->search($search)->when($kind !== null, fn ($q) => $q->where('kind', $kind))->with(['order', 'business', 'taker', 'booking'])
                ->orderBy($tab === 'closed' ? 'closed_at' : 'due_by', $tab === 'closed' ? 'desc' : 'asc')->orderBy('id')
                ->paginate((int) ComplaintSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'search' => $search, 'kind' => $kind, 'about' => $about,
            'counts' => collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t, $adminId, $about)->count()])->all(),
        ]);
    }

    public function show(string $complaint): View
    {
        $row = $this->find($complaint);

        return view('complaints::admin.show', [
            'complaint' => $row,
            'messages' => $row->messages()->with(['photos', 'writer'])->get(),
            'others' => $row->seller_order_id === null && ! $row->isService() ? collect() : Complaint::query()
                ->when($row->isService(), fn ($q) => $q->where('service_booking_id', $row->service_booking_id), fn ($q) => $q->where('seller_order_id', $row->seller_order_id))->whereKeyNot($row->getKey())->orderByDesc('opened_at')->get(),
        ]);
    }

    public function take(Request $request, string $complaint): RedirectResponse
    {
        return $this->act($complaint, 'taken', fn (Complaint $row) => Complaints::take($row, (string) $request->user('admin')->getKey()));
    }

    public function write(SupportMessageRequest $request, string $complaint): RedirectResponse
    {
        $asks = (string) $request->validated('asks');
        $adminId = (string) $request->user('admin')->getKey();

        return $this->act($complaint, $asks === 'note' ? 'noted' : 'sent', fn (Complaint $row) => $asks === 'note'
            ? Complaints::note($row, $request->words(), $request->photos(), $adminId)
            : Complaints::write($row, Complaint::SUPPORT, $request->words(), $request->photos(), $adminId, $asks));
    }

    public function decide(ComplaintDecisionRequest $request, string $complaint): RedirectResponse
    {
        return $this->act($complaint, 'decided', fn (Complaint $row) => Complaints::decide($row, (string) $request->validated('result'), (string) $request->validated('note'), (string) $request->user('admin')->getKey()));
    }

    public function reopen(ComplaintMessageRequest $request, string $complaint): RedirectResponse
    {
        return $this->act($complaint, 'reopened', fn (Complaint $row) => Complaints::reopen($row, Complaint::SUPPORT, $request->words(), (string) $request->user('admin')->getKey()));
    }

    public function photo(string $complaint, string $photo): FileResponse
    {
        return ComplaintPhotos::show((string) $this->find($complaint)->getKey(), $photo, support: true);
    }

    public function settings(): View
    {
        return view('complaints::admin.settings', ['settings' => ComplaintSettings::all(), 'defaults' => ComplaintSettings::defaults()]);
    }

    public function saveSettings(ComplaintSettingsRequest $request): RedirectResponse
    {
        ComplaintSettings::save($request->values());

        return redirect()->route('admin.complaints.settings')->with('success', __('complaint.settings.saved'));
    }

    private function of(string $tab, string $adminId, ?string $about = null)
    {
        $all = fn () => Complaint::query()->when($about !== null, fn ($q) => $q->about($about));
        $open = $all()->where('state', Complaint::OPEN);

        return match ($tab) {
            'support' => $open->where('waits_on', Complaint::SUPPORT),
            'mine' => $open->where('taken_by', $adminId),
            'late' => $open->where('due_by', '<=', now()),
            'closed' => $all()->where('state', '!=', Complaint::OPEN),
            default => $open,
        };
    }

    private function find(string $number): Complaint
    {
        return Complaint::query()->where('number', $number)->with(['order.shopOrder', 'order.lines.unit', 'business', 'taker', 'booking'])->firstOrFail();
    }

    private function act(string $number, string $done, Closure $step): RedirectResponse
    {
        $row = $this->find($number);
        $to = redirect()->route('admin.complaints.show', $row->number);

        try {
            $step($row);
        } catch (ComplaintException $e) {
            return $to->withInput()->with('error', $e->userMessage());
        }

        return $to->with('success', __('complaint.done.'.$done, ['number' => $row->number]));
    }
}
