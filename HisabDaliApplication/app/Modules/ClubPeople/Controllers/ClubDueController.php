<?php

namespace App\Modules\ClubPeople\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Schedule;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubPeople\Requests\DueRequest;
use App\Modules\ClubPeople\Requests\UsualRequest;
use App\Modules\ClubPeople\Support\ClubDues;
use App\Modules\ClubPeople\Support\ClubSettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\Funds\Support\Funds;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueDonations\Requests\SheetRequest;
use App\Modules\MosqueDonations\Support\Subscriptions;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\RegularDues\Support\DuePlans;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M51.01 Subscriptions of the members of a club (/panel/club_dues): who has
 * paid until when, one member, the sum for many in one press, the collecting
 * sheet and its paper. By hand and not from hisab:crud: a subscription is an
 * agreement of M41.03 without a table of its own. Added by hand (batch 31).
 */
class ClubDueController extends Controller
{
    use ClubPages;

    private const SHOW = ['all', 'missing', 'ended'];

    public function index(Request $request): View
    {
        $business = self::business();
        $all = ClubDues::rows($business);
        $show = self::oneOf($request, 'show', self::SHOW, 'all');
        $pick = ['all' => $all->filter(fn (array $r) => $r['now'] !== null), 'missing' => $all->filter(fn (array $r) => $r['state']['owed'] > 0), 'ended' => $all->filter(fn (array $r) => $r['now'] === null)];
        $words = self::words($request);

        return view('club_people::dues.index', ['rows' => $this->page($request, Subscriptions::search($pick[$show], $words, self::mobiles()), (int) ClubSettings::get('per_page')), 'show' => $show, 'words' => $words,
            'counts' => array_map(fn (Collection $c) => $c->count(), $pick), 'missing' => (int) $all->sum(fn (array $r) => $r['state']['owed']), 'without' => ClubDues::without($business), 'members' => PeopleList::query($business, People::MEMBER)->reorder()->count()]);
    }

    /** The same sum for one or many members in one press. */
    public function set(Request $request): View
    {
        $business = self::business();
        $words = self::words($request);
        $usual = ClubSettings::of($business);
        $one = is_string($request->query('party')) ? $request->query('party') : '';

        return view('club_people::dues.set', ['members' => ClubDues::forSetting($business, $words, self::mobiles()), 'words' => $words, 'usual' => $usual, 'one' => $one, 'from' => CarbonImmutable::parse(ClubSettings::today())->startOfMonth()->toDateString()]);
    }

