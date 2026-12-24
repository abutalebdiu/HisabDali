<?php

namespace App\Modules\ClubGifts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ClubGifts\Models\ClubForeignPaper;
use App\Modules\ClubGifts\Requests\ForeignGiftRequest;
use App\Modules\ClubGifts\Requests\ForeignPaperRequest;
use App\Modules\ClubGifts\Support\Foreign;
use App\Modules\ClubGifts\Support\ForeignPapers;
use App\Modules\ClubGifts\Support\GiftList;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubGifts\Support\Grants;
use App\Modules\ClubPeople\Controllers\ClubPages;
use App\Modules\ClubPeople\Support\ClubSettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityWorks\Support\Works;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M51.02 Money from abroad: why it is shut or on which papers it is open, the registration and bank account of the club, and one entry. Added by hand (batch 31). */
class ClubForeignController extends Controller
{
    use ClubPages;

    public function index(): View
    {
        $business = self::business();
        $paper = ForeignPapers::current($business);
        $soon = $paper !== null && $paper->valid_until->toDateString() <= CarbonImmutable::parse(ClubSettings::today())->addMonths((int) ClubSettings::get('renew_months'))->toDateString();

        return view('club_gifts::foreign.index', ['closed' => Foreign::closed($business), 'why' => Foreign::why($business), 'paper' => $paper?->load('account'), 'soon' => $soon,
            'past' => ClubForeignPaper::query()->whereNotNull('ended_at')->with('account')->latest()->limit(10)->get(), 'rows' => GiftList::query($business, 'foreign')->paginate((int) ClubSettings::get('per_page'))]);
    }

    public function paper(): View|RedirectResponse
    {
        $business = self::business();

        if (Foreign::closed($business) === 'platform') {
            return redirect()->route('panel.club_gifts.foreign.index')->with('error', Foreign::why($business));
        }

        return view('club_gifts::foreign.paper', ['paper' => ForeignPapers::current($business), 'banks' => ForeignPapers::banks($business), 'today' => ClubSettings::today()]);
    }

    public function savePaper(ForeignPaperRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            ForeignPapers::save(self::business(), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.club_gifts.foreign.index')->with('success', __('club_foreign.done.registered'));
        });
    }

    public function create(Request $request): View|RedirectResponse
    {
        $business = self::business();

        if (! Foreign::open($business)) {
            return redirect()->route('panel.club_gifts.foreign.index')->with('error', Foreign::why($business));
        }

        $words = self::words($request);
        $grant = is_string($request->query('grant')) ? $request->query('grant') : null;
        $party = (string) old('party_id', is_string($request->query('party')) ? $request->query('party') : '');

        // As on the form for gifts of the country: only names of a list this person may see.
        $kinds = array_values(array_filter(People::KINDS, fn (string $k) => Access::allows('community.club.'.$k.'.view')));

        return view('club_gifts::foreign.create', ['givers' => Gifts::givers($business, $kinds, $words, self::mobiles(), $party === '' ? null : $party, 'abroad'), 'party' => $party, 'words' => $words, 'paper' => ForeignPapers::current($business)->load('account'),
            'grants' => Grants::options($business, true, $grant), 'grant' => (string) $grant, 'projects' => Works::options($business, Works::PROGRAM), 'today' => ClubSettings::today(), 'key' => (string) old('form_key', Str::uuid())]);
    }

    public function store(ForeignGiftRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $business = self::business();
            // Only one account may take it, so the form does not ask; while it is shut there is none.
            Foreign::assertOpen($business);
            $gift = Gifts::take($business, $request->values() + ['account_id' => (string) ForeignPapers::current($business)?->account_id], (string) $request->user()->getKey());

            return redirect()->route('panel.club_gifts.show', $gift)->with('success', __('club_gifts.done.taken'));
        }, ['voucher_date' => 'day', 'account_id' => 'form']);
    }
}
