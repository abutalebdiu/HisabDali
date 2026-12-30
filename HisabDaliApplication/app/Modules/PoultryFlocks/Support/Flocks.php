<?php

namespace App\Modules\PoultryFlocks\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\CarePlans\Support\CarePlans;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\Units;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Models\LivestockTradeLine;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\PoultryFlocks\Models\PoultryFlock;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M57.01 The batches of a poultry farm: a simple front on the records of
 * animals (M30.02), and the only writer of poultry_flocks. The shed is a
 * LivestockUnit (group), the flock a LivestockBatch; heads, days, money and
 * eggs stay where they are.
 *
 *  - start() does in one step what M30 does in three: the shed, the batch
 *    with its heads, and the buying (the heads are in already: "counted").
 *  - A batch begun on the pages of M30 is a flock here too; its row of
 *    poultry_flocks comes when he says what it is kept for.
 *  - Lock order: the business (one form after the other), then the unit.
 *
 * Added by hand (batch 35).
 */
final class Flocks
{
    /** Flocks that run, with unit.asset, operation and flock; oldest first. @return Collection<int, LivestockBatch> */
    public static function running(Business $business): Collection
    {
        return self::query($business)->running()->get()->sortBy(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString().$b->created_at.$b->getKey())->values();
    }

    /** All flocks, the newest first; without $finished only those that run. @return Collection<int, LivestockBatch> */
    public static function all(Business $business, bool $finished = true): Collection
    {
        return self::query($business)->when(! $finished, fn ($q) => $q->running())->get()->sortByDesc(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString().$b->created_at.$b->getKey())->values();
    }

    /** One flock of this business, or 404. */
    public static function find(Business $business, string $batchId): LivestockBatch
    {
        Str::isUuid($batchId) || abort(404);

        return self::query($business)->whereKey($batchId)->first() ?? abort(404);
    }

    /** Days of life on a day: 1 on the day a day-old chick came. Null when the age is not known. */
    public static function age(LivestockBatch $batch, ?string $day = null): ?int
    {
        return $batch->ageOn($day ?? PoultrySettings::today());
    }

    /** broiler, layer, sonali, duck, breeder or other. */
    public static function use(LivestockBatch $batch): string
    {
        return $batch->flock?->use ?? ($batch->unit->kind === 'duck' ? 'duck' : 'other');
    }

    /** Running flocks that may lay eggs. @return Collection<int, LivestockBatch> */
    public static function layers(Business $business): Collection
    {
        return self::running($business)->filter(fn (LivestockBatch $b) => in_array(self::use($b), (array) PoultrySettings::get('layers'), true))->values();
    }

    /** "১ নং শেড: ব্রয়লার ডিসেম্বর". */
    public static function name(LivestockBatch $batch): string
    {
        return $batch->unit->asset->name.': '.$batch->operation->title;
    }

    /** Sheds of the farm. @return Collection<int, LivestockUnit> */
    public static function sheds(Business $business): Collection
    {
        return LivestockUnit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form', LivestockUnit::GROUP)->whereIn('kind', (array) PoultrySettings::get('kinds'))
            ->whereHas('asset', fn ($q) => $q->withoutGlobalScope('business')->where('status', Asset::ACTIVE))->with('asset')->get()->sortBy(fn (LivestockUnit $u) => $u->asset->name)->values();
    }

    /**
     * A new flock, or one that is there already when he begins.
     *
     * $data: form_key, unit_id (a shed) or shed (name of a new one), starts_on,
     * use, title, breed, age_days (of life on starts_on: 1 for a day-old
     * chick), source, was_there, plan_id, target_days, room, litter, note;
     * of a new one: bought, free, dead (in the box), amount_paisa, pay
     * (now|part|due), paid_paisa, payment_account_id, party_id or party_name,
     * transport_paisa; of one that was there: heads, before_paisa.
     * Sent twice it is one flock.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PoultryException and those of Livestock, LivestockBooks and Vouchers
     */
    public static function start(Business $business, array $data, ?string $userId): LivestockBatch
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            DB::table('businesses')->where('id', $business->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $again = LivestockBatch::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return self::find($business, (string) $again->getKey());
            }