    public function saveSet(DueRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            ['new' => $new, 'changed' => $changed] = ClubDues::set(self::business(), $request->validated('members'), $request->paisa(), (string) $request->validated('freq'), (string) $request->validated('from'), (string) $request->user()->getKey());
            $one = count((array) $request->validated('members')) === 1 ? $request->validated('members')[0] : null;

            return ($one === null ? redirect()->route('panel.club_dues.index') : redirect()->route('panel.club_dues.show', $one))->with('success', __('club_people.done.set', ['new' => Display::number($new), 'changed' => Display::number($changed)]));
        }, ['party_id' => 'members']);
    }

    public function show(Party $party): View
    {
        $row = $this->row($party);
        $today = ClubSettings::today();
        $days = collect(DuePlans::days($row['plans'], $today));

        return view('club_people::dues.show', ['row' => $row, 'party' => $party, 'today' => $today, 'days' => $days->reverse()->take(24)->values(), 'unpaid' => collect($row['state']['unpaid'])->keyBy(fn (array $d) => $d['day'].($d['opening'] ? '-' : '')),
            'gifts' => Access::allows('community.club.gift.view') ? Gifts::of($party, 12, 'subscription') : null, 'last' => $row['now'] ?? $row['plans']->last(), 'reminder' => ClubDues::reminder(self::business(), $row),
            'coming' => $row['plans']->filter(fn (Schedule $s) => $s->starts_on->toDateString() > $today), 'opening' => (int) (((array) $row['plans']->first()->getAttribute('attributes'))['opening_paisa'] ?? 0)]);
    }

    public function change(DueRequest $request, Party $party): RedirectResponse
    {
        $this->row($party);

        return $this->trying(function () use ($request, $party) {
            ClubDues::set(self::business(), [(string) $party->getKey()], $request->paisa(), (string) $request->validated('freq'), (string) $request->validated('from'), (string) $request->user()->getKey());

            return redirect()->route('panel.club_dues.show', $party)->with('success', __('club_people.done.changed', ['name' => $party->name]));
        }, ['members' => 'from']);
    }

    /** What was not paid from before HisabDali. */
    public function opening(Request $request, Party $party): RedirectResponse
    {
        $this->row($party);
        $request->merge(['opening' => BanglaInput::number($request->input('opening'))]);
        $data = $request->validate(['opening' => ['required', ...FieldRules::moneyOrZero()]], attributes: (array) __('club_people.fields'));

        return $this->trying(function () use ($party, $data) {
            ClubDues::opening(self::business(), $party, Money::toPaisa((string) $data['opening']));

            return redirect()->route('panel.club_dues.show', $party)->with('success', __('club_people.done.opening'));
        });
    }

    public function stop(Request $request, Party $party): RedirectResponse
    {
        $this->row($party);
        $data = $request->validate(['last_day' => ['required', ...FieldRules::planDate()]], attributes: (array) __('club_people.fields'));

        return $this->trying(function () use ($party, $data) {
            ClubDues::stop(self::business(), $party, $data['last_day']);

            return redirect()->route('panel.club_dues.show', $party)->with('success', __('club_people.done.stopped', ['name' => $party->name]));
        });
    }

    /** One month or year let off with a reason, or asked for again (back=1). */
    public function letOff(Request $request, Party $party): RedirectResponse
    {
        $this->row($party);
        $request->merge(['why' => BanglaInput::text($request->input('why'))]);
        $back = $request->boolean('back');
        $data = $request->validate(['due_day' => ['required', ...FieldRules::planDate()], 'why' => $back ? ['exclude'] : ['required', ...FieldRules::shortText(200)]], attributes: (array) __('club_people.fields'));

        return $this->trying(function () use ($party, $data, $back) {
            ClubDues::letOff(self::business(), $party, $data['due_day'], $back ? null : $data['why']);

            return redirect()->route('panel.club_dues.show', $party)->with('success', __('club_people.done.'.($back ? 'let_off_back' : 'let_off')));
        }, ['day' => 'due_day']);
    }

    /** Many members on one page; a sum beside those who paid. */
    public function sheet(Request $request): View
    {
        $words = self::words($request);

        return view('club_people::dues.sheet', [
            'rows' => $this->page($request, Subscriptions::search($this->open(), $words, self::mobiles()), (int) ClubSettings::get('sheet_max')), 'words' => $words, 'accounts' => Gifts::accounts(self::business()), 'funds' => Funds::options(self::business()),
            'today' => ClubSettings::today(), 'key' => (string) old('form_key', Str::uuid()), 'saved' => (array) session('sheet_saved', []),
        ]);
    }

    /** Rows that could not be written stay on the page with their words, the others are done. */
    public function collect(SheetRequest $request): RedirectResponse
    {
        $people = $request->people();
        $key = (string) $request->validated('form_key');
        ['saved' => $saved, 'errors' => $errors] = ClubDues::collect(self::business(), $people, (string) $request->validated('account_id'), (string) $request->validated('day'), $key, (string) $request->user()->getKey(), $request->validated('fund_id'));
        $said = $saved === [] ? null : __('club_people.done.sheet', ['n' => Display::number(count($saved)), 'sum' => Money::show((int) array_sum(array_map(fn ($g) => (int) $g->voucher->total_paisa, $saved)))]);
        $done = redirect()->to(route('panel.club_dues.sheet', array_filter(['q' => $request->query('q'), 'page' => $request->query('page')])))->with('success', $said)->with('sheet_saved', $saved === [] ? [] : [$key]);

        if ($errors === []) {
            return $done;
        }

        // Another key: what was written keeps the old one, what is typed again is a new sheet.
        return $done->with('error', count($errors) === 1 ? reset($errors) : __('club_people.errors.sheet_some', ['n' => Display::number(count($errors))]))
            ->withErrors(collect($errors)->mapWithKeys(fn (string $e, $id) => ['amount.'.$id => $e])->all())
            ->withInput(['form_key' => (string) Str::uuid(), 'amount' => array_map(fn (array $r) => Money::toTaka($r['paisa']), array_intersect_key($people, $errors)), 'account_id' => $request->validated('account_id'), 'fund_id' => $request->validated('fund_id'), 'day' => $request->validated('day')]);
    }

    /** The paper list for the collector; no mobiles. */
    public function paper(Request $request): View
    {
        $layout = PrintLayout::for(self::business(), 'invoice', paper: 'a4');

        return view('club_people::dues.paper', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + $layout, 'title' => __('club_people.dues.paper_title'), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')),
            'rows' => Subscriptions::search($this->open(), self::words($request), self::mobiles())->values()]);
    }

    /** The usual subscription and admission fee, only proposed on the forms. */
    public function settings(): View
    {
        return view('club_people::dues.settings', ['set' => ClubSettings::of(self::business())]);
    }

    public function saveSettings(UsualRequest $request): RedirectResponse
    {
        ClubSettings::save(self::business(), $request->values());

        return redirect()->route('panel.club_dues.index')->with('success', __('club_people.done.settings'));
    }

    /** @return Collection<string, array<string, mixed>> */
    private function open(): Collection
    {
        return ClubDues::rows(self::business())->filter(fn (array $r) => Subscriptions::open($r));
    }

    /** @return array<string, mixed> */
    private function row(Party $party): array
    {
        return ClubDues::one(self::business(), $party) ?? abort(404);
    }

    /** @param Collection<string, array<string, mixed>> $rows */
    private function page(Request $request, Collection $rows, int $size): LengthAwarePaginator
    {
        $at = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator($rows->slice(min($at - 1, $rows->count()) * $size, $size)->values(), $rows->count(), $size, $at, ['path' => $request->url(), 'query' => $request->except('page')]);
    }
}
