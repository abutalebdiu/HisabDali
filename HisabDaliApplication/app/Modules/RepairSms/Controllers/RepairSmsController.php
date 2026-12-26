<?php

namespace App\Modules\RepairSms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Party;
use App\Modules\RepairSms\Models\RepairMessage;
use App\Modules\RepairSms\Support\Consents;
use App\Modules\RepairSms\Support\ReadySettings;
use App\Modules\RepairSms\Support\ReadySms;
use App\Modules\RepairSms\Support\ReadyWords;
use App\Modules\RepairSms\Support\SmsException;
use App\Modules\RepairSms\Support\Told;
use App\Modules\RepairSms\Support\Waiting;
use App\Modules\RepairSms\Support\WaitingItem;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M63.03 "কাকে জানাবেন": tickets that are ready, with a call button and the
 * text to copy. Numbers are only for those who do the work of the day; the
 * SMS switch belongs to commerce.phone_shop.sms.manage. Added by hand (batch 38).
 */
class RepairSmsController extends Controller
{
    /** One of these may call and press. */
    public const WORKS = ['commerce.phone_shop.sms.manage', 'commerce.phone_shop.repair.create'];

    public function index(): View
    {
        $business = CurrentBusiness::get();
        $most = (int) ReadySettings::get('list_max');
        $all = Waiting::of($business, $most + 1);
        $items = $all->take($most);
        $key = fn (WaitingItem $i) => $i->ticket->getKey().$i->kind;

        return view('repair_sms::index', [
            'items' => $items, 'more' => $all->count() > $most, 'texts' => $items->mapWithKeys(fn (WaitingItem $i) => [$key($i) => ReadyWords::text($business, $i)]), 'key' => $key,
            'done' => Waiting::rows($business)->with(['ticket.party', 'by'])->where('day', ReadySettings::today())->whereNot('state', RepairMessage::FAILED)->orderByDesc('updated_at')->limit($most)->get(),
            'works' => Access::allowsAny(self::WORKS), 'set' => $set = ReadySettings::of($business), 'used' => ReadySms::used($business), 'empty' => (int) $set['sms'] === 1 && ReadySettings::emptySince($business) !== null,
        ]);
    }

    public function mark(Request $request): RedirectResponse
    {
        abort_unless(Access::allowsAny(self::WORKS), 403);
        $state = is_string($request->input('state')) ? $request->input('state') : '';

        try {
            Told::mark(CurrentBusiness::get(), mb_substr((string) $request->input('ticket'), 0, 40), mb_substr((string) $request->input('kind'), 0, 10), $state, $request->user());
        } catch (SmsException $e) {
            return redirect()->route('panel.repair_sms.index')->with('error', $e->userMessage());
        }

        return redirect()->route('panel.repair_sms.index')->with('success', __('repair_sms.done.'.$state));
    }

    public function undo(RepairMessage $message): RedirectResponse
    {
        abort_unless(Access::allowsAny(self::WORKS), 403);
        $back = redirect()->route('panel.repair_sms.index');

        return Told::undo($message) ? $back->with('success', __('repair_sms.done.undone')) : $back->with('error', __('repair_sms.errors.undo'));
    }

    /** The customer says yes or no: from the list or the page of a ticket. */
    public function consent(Request $request, Party $party): RedirectResponse
    {
        abort_unless(Access::allowsAny(self::WORKS), 403);
        Consents::set(CurrentBusiness::get(), (string) $party->getKey(), $request->boolean('yes'), (string) $request->user()->getKey());

        return back()->with('success', __('repair_sms.done.'.($request->boolean('yes') ? 'yes' : 'no'), ['name' => $party->name]));
    }
}
