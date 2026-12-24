<?php

namespace App\Modules\MosqueDonations\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Schedule;
use App\Modules\Funds\Support\Funds;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueDonations\Requests\SheetRequest;
use App\Modules\MosqueDonations\Requests\SubscriptionRequest;
use App\Modules\MosqueDonations\Support\Donations;
use App\Modules\MosqueDonations\Support\DonationSettings;
use App\Modules\MosqueDonations\Support\Subscriptions;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\RegularDues\Support\DuePlans;
use App\Modules\RegularDues\Support\DuesException;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M48.02 Regular subscriptions: the list, one person, the collecting sheet and its paper. Added by hand (batch 30). */
class SubscriptionController extends Controller
{
    use ForDonations;

    private const SHOW = ['all', 'missing', 'ended'];

    public function index(Request $request): View
    {
        $all = Subscriptions::rows(self::business());
        $show = in_array($request->query('show'), self::SHOW, true) ? (string) $request->query('show') : 'all';
        $pick = [
            'all' => $all->filter(fn (array $r) => $r['now'] !== null), 'missing' => $all->filter(fn (array $r) => $r['state']['owed'] > 0), 'ended' => $all->filter(fn (array $r) => $r['now'] === null),
        ];
        $words = self::words($request);

        return view('mosque_donations::subs.index', ['rows' => $this->page($request, Subscriptions::search($pick[$show], $words, self::mobiles()), (int) DonationSettings::get('per_page')), 'show' => $show, 'words' => $words,
            'counts' => array_map(fn (Collection $c) => $c->count(), $pick), 'missing' => (int) $all->sum(fn (array $r) => $r['state']['owed'])]);
    }

    public function create(Request $request): View
    {
        return view('mosque_donations::subs.create', self::givers($request) + ['from' => Subscriptions::firstDay()]);
    }

