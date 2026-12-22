<?php

namespace App\Modules\AdChats\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdChats\Models\AdLook;
use App\Modules\AdChats\Requests\AdCallRequest;
use App\Modules\AdChats\Requests\AdPriceRequest;
use App\Modules\AdChats\Support\AdCalls;
use App\Modules\AdChats\Support\AdChatException;
use App\Modules\AdChats\Support\AdChatRules;
use App\Modules\AdChats\Support\AdContacts;
use App\Modules\AdChats\Support\AdOffers;
use App\Modules\AdChats\Support\SavedAds;
use App\Modules\Classifieds\Models\Ad;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M80.05 The buttons of an ad's page: number, WhatsApp, a price, call me back, keep it. Every one leads back to the ad. Added by hand (batch 20). */
class AdContactController extends Controller
{
    /** Signing in and proving the number come back here, and from here to the ad. */
    public function go(string $ad): RedirectResponse
    {
        return $this->back($ad);
    }

    /** The page after it shows the number once; the number itself is not kept in the session. */
    public function number(Request $request, string $ad): RedirectResponse
    {
        return $this->act($ad, function () use ($request, $ad) {
            AdContacts::look($request->user(), $ad, AdLook::NUMBER);

            return $this->back($ad)->with('ad_number', $ad);
        });
    }

    public function whatsapp(Request $request, string $ad): RedirectResponse
    {
        return $this->act($ad, function () use ($request, $ad) {
            $mobile = AdContacts::look($request->user(), $ad, AdLook::WHATSAPP);
            $words = __('ad_chat.whatsapp_words', ['title' => (string) Ad::query()->whereKey($ad)->value('title')]);

            return redirect()->away('https://wa.me/'.ltrim($mobile, '+').'?text='.rawurlencode((string) $words))->header('Referrer-Policy', 'no-referrer');
        });
    }

    public function offer(AdPriceRequest $request, string $ad): RedirectResponse
    {
        return $this->act($ad, fn () => redirect()->to(route('account.ad_chats.show', AdOffers::make($request->user(), $ad, $request->paisa())).'#last')->with('status', __('ad_chat.done.offered')));
    }

    public function call(AdCallRequest $request, string $ad): RedirectResponse
    {
        return $this->act($ad, function () use ($request, $ad) {
            AdCalls::ask($request->user(), $ad, (string) $request->validated('time'));

            return $this->back($ad)->with('status', __('ad_chat.done.called'));
        });
    }

    public function callBack(Request $request, string $ad): RedirectResponse
    {
        AdCalls::takeBack($request->user(), $ad);

        return $this->back($ad)->with('status', __('ad_chat.done.call_back'));
    }

    public function save(Request $request, string $ad): RedirectResponse
    {
        $done = SavedAds::toggle($request->user(), $ad);

        return match ($done) {
            'added', 'removed' => back()->with('status', __('ad_chat.done.save_'.$done)),
            default => back()->withErrors(['save' => __('ad_chat.errors.save_'.$done, ['max' => Display::number((int) AdChatRules::get('saves_max'))])]),
        };
    }

    private function act(string $ad, Closure $do): RedirectResponse
    {
        abort_unless(Ad::query()->sent()->whereKey($ad)->exists(), 404);

        try {
            return $do();
        } catch (AdChatException $e) {
            return $this->back($ad)->withInput()->withErrors([$e->field === 'price' ? 'price' : 'contact' => $e->userMessage()]);
        }
    }

    /** The ad; the list when it is not to be seen, so that nothing of it is told. */
    private function back(string $id): RedirectResponse
    {
        $ad = Ad::query()->sent()->findOrFail($id);

        return $ad->isShown() ? redirect()->to(route('ads.show', $ad->slug).'#contact') : redirect()->route('ads.index')->with('status', __('ad_chat.errors.gone'));
    }
}
