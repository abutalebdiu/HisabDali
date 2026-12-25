<?php

namespace App\Modules\MessPeople\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\MessPeople\Models\MessManager;
use App\Modules\MessPeople\Requests\HandoverRequest;
use App\Modules\MessPeople\Support\Handover;
use App\Modules\MessPeople\Support\Logins;
use App\Modules\MessPeople\Support\Managers;
use App\Modules\MessPeople\Support\Members;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M54.06 Who runs the mess, and handing it over: pick the new one, count what
 * is there, see what stands open, hand over; both see the same paper and the
 * new one presses "বুঝে নিলাম". Written by hand (batch 33): it is a process,
 * not a table to fill.
 */
class MessManagerController extends Controller
{
    use MessPeoplePages;

    public function index(Request $request): View
    {
        $business = self::business();
        $now = Managers::now($business);
        $changes = Access::allows('home.mess.manager.change');

        return view('mess_people::manager.index', ['now' => $now, 'name' => Managers::name($business), 'ownerRuns' => Managers::isOwner($now), 'all' => Managers::all($business), 'changes' => $changes, 'people' => $changes ? $this->others($business, $now) : collect(),
            'ownerToo' => $changes && ! Managers::isOwner($now) && Members::ownerMember($business) === null, 'ownerName' => MessManager::ownerName((string) $business->getKey()), 'mayAccept' => $now !== null && $now->accepted_at === null && $now->sheet() !== [] && Managers::mayAccept($now, $request->user()), 'papers' => Access::allows('home.mess.account.view')]);
    }

    /** What stands open today, and boxes for what is counted. */
    public function hand(Request $request): View|RedirectResponse
    {
        $business = self::business();
        [$known, $to] = self::whom($business, is_string($request->query('to')) ? $request->query('to') : '');

        if (! $known) {
            return redirect()->route('panel.mess_manager.index')->with('error', __('mess_people.errors.pick_manager'));
        }

        return view('mess_people::manager.hand', ['to' => $to, 'toKey' => $to === null ? HandoverRequest::OWNER : (string) $to->getKey(), 'toName' => $to?->name() ?? MessManager::ownerName((string) $business->getKey()), 'from' => Managers::name($business), 'sheet' => Handover::now($business), 'login' => $to === null || Logins::live($to), 'key' => (string) Str::uuid()]);
    }

    public function store(HandoverRequest $request): RedirectResponse
    {
        $business = self::business();
        [$known, $to] = self::whom($business, (string) $request->validated('to'));
        abort_unless($known, 404);

        return $this->trying(function () use ($business, $request, $to) {
            $row = Managers::handOver($business, $request->user(), $to, $request->count(), $request->boolean('post'), $request->validated('words'), strtolower((string) $request->validated('form_key')));

            // Whoever handed over is a member again from the next page on: the paper is the one page both may open.
            return redirect()->route('panel.mess_manager.paper', $row)->with('success', __('mess_people.done.handed', ['name' => $row->name()]));
        });
    }

    /** The paper of one handover: for whoever sees the accounts of all, and for the two whose paper it is. */
    public function paper(Request $request, MessManager $messManager): View
    {
        $business = self::business();
        $mine = Mess::mine();
        abort_unless($messManager->sheet() !== [] && (Access::allows('home.mess.account.view') || ($mine !== null && in_array($mine->party_id, [$messManager->member?->party_id, $messManager->fromMember?->party_id], true))), 404);

        return view($request->query('as') === 'print' ? 'mess_people::manager.print' : 'mess_people::manager.paper', ['row' => $messManager, 'sheet' => $messManager->sheet(), 'to' => $messManager->name(), 'from' => $messManager->fromName(), 'mayAccept' => $messManager->accepted_at === null && Managers::mayAccept($messManager, $request->user()),
            'layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => __('mess_people.handover.paper'), 'docNumber' => '', 'docDate' => Display::date($messManager->from_on), 'business' => $business, 'list' => Access::allows('home.mess.member.view')]);
    }

    public function accept(Request $request, MessManager $messManager): RedirectResponse
    {
        return $this->trying(function () use ($request, $messManager) {
            Managers::accept(self::business(), $messManager, $request->user());

            return redirect()->route('panel.mess_manager.paper', $messManager)->with('success', __('mess_people.done.accepted'));
        });
    }

    /** Members who could run it from now on. @return \Illuminate\Support\Collection<int, MessMember> */
    private function others(Business $business, ?MessManager $now): \Illuminate\Support\Collection
    {
        return Members::now($business)->reject(fn (MessMember $m) => ! $m->isHere() || (Managers::isOwnerMember($m) ? Managers::isOwner($now) : (string) $m->getKey() === (string) $now?->member_id))->values();
    }

    /** @return array{0: bool, 1: ?MessMember} known, and the member (null = the owner) */
    private static function whom(Business $business, string $to): array
    {
        if ($to === HandoverRequest::OWNER) {
            // The owner who lives here is handed to as a member.
            return [true, Members::ownerMember($business)];
        }

        $member = Mess::member($business, $to);

        return [$member !== null && $member->left_on === null, $member];
    }
}
