<?php

namespace App\Modules\DairyCows\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\CarePlans\Support\CarePlans;
use App\Modules\DairyBreeding\Models\DairyBreeding;
use App\Modules\DairyBreeding\Support\Breeding;
use App\Modules\DairyCows\Requests\CalfRequest;
use App\Modules\DairyCows\Requests\DairyCowRequest;
use App\Modules\DairyCows\Requests\DairySettingsRequest;
use App\Modules\DairyCows\Support\CowList;
use App\Modules\DairyCows\Support\CowPhotos;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyCows\Support\DairyException;
use App\Modules\DairyCows\Support\DairySettings;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Requests\ReasonRequest;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Photos;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\Units;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M58.01 The cows of a dairy farm: the list, one of them, adding a cow or a calf, changing, in milk and dry, papers, settings. Generated with hisab:crud, changed by hand (batch 35). */
class DairyCowController extends Controller
{
    use RefusesDairy;

    private const PER_PAGE = 60;

    public function index(Request $request): View
    {
        $b = $this->business();
        $gone = $request->query('show') === 'gone';
        $group = $this->group($request);
        $search = is_string($request->query('q')) ? mb_substr((string) BanglaInput::text($request->query('q')), 0, 60) : '';
        $found = CowList::find($b, $gone, $group, $search);
        $page = max(1, LengthAwarePaginator::resolveCurrentPage());
        $cows = new LengthAwarePaginator($found['cows']->forPage($page, self::PER_PAGE)->values(), $found['cows']->count(), self::PER_PAGE, $page, ['path' => route('panel.dairy_cows.index')]);

        return view('dairy_cows::dairy_cows.index', ['cows' => $cows->withQueryString(), 'counts' => $found['counts'], 'all' => $found['all'], 'gone' => $gone, 'group' => $group, 'search' => $search, 'today' => LivestockSettings::today(), 'left' => $gone ? CowList::left($cows->getCollection()->map(fn (LivestockUnit $u) => (string) $u->getKey())->all()) : []]
            + CowList::more($b, $cows->getCollection()));
    }

    public function create(): View
    {
        return view('dairy_cows::dairy_cows.create', $this->pickers(null) + $this->payments() + [
            'plans' => CarePlans::options($this->business(), 'cow'), 'cow' => null, 'formKey' => (string) Str::uuid(), 'today' => LivestockSettings::today(), 'mayBuy' => Access::allows('agri.livestock.money.create'), 'mayParty' => Access::allows(TradeRequest::PARTY_KEY), 'parties' => $this->parties(),
        ]);
    }

