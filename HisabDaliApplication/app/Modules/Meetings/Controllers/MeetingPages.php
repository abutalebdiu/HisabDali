<?php

namespace App\Modules\Meetings\Controllers;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\Meetings\Models\Meeting;
use App\Modules\Meetings\Support\Invited;
use App\Modules\Meetings\Support\MeetingException;
use App\Modules\Meetings\Support\MeetingSettings;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;

/** What the pages of meetings share. Added by hand (batch 31). */
trait MeetingPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** A refusal goes back to the page, beside its field and on top. @param Closure(): RedirectResponse $do */
    private function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (MeetingException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', in_array($e->field, ['form', 'state_words', 'reopen_words'], true) ? $e->userMessage() : null);
        }
    }

    /** The names of all who are called are the list of members, or of the owners of a building: only for whoever may see that list, or writes meetings; those of a committee for whoever may see committees. Others get the numbers. */
    private static function names(Meeting $meeting): bool
    {
        return CommunityAccess::allows('meeting.manage') || CommunityAccess::allows('member.view', ['M48', 'M49', 'M51']) || CommunityAccess::allows('flat.view', ['M50'])
            || ($meeting->invites === Meeting::COMMITTEE && CommunityAccess::allows('committee.view'));
    }

    /** People to choose from as chair, writer or for a decision: who came (or was called), with $keep among them. @param list<?string> $keep @return array<string, string> */
    private function pickable(Meeting $meeting, array $keep = []): array
    {
        $most = (int) MeetingSettings::get('list_max');
        $rows = $meeting->wasHeld() && $meeting->people()->exists() ? $meeting->people()->with('party')->get() : Invited::rows($meeting)->take($most);
        $out = $rows->filter(fn ($r) => $r->party !== null)->mapWithKeys(fn ($r) => [(string) $r->party->getKey() => $r->party->name])->all();

        foreach (array_filter([$meeting->chair, $meeting->writer]) as $party) {
            $out[(string) $party->getKey()] ??= $party->name;
        }

        foreach (Party::query()->whereIn('id', array_diff(array_filter($keep), array_keys($out)))->get() as $party) {
            $out[(string) $party->getKey()] = $party->name;
        }

        return $out;
    }

    /** @return array<string, mixed> the sheet of an A4 page, without the signatures of a bill */
    private function sheet(): array
    {
        return ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for(self::business(), 'invoice', paper: 'a4');
    }
}
