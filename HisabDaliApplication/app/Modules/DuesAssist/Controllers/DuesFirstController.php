<?php

namespace App\Modules\DuesAssist\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Modules\Ai\Support\AiUsage;
use App\Modules\DuesAssist\Requests\DuesDraftRequest;
use App\Modules\DuesAssist\Requests\DuesPromiseRequest;
use App\Modules\DuesAssist\Requests\DuesSendRequest;
use App\Modules\DuesAssist\Support\DuesAssistSettings;
use App\Modules\DuesAssist\Support\DuesMessage;
use App\Modules\DuesAssist\Support\DuesOrder;
use App\Modules\DuesAssist\Support\DuesPromises;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyReminderLog;
use App\Modules\Parties\Support\PartySms;
use App\Modules\Sms\Support\BusinessSms;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M36.05 Whom to remind first, and a drafted message for one customer: the
 * tone is chosen, the words may be changed, the cost is shown and only then
 * the person sends it from the shop's own SMS, or copies it. Added by hand
 * (batch 15).
 */
class DuesFirstController extends Controller
{
    public function index(): View
    {
        $list = DuesOrder::list(CurrentBusiness::get());
        $shown = (int) DuesAssistSettings::get('shown');

        return view('dues_assist::index', ['now' => array_slice($list['now'], 0, $shown), 'wait' => array_slice($list['wait'], 0, $shown), 'totals' => $list['totals']]);
    }

    public function show(Request $request, Party $party): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $row = DuesOrder::of($business, (string) $party->getKey());

        if ($row === null) {
            return $this->noDue($party);
        }

        $draft = session('dues_draft');
        $draft = is_array($draft) && ($draft['party'] ?? null) === (string) $party->getKey() ? $draft : null;
        $tone = old('tone', $draft['tone'] ?? $row['tone']);

        return view('dues_assist::show', [
            'party' => $party,
            'row' => $row,
            'tone' => in_array($tone, DuesMessage::TONES, true) ? $tone : $row['tone'],
            'draft' => $draft,
            'message' => old('message', $draft['text'] ?? DuesMessage::ready($business, $party, (int) $row['due'], $row['tone'])),
            'aiOn' => AiUsage::moduleOn($business),
            'requestId' => (string) Str::uuid(),
            'canSms' => $party->canGetSms() && PartySms::available(),
        ]);
    }

    /** A new draft; nothing is sent or saved. */
    public function draft(DuesDraftRequest $request, Party $party): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $row = DuesOrder::of($business, (string) $party->getKey());

        if ($row === null) {
            return $this->noDue($party);
        }

        /** @var User $user */
        $user = $request->user();
        $tone = (string) $request->validated('tone');
        $draft = DuesMessage::draft($business, $user, $party, $row, $tone, $request->validated('extra'), $request->validated('client_request_id'));

        return redirect()->to(route('panel.dues_first.show', $party).'#draft')->with('dues_draft', $draft + ['party' => (string) $party->getKey(), 'tone' => $tone, 'extra' => $request->validated('extra')]);
    }

    /** What it costs, before it goes. */
    public function preview(DuesSendRequest $request, Party $party): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $row = DuesOrder::of($business, (string) $party->getKey());

        return $this->refusal($request, $party, $row) ?? $this->previewView($business, $party, $row, (string) $request->validated('message'), false);
    }

    public function send(DuesSendRequest $request, Party $party): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $row = DuesOrder::of($business, (string) $party->getKey());
        $message = (string) $request->validated('message');

        if (($no = $this->refusal($request, $party, $row)) !== null) {
            return $no;
        }

        $cost = BusinessSms::preview($business, [[(string) $party->mobile, $message]]);
        $again = $row['reminded_days'] !== null && $row['reminded_days'] < (int) DuesAssistSettings::get('wait_days');

        // Another cost than they saw, or a reminder a few days ago and no tick: the page asks again.
        if ($cost['segments'] !== (int) $request->validated('cost_seen') || ($again && ! $request->boolean('again'))) {
            return $this->previewView($business, $party, $row, $message, $cost['segments'] !== (int) $request->validated('cost_seen'));
        }

        $log = PartySms::deliver($business, $party, $message, 'manual', 'dues_reminder', null, (string) $request->user()?->getKey(), (int) $row['due'], $row['oldest']);

        return redirect()->route('panel.dues_first.index')->with($log->wentOut() ? 'success' : 'error',
            __('dues_assist.sent.'.match ($log->status) {
                PartyReminderLog::SENT => 'yes', PartyReminderLog::NO_BALANCE => 'no_balance', default => 'failed'
            }, ['name' => $party->name]));
    }

    public function promise(DuesPromiseRequest $request, Party $party): RedirectResponse
    {
        $amount = $request->validated('amount');
        DuesPromises::set(CurrentBusiness::get(), $party, (string) $request->validated('promised_on'), filled($amount) ? Money::toPaisa((string) $amount) : null, $request->validated('note'), $request->user()?->getKey());

        return redirect()->route('panel.dues_first.show', $party)->with('success', __('dues_assist.promise.saved'));
    }

    public function dropPromise(Party $party): RedirectResponse
    {
        DuesPromises::takeBack(CurrentBusiness::get(), $party);

        return redirect()->route('panel.dues_first.show', $party)->with('success', __('dues_assist.promise.dropped'));
    }

    /** Nothing is owed. A donor or member is named only to who may see that list (batch 30, M48.01). */
    private function noDue(Party $party): RedirectResponse
    {
        abort_if(Party::query()->shown()->whereKey($party->getKey())->doesntExist(), 404);

        return redirect()->route('panel.dues_first.index')->with('error', __('dues_assist.no_due', ['name' => $party->name]));
    }

    /** Why this message cannot go now; null when it can. */
    private function refusal(DuesSendRequest $request, Party $party, ?array $row): ?RedirectResponse
    {
        if ($row === null) {
            return $this->noDue($party);
        }

        $to = redirect()->route('panel.dues_first.show', $party)->withInput();

        return match (true) {
            ! $party->canGetSms() => $to->with('error', __('dues_assist.no_sms.'.($party->sms_opt_out ? 'opt_out' : 'no_mobile'))),
            ! PartySms::available() => $to->with('error', __('parties.reminder.no_sms_module')),
            // The amount stands in the words: after a payment the message must be written anew.
            (int) $request->validated('due_seen') !== (int) $row['due'] => redirect()->route('panel.dues_first.show', $party)->with('error', __('dues_assist.due_changed', ['amount' => Money::show((int) $row['due'])])),
            default => null,
        };
    }

    private function previewView(Business $business, Party $party, array $row, string $message, bool $changed): View
    {
        return view('dues_assist::preview', [
            'party' => $party, 'row' => $row, 'message' => $message, 'changed' => $changed,
            'cost' => BusinessSms::preview($business, [[(string) $party->mobile, $message]]),
            'again' => $row['reminded_days'] !== null && $row['reminded_days'] < (int) DuesAssistSettings::get('wait_days'),
        ]);
    }
}