    public function store(DairyCowRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = $this->business();
            $by = (string) $request->user()->getKey();
            $cow = Photos::with($request->file('photo'), (string) $b->getKey(), fn (?string $path) => Cows::add($b, $request->details() + ['photo_path' => $path], $request->buy(), $by));

            return $this->to($cow, __('dairy_cows.done.added', ['name' => $cow->asset->name]));
        });
    }

    public function createCalf(Request $request): View
    {
        $mother = is_string($request->query('mother')) ? $request->query('mother') : null;

        return view('dairy_cows::dairy_cows.calf', ['mothers' => $this->mothers(null), 'mother' => $mother, 'formKey' => (string) Str::uuid(), 'today' => LivestockSettings::today(), 'breeding' => true]);
    }

    public function storeCalf(CalfRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = $this->business();
            $by = (string) $request->user()->getKey();
            $mother = Cows::find($b, (string) $request->validated('mother'));
            $data = $request->details();
            $calf = Photos::with($request->file('photo'), (string) $b->getKey(), fn (?string $path) => $this->born($mother, $data + ['photo_path' => $path], $by));

            return $this->to($calf, __('dairy_cows.done.added', ['name' => $calf->asset->name]));
        });
    }

    public function show(string $cow): View
    {
        return view('dairy_cows::dairy_cows.show', $this->facts($cow) + ['photos' => CowPhotos::of($unit = Cows::find($this->business(), $cow)), 'room' => CowPhotos::room($unit), 'today' => LivestockSettings::today(),
            'records' => $unit->records()->limit((int) LivestockSettings::get('last_records'))->get(), 'mayRemove' => $unit->asset->isActive() && $unit->records()->standing()->where('kind', '!=', LivestockRecord::IN)->doesntExist() && ! $this->bought($unit),
            'priceLater' => $unit->got === 'bought' && $unit->asset->isActive() && Access::allows('agri.livestock.money.create') && ! $this->bought($unit),
        ]);
    }

    public function edit(string $cow): View
    {
        $unit = Cows::find($this->business(), $cow);

        return view('dairy_cows::dairy_cows.edit', $this->pickers($unit) + ['cow' => $unit, 'today' => LivestockSettings::today()]);
    }

    public function update(DairyCowRequest $request, string $cow): RedirectResponse
    {
        return $this->doing(function () use ($request, $cow) {
            $unit = Cows::find($this->business(), $cow);

            return $this->to(Cows::change($unit, $request->details($unit), (string) $request->user()->getKey()), __('dairy_cows.done.changed'));
        });
    }

    /** One press: the milk stops, or she gives milk again; the day may be changed. */
    public function milk(Request $request, string $cow): RedirectResponse
    {
        $unit = Cows::find($this->business(), $cow);
        is_string($request->input('since')) && $request->merge(['since' => trim((string) BanglaInput::digits($request->input('since')))]);
        $v = $request->validate(['to' => ['required', 'string', 'in:milking,dry'], 'since' => ['nullable', ...\App\Support\FieldRules::businessDate()]], [], ['since' => __('dairy_milk.day')]);

        return $this->doing(function () use ($unit, $v, $request) {
            abort_unless($unit->asset->isActive(), 404);
            $v['to'] === 'dry' ? Cows::dry($unit, $v['since'] ?? null, (string) $request->user()->getKey()) : Cows::inMilk($unit, $v['since'] ?? null, (string) $request->user()->getKey());

            return $this->to($unit, __('dairy_cows.done.state'));
        });
    }

    /** Added by mistake, with nothing else written. A calf also puts its mother back as she was. */
    public function remove(ReasonRequest $request, string $cow): RedirectResponse
    {
        return $this->doing(function () use ($request, $cow) {
            $unit = Cows::find($this->business(), $cow);
            $this->takeBack($unit, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.dairy_cows.index')->with('success', __('dairy_cows.done.removed', ['name' => $unit->asset->name]));
        });
    }

    public function paper(Request $request): Response
    {
        return CowList::file($this->business(), $request->user(), $this->group($request), false);
    }

    public function export(Request $request): Response
    {
        abort_unless(Access::allows('core.report.report.export'), 403);

        return CowList::file($this->business(), $request->user(), $this->group($request), true);
    }

    /** One page of a cow, to hang up or to show the vet or a buyer. */
    public function card(string $cow): View
    {
        $facts = $this->facts($cow);

        return view('dairy_cows::print.card', $facts + ['layout' => CowList::layout($this->business()), 'title' => __('dairy_cows.paper.cow'), 'docNumber' => $facts['cow']->asset->code, 'docDate' => Display::date(CarbonImmutable::now('Asia/Dhaka')),
            'records' => $facts['cow']->records()->standing()->whereIn('kind', ['treatment', 'vaccine', 'worming', 'breeding', 'birth', 'weight'])->limit(18)->get()]);
    }

    public function settings(): View
    {
        return view('dairy_cows::settings', ['set' => DairySettings::of($this->business()), 'range' => DairySettings::RANGE]);
    }

    public function saveSettings(DairySettingsRequest $request): RedirectResponse
    {
        $b = $this->business();
        $old = DairySettings::of($b);
        DairySettings::save($b, $request->details());
        Cows::flush();
        $changes = Audit::compare($old, DairySettings::of($b));
        $changes === [] || Audit::record('agri.livestock.unit.settings', $b, summary: (string) __('dairy_cows.audit.settings', [], 'bn'), changes: $changes, business: $b);

        return redirect()->route('panel.dairy_cows.settings')->with('success', __('dairy_cows.settings.saved'));
    }

    // ------------------------------------------------------------------ steps

    /** @return array<string, mixed> of one cow, for her page and her paper */
    private function facts(string $id): array
    {
        $b = $this->business();
        $cow = Cows::find($b, $id)->load(['mother.asset', 'children.asset', 'children.dairy']);
        $key = (string) $cow->getKey();
        $today = LivestockSettings::today();
        $yesterday = CarbonImmutable::parse($today)->subDay()->toDateString();
        $days = MilkFigures::days($b, [$key], $yesterday, $today)[$key] ?? [];

        return ['cow' => $cow, 'group' => Cows::group($cow), 'calvings' => Cows::calvings([$key])[$key], 'milkToday' => MilkFigures::sum($days[$today] ?? null), 'milkYesterday' => MilkFigures::sum($days[$yesterday] ?? null), 'inMilk' => Cows::daysInMilk($cow),
            'waiting' => Records::waiting($cow), 'months' => MilkFigures::months($key, 12), 'breeding' => Breeding::state($cow)];
    }

    /**
     * A calf of the short form. Born just now, it is a calving on the page of
     * breeding too; a twin of the same day and a calf of long ago are only
     * put on the list.
     *
     * @param  array<string, mixed>  $data
     */
    private function born(LivestockUnit $mother, array $data, string $by): LivestockUnit
    {
        $day = (string) $data['born_on'];
        $last = Breeding::latest($mother);
        $twin = $last !== null && $last->result === DairyBreeding::CALVED && $last->result_on?->toDateString() === $day;
        $again = LivestockUnit::query()->where('mother_unit_id', $mother->getKey())->where('form_key', \Ramsey\Uuid\Uuid::uuid5((string) $data['form_key'], 'calf-0')->toString())->first();

        // One that was taken back since is not this one.
        if ($again?->asset->isActive()) {
            return $again->load(['asset', 'dairy']);
        }
        if (! $data['milk'] || $twin || $day < $mother->got_on->toDateString()) {
            return Cows::calf($mother, $data, $by);
        }

        return DB::transaction(function () use ($mother, $data, $day, $by) {
            $round = Breeding::calve($mother, ['form_key' => $data['form_key'], 'on' => $day, 'calves' => [['alive' => true] + array_intersect_key($data, array_flip(['sex', 'name', 'tag', 'colour', 'birth_kg']))]], $by);
            $calf = Cows::find($this->business(), (string) $round->calves[0]);

            // What the page of breeding does not ask.
            Cows::change($calf, ['name' => $calf->asset->name, 'notes' => $data['notes'] ?? null, 'breed' => ($data['breed'] ?? null) ?: $calf->breed, 'born_on' => $day, 'father' => ($data['father'] ?? null) ?: $calf->dairy->father] + $calf->only(['tag', 'sex', 'colour', 'mother_unit_id']), $by);
            Units::cover($calf, $data['photo_path'] ?? null);

            return $calf;
        });
    }

    /** Added by mistake: a calving goes back with its calf, so that the page of breeding stands as before. @throws DairyException from_breeding */
    private function takeBack(LivestockUnit $unit, string $reason, string $by): void
    {
        $round = $unit->mother_unit_id === null ? null : DairyBreeding::query()->where('livestock_unit_id', $unit->mother_unit_id)->whereJsonContains('calves', (string) $unit->getKey())->first();

        if ($round === null) {
            Cows::undoCalf($unit, $reason, $by);

            return;
        }

        $last = Breeding::latest($unit->mother);

        if ($last?->is($round) !== true || $last->lastStep() !== 'calve' || count($round->calves) !== 1) {
            throw new DairyException('from_breeding', [], 'reason');
        }

        Breeding::undo($unit->mother->load('asset'), $reason, $by);
    }

    private function bought(LivestockUnit $cow): bool
    {
        return LivestockTrade::query()->standing()->where('kind', LivestockTrade::BUY)->where('livestock_unit_id', $cow->getKey())->exists();
    }

    private function to(LivestockUnit $cow, string $words): RedirectResponse
    {
        $same = $cow->asset->isActive() ? Cows::sameTag($this->business(), $cow->tag, (string) $cow->getKey()) : null;
        $back = redirect()->route('panel.dairy_cows.show', $cow)->with('success', $words);

        return $same === null ? $back : $back->with('warning', __('dairy_cows.same_tag', ['name' => $same->asset->name]));
    }

    private function group(Request $request): ?string
    {
        $group = $request->query('group');

        return is_string($group) && in_array($group, Cows::GROUPS, true) ? $group : null;
    }

    /** @return array<string, string> cows, heifers and whoever is the mother now */
    private function mothers(?LivestockUnit $of): array
    {
        $all = Cows::all($this->business())->filter(fn (LivestockUnit $u) => $u->sex !== 'male' && ! in_array(Cows::group($u), ['calf', 'other'], true) && (string) $u->getKey() !== (string) $of?->getKey());

        if ($of?->mother_unit_id !== null && ! $all->contains(fn (LivestockUnit $u) => (string) $u->getKey() === $of->mother_unit_id)) {
            $all->push($of->mother->load('asset'));
        }

        return $all->mapWithKeys(fn (LivestockUnit $u) => [(string) $u->getKey() => $u->asset->name.($u->tag && $u->tag !== $u->asset->name ? ' · '.$u->tag : '')])->all();
    }

    /** @return array<string, mixed> */
    private function pickers(?LivestockUnit $cow): array
    {
        return ['mothers' => $this->mothers($cow), 'kinds' => collect((array) DairySettings::get('kinds'))->mapWithKeys(fn (string $k) => [$k => (string) __('dairy_cows.kinds.'.$k)])->all()];
    }

    private function business(): Business
    {
        return CurrentBusiness::get();
    }
}
