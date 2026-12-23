<?php

namespace App\Modules\Parties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\PartyLink;
use App\Modules\Parties\Support\PartyLinkException;
use App\Modules\Parties\Support\PartyLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M10.03 User side of party links, on the website's account area
 * ("যেসব ব্যবসা আমাকে যুক্ত করতে চায়" and "যুক্ত ব্যবসা", the PG-A59
 * sections). Added by hand (batch 8). Needs only sign-in: every action
 * acts on requests for the person's own verified number or on their own
 * links (PartyLinks checks it); anything else reads as not found.
 */
class MyPartyLinkController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('parties::party_links.mine', [
            'user' => $user,
            'lists' => PartyLinks::forUser($user),
            'verified' => PartyLinks::userHash($user) !== null,
        ]);
    }

    public function accept(Request $request, string $link): RedirectResponse
    {
        return $this->act(fn (PartyLink $row) => PartyLinks::accept($row, $request->user()), $link, 'party_links.msg.accepted');
    }

    public function refuse(Request $request, string $link): RedirectResponse
    {
        return $this->act(fn (PartyLink $row) => PartyLinks::refuse($row, $request->user()), $link, 'party_links.msg.refused');
    }

    public function end(Request $request, string $link): RedirectResponse
    {
        return $this->act(fn (PartyLink $row) => PartyLinks::endByUser($row, $request->user()), $link, 'party_links.msg.ended_by_you');
    }

    public function statement(Request $request, string $link): View|RedirectResponse
    {
        $row = $this->find($link);

        try {
            $data = PartyLinks::statement($row, $request->user(), $request->query('from'), $request->query('to'));
        } catch (PartyLinkException $e) {
            return redirect()->route('account.party_links.index')->with('error', $e->userMessage());
        }

        return view('parties::party_links.statement', ['link' => $row, 'data' => $data]);
    }

    private function act(callable $step, string $link, string $done): RedirectResponse
    {
        try {
            $step($this->find($link));
        } catch (PartyLinkException $e) {
            return redirect()->route('account.party_links.index')->with('error', $e->userMessage());
        }

        return redirect()->route('account.party_links.index')->with('status', __($done));
    }

    private function find(string $id): PartyLink
    {
        abort_unless(\Illuminate\Support\Str::isUuid($id), 404);

        return PartyLink::withoutGlobalScope('business')->with(['business:id,name,district,status', 'party:id,name'])->findOrFail($id);
    }
}
