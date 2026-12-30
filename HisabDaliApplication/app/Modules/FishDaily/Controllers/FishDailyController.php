<?php

namespace App\Modules\FishDaily\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FishDaily\Requests\DaySheetRequest;
use App\Modules\FishDaily\Requests\FeedManyRequest;
use App\Modules\FishDaily\Support\DaySheet;
use App\Modules\FishDaily\Support\FarmChoices;
use App\Modules\FishDaily\Support\Feed;
use App\Modules\FishDaily\Support\FishDailySettings;
use App\Modules\FishDaily\Support\Ponds;
use App\Modules\FishDaily\Support\Weighings;
use App\Modules\Items\Models\Item;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M85.03 "রোজকার খাবার ও কাজ": the sheet of all ponds with fish, the same feed for several ponds, and the empty sheet for the pond. Written by hand (batch 47): one page for all ponds is no list with a form. */
class FishDailyController extends Controller
{
    use FishPages;

    public function index(Request $request): View
    {
        $business = $this->business();
        $day = self::day($request->old('day', $request->query('day')));
        $most = (int) FishDailySettings::get('sheet_max');
        $all = Ponds::running($business, $day);
        $ponds = $all->take($most);
        $ids = $ponds->map(fn (LivestockBatch $b) => (string) $b->getKey())->all();
        $written = DaySheet::written($ids, $day);
        $may = ['write' => Access::allows('agri.livestock.record.create'), 'all' => Access::allows('agri.livestock.record.cancel'), 'manage' => Access::allows('agri.livestock.unit.manage')];
        $used = collect($written)->flatMap(fn (array $f) => $f['feed'])->map(fn ($r) => $r->getRelation('sheetItem'))->filter()->unique();

        return view('fish_daily::daily.index', $this->choicesFor($business, $may['write']) + [
            'ponds' => $ponds, 'cut' => $all->count() > $most ? $most : null, 'empty' => Ponds::all($business)->filter(fn (object $p) => $p->batch === null), 'day' => $day, 'today' => FishDailySettings::today(), 'first' => DaySheet::firstDay(), 'written' => $written, 'may' => $may, 'last' => self::lastFeed($ids, $day),
            'alive' => Heads::many('livestock_batch_id', $ids), 'usedItems' => $used->isEmpty() ? collect() : Item::query()->whereIn('id', $used)->pluck('name', 'id'), 'choices' => FarmChoices::of($business), 'names' => $this->names($business, ['feed']),
            'waiting' => Records::waitingMany($ponds->map(fn ($b) => (string) $b->livestock_unit_id)->all(), $day), 'me' => (string) $request->user()->getKey(),
        ]);
    }

    public function store(DaySheetRequest $request): RedirectResponse
    {
        $day = (string) $request->validated('day');

        return $this->doing(function () use ($request, $day) {
            $business = $this->business();
            $bag = $request->validated('bag_kg');
            $n = DB::transaction(fn () => tap(DaySheet::save($business, $day, ($request->validated('stock_location_id') ?? null) ?: (string) Stores::ensureDefault($business)->getKey(), $this->bag($business, $bag), $request->pondRows(), Access::allows('agri.livestock.record.cancel'), (string) $request->user()->getKey()), fn () => $this->keepBag($business, $bag)));

            return redirect()->route('panel.fish_daily.index', $day === FishDailySettings::today() ? [] : ['day' => $day])->with('success', __($n === 0 ? 'fish_daily.nothing_new' : 'fish_daily.saved'));
        });
    }

    /** The same feed for several ponds: one paper, shared by size or alike. */
    public function together(Request $request): View
    {
        $business = $this->business();
        // Also a pond whose cycle ended not long ago: feed that was forgotten (batch 48).
        $all = Ponds::all($business);
        $cycles = Ponds::endedOptions($all);
        $was = Ponds::ended((string) $business->getKey(), $all->keys()->all(), '1900-01-01')->whereIn('id', array_keys($cycles))->pluck('livestock_unit_id')->map(strval(...))->all();
        $ponds = $all->filter(fn (object $p) => $p->batch !== null || in_array($p->id, $was, true));
        $one = $request->query('pond');

        return view('fish_daily::daily.together', $this->choicesFor($business) + ['ponds' => $ponds, 'cycles' => $cycles, 'ticked' => is_string($one) && $ponds->has($one) ? [$one] : $ponds->filter(fn (object $p) => $p->batch !== null)->keys()->all(), 'bag' => FarmChoices::of($business)['bag_kg'], 'names' => $this->names($business, ['feed']), 'today' => FishDailySettings::today(), 'day' => self::day($request->query('day')), 'formKey' => (string) Str::uuid()]);
    }

