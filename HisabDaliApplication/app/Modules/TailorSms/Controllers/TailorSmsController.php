<?php

namespace App\Modules\TailorSms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Party;
use App\Modules\TailorSms\Models\TailorMessage;
use App\Modules\TailorSms\Support\Consents;
use App\Modules\TailorSms\Support\ReadySettings;
use App\Modules\TailorSms\Support\ReadySms;
use App\Modules\TailorSms\Support\ReadyWords;
use App\Modules\TailorSms\Support\SmsException;
use App\Modules\TailorSms\Support\Told;
use App\Modules\TailorSms\Support\Waiting;
use App\Modules\TailorSms\Support\WaitingItem;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M62.03 "কাকে জানাবেন": orders that are ready, with a call button and the
 * text to copy. Numbers are only for those who do the work of the day; the
 * SMS switch belongs to commerce.tailoring.sms.manage. Added by hand (batch 37).
 */
class TailorSmsController extends Controller
{
    /** One of these may call and press. */
    public const WORKS = ['commerce.tailoring.sms.manage', 'commerce.tailoring.order.create'];

    public function index(): View
    {
        $business = CurrentBusiness::get();
        $most = (int) ReadySettings::get('list_max');
        $all = Waiting::of($business, $most + 1);
        $items = $all->take($most);
        $key = fn (WaitingItem $i) => $i->order->getKey().$i->kind;

        return view('tailor_sms::index', [
            'items' => $items, 'more' => $all->count() > $most, 'texts' => $items->mapWithKeys(fn (WaitingItem $i) => [$key($i) => ReadyWords::text($business, $i)]), 'key' => $key,
            'done' => Waiting::rows($business)->with(['order.party', 'by'])->where('day', ReadySettings::today())->whereNot('state', TailorMessage::FAILED)->orderByDesc('updated_at')->limit($most)->get(),
            'works' => Access::allowsAny(self::WORKS), 'set' => $set = ReadySettings::of($business), 'used' => ReadySms::used($business), 'empty' => (int) $set['sms'] === 1 && ReadySettings::emptySince($business) !== null,
        ]);
    }

    public function mark(Request $request): RedirectResponse
    {
        abort_unless(Access::allowsAny(self::WORKS), 403);
        $state = is_string($request->input('state')) ? $request->input('state') : '';

        try {
            Told::mark(CurrentBusiness::get(), mb_substr((string) $request->input('order'), 0, 40), mb_substr((string) $request->input('kind'), 0, 10), $state, $request->user());
        } catch (SmsException $e) {
            return redirect()->route('panel.tailor_sms.index')->with('error', $e->userMessage());
        }

        return redirect()->route('panel.tailor_sms.index')->with('success', __('tailor_sms.done.'.$state));
    }

    public function undo(TailorMessage $message): RedirectResponse
    {
        abort_unless(Access::allowsAny(self::WORKS), 403);
        $back = redirect()->route('panel.tailor_sms.index');

        return Told::undo($message) ? $back->with('success', __('tailor_sms.done.undone')) : $back->with('error', __('tailor_sms.errors.undo'));
    }

    /** The customer says yes or no: from the list or the page of an order. */
    public function consent(Request $request, Party $party): RedirectResponse
    {
        abort_unless(Access::allowsAny(self::WORKS), 403);
        Consents::set(CurrentBusiness::get(), (string) $party->getKey(), $request->boolean('yes'), (string) $request->user()->getKey());

        return back()->with('success', __('tailor_sms.done.'.($request->boolean('yes') ? 'yes' : 'no'), ['name' => $party->name]));
    }
}
