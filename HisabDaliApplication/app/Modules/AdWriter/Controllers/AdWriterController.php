<?php

namespace App\Modules\AdWriter\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdWriter\Models\AdAiDraft;
use App\Modules\AdWriter\Requests\AdPhotoStartRequest;
use App\Modules\AdWriter\Requests\AdReplyDraftRequest;
use App\Modules\AdWriter\Support\AdReplies;
use App\Modules\AdWriter\Support\AdWriterException;
use App\Modules\AdWriter\Support\AdWriterSettings;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdException;
use App\Modules\Classifieds\Support\AdPhotos;
use App\Modules\Classifieds\Support\Ads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M80.17 An ad that begins with its pictures, the switch for the answer that goes by itself, and a proposal for an answer. The writing itself is a button of the form of the ad (PostAdController). Added by hand (batch 48). */
class AdWriterController extends Controller
{
    /** A draft without a word yet, only pictures; the next page has the button. */
    public function start(AdPhotoStartRequest $request): RedirectResponse
    {
        abort_unless(AdWriterSettings::offered($this->person($request), AdWriterSettings::WRITER), 404);

        try {
            $ad = Ads::start($this->person($request), '', null);
            $problems = AdPhotos::add($ad, $request->photos());
        } catch (AdException $e) {
            return redirect()->route('ads.create')->withErrors(['photos' => $e->userMessage()]);
        }

        // Nothing usable came: no empty draft stays behind.
        if ($ad->photos()->doesntExist()) {
            Ads::delete($ad);

            return redirect()->route('ads.create')->withErrors(['photos' => $problems]);
        }

        $to = redirect()->to(route('ads.edit', $ad).'#ai');

        return $problems === [] ? $to : $to->withErrors(['photos' => $problems]);
    }

    public function auto(Request $request, string $ad): RedirectResponse
    {
        $row = Ads::mine($this->person($request), $ad);
        abort_if($row->isDraft(), 404);
        $on = $request->boolean('on');
        Ads::autoThere($row, $on);

        return redirect()->to(route('account.ads.show', $row).'#auto')->with('status', __('ad_writer.auto.'.($on ? 'done_on' : 'done_off')));
    }

    public function reply(AdReplyDraftRequest $request, string $chat): RedirectResponse
    {
        // Only the poster's own talk; anybody else's is a 404.
        $row = AdChat::query()->ofPerson($this->person($request), AdChat::POSTER)->with(['ad', 'buyer:id,name', 'poster:id,name'])->findOrFail($chat);
        $to = redirect()->to(route('account.ad_chats.show', $row).'#write');

        try {
            $draft = AdReplies::ask($row, $this->person($request), $request->validated('ai_payer'), (string) $request->validated('ai_key'));
        } catch (AdWriterException $e) {
            return $to->withErrors(['ai' => $e->userMessage()]);
        }

        return match (true) {
            $draft->state === AdAiDraft::PROPOSED && (string) $draft->ad_chat_id === (string) $row->getKey() => $to->withInput(['body' => (string) $draft->proposed['reply']])->with('ai_reply', true),
            $draft->problem() !== null => $to->withErrors(['ai' => AdWriterSettings::why($draft->problem())]),
            default => $to->withErrors(['ai' => AdWriterSettings::why('waits')]),
        };
    }

    private function person(Request $request): User
    {
        /** @var User $user the "auth" middleware saw to it */
        $user = $request->user();

        return $user;
    }
}