    public function togetherStore(FeedManyRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = $this->business();
            $v = $request->values();
            $item = Str::isUuid($v['from'] ?? '') ? Item::query()->with(['baseUnit', 'packUnit'])->find($v['from']) : null;

            DB::transaction(function () use ($business, $v, $item, $request) {
                Ponds::write(Ponds::pick($business, $v['ponds']), 'feed', Feed::data($v, $item, $this->bag($business, $v['bag_kg'] ?? null), ($v['stock_location_id'] ?? null) ?: (string) Stores::ensureDefault($business)->getKey()) + ['form_key' => $v['form_key'], 'done_on' => $v['done_on'], 'note' => $v['note'] ?? null, 'of_cycle' => $v['of_cycle'] ?? null], (string) ($v['how'] ?? 'alike'), (string) $request->user()->getKey());
                $this->keepBag($business, $v['bag_kg'] ?? null);
            });

            return redirect()->route('panel.fish_daily.index', $v['done_on'] === FishDailySettings::today() || $v['done_on'] < DaySheet::firstDay() ? [] : ['day' => $v['done_on']])->with('success', __('fish_daily.together.done', ['n' => Display::number(count(array_unique($v['ponds'])))]));
        }, ['kind' => 'ponds', 'units' => 'ponds', 'qty' => 'feed', 'item_id' => 'from']);
    }

    /** Kilos in a bag, and the word in the evening. */
    public function choices(Request $request): RedirectResponse
    {
        $request->merge(['bag_kg' => BanglaInput::number($request->input('bag_kg'))]);
        $v = $request->validate(['bag_kg' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:1000'], 'notice' => ['nullable', 'boolean']], attributes: (array) __('fish_daily.fields'));
        FarmChoices::save($this->business(), ['bag_kg' => $v['bag_kg'] ?? null, 'notice' => (bool) ($v['notice'] ?? false)]);

        return redirect()->route('panel.fish_daily.index')->with('success', __('fish_daily.choices.saved'));
    }

    /** An empty sheet for the man at the pond: days and fields for a pencil. */
    public function blank(string $batch): View
    {
        $business = $this->business();
        $batch = Ponds::cycle($business, $batch);
        abort_unless($batch?->isRunning() === true, 404);
        $from = CarbonImmutable::parse(FishDailySettings::today());

        return view('fish_daily::print.blank', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => __('fish_daily.blank.title'), 'docNumber' => $batch->operation->code, 'docDate' => Display::date($from),
            'batch' => $batch, 'alive' => Heads::of($batch)->alive, 'weights' => Weighings::of(collect([$batch]))[(string) $batch->getKey()] ?? [], 'days' => array_map(fn (int $i) => $from->addDays($i), range(0, (int) FishDailySettings::get('blank_days') - 1))]);
    }

    /** The feed each cycle got last before this day, to start from. @param list<string> $ids @return array<string, LivestockRecord> */
    private static function lastFeed(array $ids, string $day): array
    {
        return LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereIn('livestock_batch_id', $ids)->where('kind', 'feed')->where('done_on', '<', $day)->selectRaw('distinct on (livestock_batch_id) livestock_records.*')->orderBy('livestock_batch_id')->orderByDesc('done_on')->orderByDesc('created_at')->get()->keyBy(fn (LivestockRecord $r) => (string) $r->livestock_batch_id)->all();
    }

    /** A day this sheet can take; anything else is today. */
    private static function day(mixed $asked): string
    {
        $day = is_string($asked) ? trim((string) BanglaInput::digits($asked)) : '';

        return preg_match('/^\d{4}-\d\d-\d\d$/D', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) && $day >= DaySheet::firstDay() && $day <= FishDailySettings::today() ? $day : FishDailySettings::today();
    }
}
