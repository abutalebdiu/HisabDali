<?php

namespace App\Modules\Parties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyLink;
use App\Modules\Parties\Support\PartyLinkException;
use App\Modules\Parties\Support\PartyLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * M10.03 Business side of a party link: the section "অ্যাপে যুক্ত" on the
 * party page (PG-A37). Added by hand (batch 8). Every action needs
 * core.party.party.link (routes) and is online only.
 *
 *   POST   /panel/parties/{party}/link           request   (MSG-M10.03-01, -02, -10)
 *   POST   /panel/parties/{party}/link/confirm   "হ্যাঁ, ইনিই" (MSG-M10.03-06, -11) or "না"
 *   POST   /panel/parties/{party}/link/same      the account has a new number, still the same person (batch 26)
 *   PATCH  /panel/parties/{party}/link           the switch "হিসাব দেখতে দিন"
 *   DELETE /panel/parties/{party}/link           withdraw a request or end the link (MSG-M10.03-08)
 */
class PartyLinkController extends Controller
{
    public function store(Request $request, Party $party): RedirectResponse
    {
        $data = $request->validate(['allow_statement' => ['nullable', 'boolean']]);

        try {
            PartyLinks::request($party, (bool) ($data['allow_statement'] ?? false), (string) $request->user()->getKey());
        } catch (PartyLinkException $e) {
            return $this->back($party)->with('error', $e->userMessage());
        }

        return $this->back($party)->with('success', __('party_links.msg.request_sent', ['name' => $party->name]));
    }

    public function confirm(Request $request, Party $party): RedirectResponse
    {
        $data = $request->validate(['link_id' => ['required', 'uuid'], 'confirm' => ['required', 'boolean']]);
        $link = $this->link($party, $data['link_id']);

        try {
            if ($request->boolean('confirm')) {
                PartyLinks::confirm($link, (string) $request->user()->getKey());

                return $this->back($party)->with('success', __('party_links.msg.linked', ['party_name' => $party->name]));
            }

            PartyLinks::cancel($link, (string) $request->user()->getKey());
        } catch (PartyLinkException $e) {
            return $this->back($party)->with('error', $e->userMessage());
        }

        return $this->back($party)->with('success', __('party_links.msg.cancelled'));
    }

    public function update(Request $request, Party $party): RedirectResponse
    {
        $data = $request->validate(['link_id' => ['required', 'uuid'], 'allow_statement' => ['nullable', 'boolean']]);
        $link = $this->link($party, $data['link_id']);

        if (! in_array($link->status, [PartyLink::PENDING, PartyLink::ACCEPTED, PartyLink::REFUSED, PartyLink::LINKED], true)) {
            return $this->back($party)->with('error', __('party_links.msg.invalid_transition'));
        }

        PartyLinks::allowStatement($link, (bool) ($data['allow_statement'] ?? false));

        return $this->back($party)->with('success', __('party_links.msg.switch_saved'));
    }

    public function destroy(Request $request, Party $party): RedirectResponse
    {
        $data = $request->validate(['link_id' => ['required', 'uuid']]);
        $link = $this->link($party, $data['link_id']);

        try {
            if ($link->status === PartyLink::LINKED) {
                PartyLinks::end($link, 'business', (string) $request->user()->getKey());

                return $this->back($party)->with('success', __('party_links.msg.ended', ['party_name' => $party->name]));
            }

            PartyLinks::cancel($link, (string) $request->user()->getKey());
        } catch (PartyLinkException $e) {
            return $this->back($party)->with('error', $e->userMessage());
        }

        return $this->back($party)->with('success', __('party_links.msg.cancelled'));
    }

    /** "The same person": the account has a new number, and the business has asked. */
    public function same(Request $request, Party $party): RedirectResponse
    {
        $data = $request->validate(['link_id' => ['required', 'uuid']]);

        try {
            PartyLinks::sameUser($this->link($party, $data['link_id']), (string) $request->user()->getKey());
        } catch (PartyLinkException $e) {
            return $this->back($party)->with('error', $e->userMessage());
        }

        return $this->back($party)->with('success', __('party_links.msg.number_seen', ['party_name' => $party->name]));
    }

    private function link(Party $party, string $id): PartyLink
    {
        return PartyLink::query()->where('party_id', $party->getKey())->whereKey($id)->firstOrFail();
    }

    private function back(Party $party): RedirectResponse
    {
        return redirect()->route('panel.parties.show', $party);
    }
}