            $there = (bool) ($data['was_there'] ?? false);
            $paid = $there ? 0 : (int) ($data['bought'] ?? 0);
            $free = $there ? 0 : (int) ($data['free'] ?? 0);
            $dead = $there ? 0 : (int) ($data['dead'] ?? 0);
            $heads = $there ? (int) ($data['heads'] ?? 0) : $paid + $free;
            $amount = $there ? 0 : (int) ($data['amount_paisa'] ?? 0);

            if ($heads < 1) {
                throw new PoultryException('heads', [], $there ? 'heads' : 'bought');
            }
            if ($dead > $heads) {
                throw new PoultryException('dead_more', ['n' => Display::number($heads)], 'dead');
            }
            if ($amount > 0 && $paid < 1) {
                throw new PoultryException('price_of', [], 'bought');
            }
            if (! $there && $amount < 1 && (int) ($data['transport_paisa'] ?? 0) + (int) ($data['paid_paisa'] ?? 0) > 0) {
                // The carriage goes into the books with the price; without one it would be lost without a word.
                throw new PoultryException('price_first', [], 'amount');
            }

            $title = trim((string) ($data['title'] ?? '')) ?: self::title((string) $data['use'], (string) $data['starts_on']);
            $source = trim((string) ($data['source'] ?? '')) ?: trim((string) ($data['party_name'] ?? ''));
            $batch = Batches::open(self::shed($business, $data, $userId), [
                'form_key' => $data['form_key'], 'title' => $title, 'starts_on' => $data['starts_on'], 'breed' => $data['breed'] ?? null, 'age_days' => $data['age_days'] ?? null, 'source' => $source ?: null,
                'why' => $there ? 'had' : 'bought', 'rows' => [['heads' => $heads]],
            ], $userId);

            // Before the money: the price is of what he paid for, whether they lived or not.
            if ($amount > 0) {
                Trades::write($business, $batch, array_intersect_key($data, array_flip(['party_id', 'party_name', 'pay', 'paid_paisa', 'payment_account_id', 'transport_paisa'])) + [
                    'form_key' => $data['form_key'], 'kind' => LivestockTrade::BUY, 'what' => LivestockTradeLine::HEADS, 'done_on' => $data['starts_on'], 'counted' => true, 'lines' => [['heads' => $paid, 'amount_paisa' => $amount]],
                ], $userId);
            }
            if ($dead > 0) {
                Records::write($batch->unit, $batch, 'death', ['form_key' => (string) Str::uuid(), 'done_on' => $data['starts_on'], 'heads' => $dead, 'cause' => (string) __('poultry_flocks.dead_arrival', [], 'bn')], $userId);
            }

            (new PoultryFlock)->forceFill(self::own($data) + [
                'business_id' => $business->getKey(), 'livestock_batch_id' => $batch->getKey(), 'bought' => $there ? null : $paid, 'free' => $free ?: null, 'dead_arrival' => $dead ?: null,
                'was_there' => $there, 'before_paisa' => $there ? (((int) ($data['before_paisa'] ?? 0)) ?: null) : null, 'created_by' => $userId,
            ])->save();
            $batch = self::find($business, (string) $batch->getKey());

            if (($data['plan_id'] ?? '') !== 'none') {
                CarePlans::start($batch, ($data['plan_id'] ?? null) ?: null, $userId);
            }

