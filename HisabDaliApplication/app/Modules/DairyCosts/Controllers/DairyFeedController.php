<?php

namespace App\Modules\DairyCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\CarePlans\Controllers\CareRefuses;
use App\Modules\DairyCosts\Models\DairyFeeding;
use App\Modules\DairyCosts\Requests\FeedRequest;
use App\Modules\DairyCosts\Support\DairyCostSettings;
use App\Modules\DairyCosts\Support\Feedings;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Requests\ReasonRequest;
use App\Modules\Livestock\Requests\RecordRequest;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Ramsey\Uuid\Uuid;

/** M58.04 Today's feed of the cows: writing it, the same as the day before, and taking it back. Added by hand (batch 35); the feed page of a fattening farm (FatCosts) stands on it with its own routes, words and pages (batch 36). */
class DairyFeedController extends Controller
{
    use CareRefuses;

    /** Names of the routes, folder of the views and lang words of the page. */
    protected const PAGE = 'panel.dairy_feed';

    protected const VIEWS = 'dairy_costs::feed';

    protected const WORDS = 'dairy_costs.feed';

    public function index(Request $request): View
    {
        $business = $this->business();
        $today = DairyCostSettings::today();
        $day = $this->day($request, $today);
        $before = CarbonImmutable::parse($day)->subDay()->toDateString();
        $from = CarbonImmutable::parse($day)->subDays((int) DairyCostSettings::get('last_days') - 1)->toDateString();
        $all = Feedings::between($business, $from, $day);
        $mine = fn (string $on): Collection => $all->filter(fn (DairyFeeding $f) => $f->done_on->toDateString() === $on)->values();
        $cows = Cows::all($business);
        $may = Access::allows('agri.livestock.record.create');

        return view(static::VIEWS.'.index', [
            'day' => $day, 'today' => $today, 'before' => $before, 'least' => CarbonImmutable::parse($today)->subDays((int) DairyCostSettings::get('back_days'))->toDateString(), 'given' => $mine($day), 'yesterday' => $may ? $mine($before)->filter(fn (DairyFeeding $f) => in_array($f->source, RecordRequest::sources(), true))->values() : collect(),
            'alone' => Feedings::alone($business, $day), 'days' => $all->groupBy(fn (DairyFeeding $f) => $f->done_on->toDateString())->sortKeysDesc(), 'cows' => $cows, 'milking' => $cows->filter(fn ($u) => Cows::group($u) === 'milking')->count(),
            'seesMoney' => Access::allows('agri.livestock.profit.view'), 'mayWrite' => $may, 'formKey' => (string) Str::uuid(), 'repeatKey' => (string) Str::uuid(), 'names' => $may ? Feedings::names($business) : [],
        ] + ($may ? $this->costOptions($business) : []) + $this->more($business, $cows));
    }

    public function store(FeedRequest $request): RedirectResponse
    {
        return $this->kept($request);
    }

    /** What was given the day before, one of it or all, once more. */
    public function repeat(Request $request): RedirectResponse
    {
        $today = DairyCostSettings::today();
        $v = $request->validate(['form_key' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today, 'after_or_equal:'.CarbonImmutable::parse($today)->subDays((int) DairyCostSettings::get('back_days'))->toDateString()], 'feedings' => ['required', 'array', 'max:50'], 'feedings.*' => ['uuid']]);
        $rows = DairyFeeding::query()->whereIn('id', $v['feedings'])->whereHas('records')->orderBy('created_at')->get();
        abort_if($rows->isEmpty(), 404);
        // Money and stock need the same rights as on the form.
        abort_unless($rows->every(fn (DairyFeeding $f) => in_array($f->source, RecordRequest::sources(), true)), 403);

        return $this->doing(function () use ($request, $v, $rows) {
            DB::transaction(fn () => $rows->each(fn (DairyFeeding $f) => $this->again($this->business(), $f, $v['day'], Uuid::uuid5($v['form_key'], (string) $f->getKey())->toString(), (string) $request->user()->getKey())));

            return redirect()->route(static::PAGE.'.index', ['day' => $v['day']])->with('success', __(static::WORDS.'.repeated'));
        });
    }

    public function show(DairyFeeding $feeding): View
    {
        $feeding->load(['records.unitRow.asset', 'creator:id,name']);
        abort_if($feeding->records->isEmpty(), 404);

        return view(static::VIEWS.'.show', ['feeding' => $feeding, 'seesMoney' => Access::allows('agri.livestock.profit.view'), 'mayUndo' => $this->mayTakeBack($feeding->records->first()), 'least' => ReasonRequest::least($feeding->records->first())]);
    }

    public function undo(Request $request, DairyFeeding $feeding): RedirectResponse
    {
        $record = $feeding->records()->first();
        abort_unless($record !== null, 404);
        abort_unless($this->mayTakeBack($record), 403);
        $request->merge(['reason' => BanglaInput::text($request->input('reason'))]);
        $v = $request->validate(['reason' => ['required', 'string', 'min:'.ReasonRequest::least($record), 'max:200']], [], ['reason' => __('livestock.fields.reason')]);

        return $this->takeBack($record, $v['reason'], (string) $request->user()->getKey(), fn () => redirect()->route(static::PAGE.'.index', ['day' => $feeding->done_on->toDateString()])->with('success', __(static::WORDS.'.undone')));
    }

    /** Write what the form says. */
    protected function kept(FeedRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $feeding = $this->write($this->business(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route(static::PAGE.'.index', ['day' => $feeding->done_on->toDateString()])->with('success', __(static::WORDS.'.saved', ['n' => Display::number($feeding->records()->count())]));
        });
    }

    /** @param array<string, mixed> $data */
    protected function write(Business $business, array $data, string $userId): DairyFeeding
    {
        return Feedings::write($business, $data, $userId);
    }

    protected function again(Business $business, DairyFeeding $first, string $day, string $formKey, string $userId): DairyFeeding
    {
        return Feedings::repeat($business, $first, $day, $formKey, $userId);
    }

    /** What the page of another farm needs besides. @param Collection<int, LivestockUnit> $cows @return array<string, mixed> */
    protected function more(Business $business, Collection $cows): array
    {
        return [];
    }

    private function day(Request $request, string $today): string
    {
        $day = is_string($request->query('day')) ? (string) BanglaInput::digits($request->query('day')) : '';
        $least = CarbonImmutable::parse($today)->subDays((int) DairyCostSettings::get('back_days'))->toDateString();

        return preg_match('/^\d{4}-\d\d-\d\d$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) && $day <= $today && $day >= $least ? $day : $today;
    }
}
