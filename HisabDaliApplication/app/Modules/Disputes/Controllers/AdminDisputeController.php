<?php

namespace App\Modules\Disputes\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Disputes\Models\Dispute;
use App\Modules\Disputes\Requests\DisputeDecisionRequest;
use App\Modules\Disputes\Requests\DisputeOpenRequest;
use App\Modules\Disputes\Requests\DisputeSettingsRequest;
use App\Modules\Disputes\Requests\DisputeWordsRequest;
use App\Modules\Disputes\Support\DisputeException;
use App\Modules\Disputes\Support\DisputePhotos;
use App\Modules\Disputes\Support\Disputes;
use App\Modules\Disputes\Support\DisputeSettings;
use App\Modules\OrderReturns\Support\OrderReturnException;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;
use Throwable;

/** M20.02 HisabDali's side of disputes (/admin/disputes): what waits for a decision, one dispute, the decision, whether money came, and the time limits. Mobiles are masked. Added by hand (batch 16). */
class AdminDisputeController extends Controller
{
    /** Tabs => states. */
    public const TABS = [
        'support' => [Dispute::SUPPORT, Dispute::APPEAL], 'check' => [Dispute::CHECK], 'unpaid' => [Dispute::PAYING], 'seller' => [Dispute::SELLER, Dispute::DECIDED, Dispute::PAID], 'over' => Dispute::OVER,
    ];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $tab = isset(self::TABS[(string) $request->query('status')]) ? (string) $request->query('status') : 'support';

        return view('disputes::admin.index', [
            'disputes' => Dispute::query()->search($search)->when($search === '', fn ($q) => $q->whereIn('state', self::TABS[$tab]))->with(['order', 'business', 'decider'])
                ->orderByRaw($tab === 'over' ? 'closed_at desc nulls last' : 'coalesce(decide_by, pay_by, answer_by)')->orderBy('id')
                ->paginate((int) DisputeSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'search' => $search,
            'counts' => array_map(fn (array $states) => Dispute::query()->whereIn('state', $states)->count(), self::TABS),
        ]);
    }

    public function show(string $dispute): View
    {
        $row = $this->find($dispute);
        // Only what this admin may decide.
        $decisions = $row->waitsForSupport() ? array_values(array_filter(Disputes::decisions($row), fn (string $d) => Access::allows(Disputes::permissionFor($d)))) : [];

        return view('disputes::admin.show', [
            'dispute' => $row,
            'messages' => $row->messages()->with(['photos', 'writer'])->get(),
            'decisions' => $decisions,
            'most' => Disputes::most($row->order),
            'others' => Disputes::of($row->order)->reject(fn (Dispute $d) => $d->is($row)),
            'returns' => $row->order->isSold() ? OrderReturns::of($row->order) : collect(),
        ]);
    }

    /** Out of a complaint: it cannot be settled by words alone. */
    public function open(DisputeOpenRequest $request, string $complaint): RedirectResponse
    {
        $from = Complaint::query()->where('number', $complaint)->whereNotNull('seller_order_id')->with('order')->firstOrFail();

        try {
            $dispute = Disputes::open($from->order, 'support', (string) $request->validated('wants'), $request->paisa(), $request->lines(), $request->words(), $request->photos(), (string) $request->user('admin')->getKey(), $from);
        } catch (DisputeException|OrderReturnException $e) {
            return redirect()->to(route('admin.complaints.show', $from->number).'#dispute')->withInput()->with('error', $e->userMessage())->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('admin.disputes.show', $dispute->number)->with('success', __('dispute.done.opened', ['number' => $dispute->number]));
    }

    public function write(DisputeWordsRequest $request, string $dispute): RedirectResponse
    {
        abort_unless(Access::allowsAny(['admin.dispute.decide', 'admin.dispute.money']), 403);
        $note = $request->boolean('own_note');

        return $this->act($dispute, $note ? 'noted' : 'sent', fn (Dispute $row) => Disputes::supportWrites($row, $request->words(), $request->photos(), $note, (string) $request->user('admin')->getKey()));
    }

    public function decide(DisputeDecisionRequest $request, string $dispute): RedirectResponse
    {
        $decision = (string) $request->validated('decision');
        abort_unless(Access::allows(Disputes::permissionFor($decision)), 403);

        return $this->act($dispute, 'decided', fn (Dispute $row) => Disputes::decide($row, $decision, $request->paisa(), $request->validated('way_back_by'), (string) $request->validated('note'), (string) $request->user('admin')->getKey()));
    }

    /** The buyer says the money did not come: it did, or the seller pays again. */
    public function check(DisputeWordsRequest $request, string $dispute): RedirectResponse
    {
        $came = $request->validate(['came' => ['required', 'in:yes,no']], [], (array) __('dispute.fields'))['came'] === 'yes';

        return $this->act($dispute, $came ? 'came' : 'pay_again', fn (Dispute $row) => Disputes::checked($row, $came, $request->words(), (string) $request->user('admin')->getKey()));
    }

    public function photo(string $dispute, string $photo): FileResponse
    {
        return DisputePhotos::show((string) $this->find($dispute)->getKey(), $photo, support: true);
    }

    public function settings(): View
    {
        return view('disputes::admin.settings', ['settings' => DisputeSettings::all(), 'defaults' => DisputeSettings::defaults()]);
    }

    public function saveSettings(DisputeSettingsRequest $request): RedirectResponse
    {
        DisputeSettings::save($request->values());

        return redirect()->route('admin.disputes.settings')->with('success', __('dispute.settings.saved'));
    }

    private function find(string $number): Dispute
    {
        return Dispute::query()->where('number', $number)->with(['order.shopOrder', 'order.lines.unit', 'business', 'complaint', 'orderReturn.lines.line', 'decider'])->firstOrFail();
    }

    private function act(string $number, string $done, Closure $step): RedirectResponse
    {
        $row = $this->find($number);
        $to = redirect()->route('admin.disputes.show', $row->number);

        try {
            $step($row);
        } catch (DisputeException|OrderReturnException|SellerOrderException $e) {
            $field = $e instanceof DisputeException ? $e->field : 'decision';

            return $to->withInput()->with('error', $e->userMessage())->withErrors([$field => $e->userMessage()]);
        } catch (Throwable $e) {
            return $to->withInput()->with('error', Vouchers::message($e) ?? throw $e);
        }

        return $to->with('success', __('dispute.done.'.$done, ['number' => $row->number]));
    }
}