            return $batch;
        });
    }

    /** Name and facts; heads, days and money have their own steps. @param array<string, mixed> $data title, use, breed, age_days, source, target_days, room, litter, note, before_paisa */
    public static function update(LivestockBatch $batch, array $data, ?string $userId): void
    {
        DB::transaction(function () use ($batch, $data, $userId) {
            Heads::lock($batch->unit);
            Batches::update($batch, ['title' => $data['title'], 'breed' => $data['breed'] ?? null, 'age_days' => $data['age_days'] ?? null, 'source' => $data['source'] ?? null]);
            $row = PoultryFlock::query()->withoutGlobalScope('business')->where('livestock_batch_id', $batch->getKey())->first() ?? (new PoultryFlock)->forceFill(['business_id' => $batch->business_id, 'livestock_batch_id' => $batch->getKey(), 'created_by' => $userId]);
            $before = array_key_exists('before_paisa', $data) && ($row->was_there || ! $row->exists) ? ['before_paisa' => ((int) $data['before_paisa']) ?: null] : [];
            $row->forceFill(self::own($data) + $before)->save();
            $changes = Audit::diff($row);
            $changes === [] || Audit::record('agri.livestock.unit.flock_updated', $row, summary: (string) __('poultry_flocks.audit.updated', ['who' => $batch->label()], 'bn'), changes: $changes, business: (string) $batch->business_id);
            $batch->setRelation('flock', $row);
        });
    }

    /**
     * The flock is over: what is still alive is said away here (eaten at home,
     * given, dead); the rest needs a reason. Birds that were sold are written
     * as a sale before.
     *
     * @param  array{home?: int, given?: int, dead?: int, left_reason?: ?string}  $left
     *
     * @throws PoultryException left_more, and those of Livestock
     */
    public static function finish(Business $business, LivestockBatch $batch, string $on, array $left, ?string $userId): void
    {
        DB::transaction(function () use ($business, $batch, $on, $left, $userId) {
            Heads::lock($batch->unit);
            Heads::checkDay($batch->unit, $batch, $on);
            $said = ['home' => (int) ($left['home'] ?? 0), 'given' => (int) ($left['given'] ?? 0), 'dead' => (int) ($left['dead'] ?? 0)];
            $alive = Heads::of($batch)->alive;

            if (array_sum($said) > $alive) {
                throw new PoultryException('left_more', ['n' => Display::number($alive)], 'home');
            }
            foreach (['home' => LivestockTrade::HOME, 'given' => LivestockTrade::GIVE] as $key => $kind) {
                $said[$key] < 1 || Trades::write($business, $batch, ['form_key' => (string) Str::uuid(), 'kind' => $kind, 'what' => LivestockTradeLine::HEADS, 'done_on' => $on, 'lines' => [['heads' => $said[$key]]], 'note' => (string) __('poultry_flocks.finish.note', [], 'bn'),
                    // Eaten or given on the last day although a medicine still waits: he has read the warning on the page.
                    'wait_ok' => (bool) ($left['wait_ok'] ?? false), 'wait_reason' => $left['wait_reason'] ?? null], $userId);
            }

            $said['dead'] < 1 || Records::write($batch->unit, $batch, 'death', ['form_key' => (string) Str::uuid(), 'done_on' => $on, 'heads' => $said['dead']], $userId);
            Batches::finish($batch, $on, trim((string) ($left['left_reason'] ?? '')) ?: null, $userId);
        });
    }

    /** "ব্রয়লার, ডিসেম্বর ২০২৬": the name when he gives none, in Bangla. */
    public static function title(string $use, string $day): string
    {
        $month = strtr(CarbonImmutable::parse($day)->locale('bn')->isoFormat('MMMM YYYY'), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));

        return __('poultry_flocks.uses.'.$use, [], 'bn').', '.$month;
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @return array<string, mixed> columns the form sets */
    private static function own(array $data): array
    {
        $out = ['use' => $data['use'], 'target_days' => ((int) ($data['target_days'] ?? 0)) ?: null];

        foreach (['room', 'litter', 'note'] as $field) {
            $out[$field] = trim((string) ($data[$field] ?? '')) ?: null;
        }

        return $out;
    }

    /** The chosen shed, or a new one. @param array<string, mixed> $data @throws PoultryException shed */
    private static function shed(Business $business, array $data, ?string $userId): LivestockUnit
    {
        if (filled($data['unit_id'] ?? null)) {
            return self::sheds($business)->firstWhere('id', $data['unit_id']) ?? throw new PoultryException('shed', [], 'unit_id');
        }
        if (blank($data['shed'] ?? null)) {
            throw new PoultryException('shed', [], 'shed');
        }

        return Units::create($business, ['form_key' => $data['form_key'], 'form' => LivestockUnit::GROUP, 'kind' => $data['use'] === 'duck' ? 'duck' : 'chicken', 'name' => trim((string) $data['shed']), 'got' => 'had', 'got_on' => $data['starts_on']], $userId);
    }

    private static function query(Business $business): Builder
    {
        return LivestockBatch::query()->withoutGlobalScope('business')->where('livestock_batches.business_id', $business->getKey())
            ->whereHas('unit', fn ($q) => $q->withoutGlobalScope('business')->where('form', LivestockUnit::GROUP)->whereIn('kind', (array) PoultrySettings::get('kinds')))->with(['unit.asset', 'operation', 'flock']);
    }
}