    public function store(SubscriptionRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $party = Subscriptions::start(self::business(), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_donations.subscriptions.show', $party)->with('success', __('mosque_donations.done.sub_started', ['name' => $party->name]));
        });
    }

    public function show(Party $party): View
    {
        $row = $this->row($party);
        $today = DonationSettings::today();
        $days = collect(DuePlans::days($row['plans'], $today));
        $unpaid = collect($row['state']['unpaid'])->keyBy(fn (array $d) => $d['day'].($d['opening'] ? '-' : ''));

        return view('mosque_donations::subs.show', ['row' => $row, 'party' => $party, 'today' => $today, 'days' => $days->reverse()->take(24)->values(), 'unpaid' => $unpaid, 'gifts' => Donations::of($party, 12)->where('kind', 'subscription'),
            'last' => $row['now'] ?? $row['plans']->last(), 'reminder' => Subscriptions::reminder(self::business(), $row), 'coming' => $row['plans']->filter(fn (Schedule $s) => $s->starts_on->toDateString() > $today)]);
    }

    public function change(SubscriptionRequest $request, Party $party): RedirectResponse
    {
        return $this->trying(function () use ($request, $party) {
            $data = $request->values();
            // From a day on: the agreement that counts on that day is the one that ends.
            $plan = DuePlans::now($this->row($party)['plans'], $data['from']) ?? throw new DuesException('ended', [], 'from');
            $new = Subscriptions::change($plan, $party, $data['paisa'], $data['freq'], $data['from'], (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_donations.subscriptions.show', $party)->with('success', __('mosque_donations.done.sub_changed', ['day' => Display::date($new->starts_on)]));
        });
    }

    public function stop(Request $request, Party $party): RedirectResponse
    {
        $data = $request->validate(['last_day' => ['required', ...FieldRules::planDate()]], attributes: (array) __('mosque_donations.fields'));

        return $this->trying(function () use ($party, $data) {
            $plan = DuePlans::now($this->row($party)['plans'], $data['last_day']) ?? throw new DuesException('ended', [], 'last_day');
            Subscriptions::stop($plan, $party, $data['last_day']);

            return redirect()->route('panel.mosque_donations.subscriptions.show', $party)->with('success', __('mosque_donations.done.sub_stopped', ['name' => $party->name]));
        });
    }

    /** One month let off with a reason, or asked for again (back=1). */
    public function letOff(Request $request, Party $party): RedirectResponse
    {
        $request->merge(['why' => BanglaInput::text($request->input('why'))]);
        $back = $request->boolean('back');
        $data = $request->validate(['due_day' => ['required', ...FieldRules::planDate()], 'why' => $back ? ['exclude'] : ['required', ...FieldRules::shortText(200)]], attributes: (array) __('mosque_donations.fields'));

        return $this->trying(function () use ($party, $data, $back) {
            Subscriptions::letOff(self::business(), $party, $data['due_day'], $back ? null : $data['why']);

            return redirect()->route('panel.mosque_donations.subscriptions.show', $party)->with('success', __('mosque_donations.done.'.($back ? 'let_off_back' : 'let_off')));
        }, ['day' => 'due_day']);
    }

    /** Many people on one page; a sum beside those who gave. */
    public function sheet(Request $request): View
    {
        $business = self::business();
        $words = self::words($request);

        return view('mosque_donations::subs.sheet', [
            'rows' => $this->page($request, Subscriptions::search($this->open(), $words, self::mobiles()), (int) DonationSettings::get('sheet_max')), 'words' => $words, 'accounts' => Donations::accounts($business), 'funds' => Funds::options($business),
            'today' => DonationSettings::today(), 'key' => (string) old('form_key', Str::uuid()), 'saved' => (array) session('sheet_saved', []),
        ]);
    }

    /** Rows that could not be written stay on the page with their words, the others are done. */
    public function collect(SheetRequest $request): RedirectResponse
    {
        $people = $request->people();
        $key = (string) $request->validated('form_key');
        ['saved' => $saved, 'errors' => $errors] = Subscriptions::collect(self::business(), $people, (string) $request->validated('account_id'), (string) $request->validated('day'), $request->validated('fund_id'), $key, (string) $request->user()->getKey());
        $said = $saved === [] ? null : __('mosque_donations.done.sheet', ['n' => Display::number(count($saved)), 'sum' => Money::show((int) array_sum(array_map(fn ($d) => (int) $d->voucher->total_paisa, $saved)))]);
        $done = redirect()->to(route('panel.mosque_donations.subscriptions.sheet', array_filter(['q' => $request->query('q'), 'page' => $request->query('page')])))->with('success', $said)->with('sheet_saved', $saved === [] ? [] : [$key]);

        if ($errors === []) {
            return $done;
        }

        // Another key: what was written keeps the old one, what is typed again is a new sheet.
        return $done->with('error', count($errors) === 1 ? reset($errors) : __('mosque_donations.errors.sheet_some', ['n' => Display::number(count($errors))]))
            ->withErrors(collect($errors)->mapWithKeys(fn (string $e, $id) => ['amount.'.$id => $e])->all())
            ->withInput(['form_key' => (string) Str::uuid(), 'amount' => array_map(fn (array $r) => Money::toTaka($r['paisa']), array_intersect_key($people, $errors)), 'account_id' => $request->validated('account_id'), 'fund_id' => $request->validated('fund_id'), 'day' => $request->validated('day')]);
    }

    /** The receipts of one sheet, one after the other. */
    public function receipts(string $sheet): View
    {
        $business = self::business();
        $rows = Donations::rows($business)->where('sheet_key', $sheet)->with(['voucher.party', 'creator:id,name'])->orderBy('created_at')->orderBy('id')->get();
        abort_if($rows->isEmpty(), 404);
        $layout = PrintLayout::for($business, 'receipt', null, 'a4');

        return view('mosque_donations::subs.receipts', ['layout' => ['show_signature' => false] + $layout, 'lang' => $layout['language'], 'title' => __('mosque_donations.receipt.many_title', [], $layout['language']), 'docNumber' => '', 'docDate' => $rows->first()->voucher->voucher_date->format('d/m/Y'), 'rows' => $rows]);
    }

    /** The paper list for the collector; no mobiles. */
    public function paper(Request $request): View
    {
        $business = self::business();
        $layout = PrintLayout::for($business, 'invoice', paper: 'a4');

        return view('mosque_donations::subs.paper', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + $layout, 'title' => __('mosque_donations.subs.paper_title'), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')),
            'rows' => Subscriptions::search($this->open(), self::words($request), self::mobiles())->values()]);
    }

    /** @return Collection<string, array<string, mixed>> */
    private function open(): Collection
    {
        return Subscriptions::rows(self::business())->filter(fn (array $r) => Subscriptions::open($r));
    }

    /** @return array<string, mixed> */
    private function row(Party $party): array
    {
        return Subscriptions::one(self::business(), $party) ?? abort(404);
    }

    /** @param Collection<string, array<string, mixed>> $rows */
    private function page(Request $request, Collection $rows, int $size): LengthAwarePaginator
    {
        $at = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator($rows->slice(($at - 1) * $size, $size)->values(), $rows->count(), $size, $at, ['path' => $request->url(), 'query' => $request->except('page')]);
    }
}
