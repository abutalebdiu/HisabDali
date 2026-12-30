<?php

namespace App\Modules\DairyCows\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\CarePlans\Support\CarePlans;
use App\Modules\DairyCows\Models\DairyCow;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Units;
use App\Modules\LivestockBooks\Support\Trades;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M58.01 The cows, heifers, calves and bulls of a dairy farm: a simple front
 * on the animals of M30.02 with a row of its own (dairy_cows) for what only a
 * dairy farm asks. The only writer of dairy_cows. An animal without a row
 * (made on another page) counts too: its group then comes from sex and age.
 *
 * For other pages: all(), milking(), find(), group(); calf() at a birth and
 * undoCalf() when it was written wrongly; inMilk() after a calving without a
 * living calf; dry() when the milk stops. Lock order: the business (new
 * animals), then the unit. Added by hand (batch 35).
 */
final class Cows
{
    public const GROUPS = ['milking', 'dry', 'heifer', 'calf', 'bull', 'other'];

    /** Groups a person may say himself for a female and a male. */
    public const FEMALE = ['milking', 'dry', 'heifer', 'calf'];

    public const MALE = ['bull', 'calf'];

    /** @var array<string, int> business id => months of a calf, so that a list asks once */
    private static array $months = [];

    /**
     * Cows, heifers, calves and bulls by name, with asset and dairy.
     *
     * @return Collection<int, LivestockUnit> keyed 0..n
     */
    public static function all(Business $b, bool $gone = false): Collection
    {
        return self::query($b)->when($gone, fn ($q) => $q->where('assets.status', '!=', Asset::ACTIVE)->orderByDesc('assets.status_on'), fn ($q) => $q->where('assets.status', Asset::ACTIVE))
            ->orderBy('assets.name')->orderBy('livestock_units.id')->limit((int) DairySettings::get('cows_max'))->get();
    }

    /** Those in milk now, in the order of all(). @return Collection<int, LivestockUnit> */
    public static function milking(Business $b): Collection
    {
        return self::all($b)->filter(fn (LivestockUnit $u) => self::group($u) === 'milking')->values();
    }

    /** One of this farm, or 404. */
    public static function find(Business $b, string $unitId): LivestockUnit
    {
        abort_unless(Str::isUuid($unitId), 404);

        return self::query($b)->where('livestock_units.id', $unitId)->first() ?? abort(404);
    }

    /**
     * In milk and dry are said (or follow from a calving); the rest comes from
     * sex and age unless the farmer chose another word.
     *
     * @return 'milking'|'dry'|'heifer'|'calf'|'bull'|'other'
     */
    public static function group(LivestockUnit $u): string
    {
        $said = $u->dairy?->stage;

        if ($said !== null) {
            return $said;
        }
        if (! in_array($u->kind, (array) DairySettings::get('kinds'), true)) {
            return 'other';
        }

        $young = $u->born_on !== null && $u->born_on->toDateString() > CarbonImmutable::parse(LivestockSettings::today())->subMonthsNoOverflow(self::months((string) $u->business_id))->toDateString();

        return match (true) {
            $young => 'calf',
            $u->sex === 'male' => 'bull',
            $u->sex === 'female' => ($u->dairy?->calvings_before ?? 0) > 0 ? 'dry' : 'heifer',
            default => 'other',
        };
    }

    public static function groupName(LivestockUnit $u): string
    {
        return (string) __('dairy_cows.groups.'.self::group($u));
    }

    /**
     * A new animal of the farm. $data as Units::create() takes it (form and
     * kind have starting values), and: stage, in_milk_since, dry_since,
     * calvings_before, father, birth_kg, plan_id (as CarePlans::start()). With $buy (as Trades::write(): pay,
     * amount_paisa, party_id or party_name, paid_paisa, payment_account_id,
     * transport_paisa) the purchase is written with it.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $buy
     *
     * @throws DairyException stage, milk_day; and those of Livestock and LivestockBooks
     */
    public static function add(Business $b, array $data, ?array $buy, ?string $userId): LivestockUnit
    {
        return DB::transaction(function () use ($b, $data, $buy, $userId) {
            $data = ['form' => LivestockUnit::ANIMAL, 'kind' => 'cow'] + $data;
            DB::table('businesses')->where('id', $b->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $unit = Units::create($b, $data, $userId);

            if ($unit->dairy()->exists()) {
                return $unit->load(['asset', 'dairy']);
            }

            self::write($unit, $data, $userId);

            // Only where the form asked: an empty one is the usual plan of the farm.
            array_key_exists('plan_id', $data) && CarePlans::start($unit->load(['asset', 'dairy']), ($data['plan_id'] ?? null) ?: null, $userId);

            if ($buy !== null) {
                Trades::write($b, $unit, ['form_key' => $data['form_key'], 'kind' => 'buy', 'what' => 'heads', 'done_on' => $data['got_on'], 'lines' => [['amount_paisa' => (int) $buy['amount_paisa']]]] + $buy, $userId);
            }

            return $unit->load(['asset', 'dairy']);
        });
    }

    /**
     * Facts of the animal and of the dairy row.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws DairyException stage, milk_day; and those of Livestock
     */
    public static function change(LivestockUnit $unit, array $data, ?string $userId): LivestockUnit
    {
        return DB::transaction(function () use ($unit, $data, $userId) {
            $row = Units::update($unit, $data);
            self::write($row, $data, $userId);

            return $row->load(['asset', 'dairy']);
        });
    }

    /**
     * A calf born here: the animal, its mother, and the mother is in milk
     * again from that day (a heifer so becomes a cow). For the page of
     * breeding, inside its transaction, and for the small form of a calf.
     *
     * $data: form_key, born_on, sex (female|male), name, tag, breed, colour,
     * kind, birth_kg, father, notes, photo_path; milk false: the mother's
     * state stays as it is (a calf that was born long ago).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws LivestockException
     */
    public static function calf(LivestockUnit $mother, array $data, ?string $userId): LivestockUnit
    {
        return DB::transaction(function () use ($mother, $data, $userId) {
            $b = Business::query()->findOrFail($mother->business_id);
            DB::table('businesses')->where('id', $b->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $mother = Heads::lock($mother)->load(['asset', 'dairy']);
            $calf = Units::create($b, [
                'form_key' => $data['form_key'], 'form' => LivestockUnit::ANIMAL, 'kind' => $data['kind'] ?? $mother->kind, 'name' => filled($data['name'] ?? null) ? $data['name'] : (filled($data['tag'] ?? null) ? $data['tag'] : self::calfName($mother)),
                'tag' => $data['tag'] ?? null, 'sex' => $data['sex'] ?? null, 'breed' => ($data['breed'] ?? null) ?: $mother->breed, 'colour' => $data['colour'] ?? null, 'born_on' => $data['born_on'], 'born_about' => false,
                'mother_unit_id' => (string) $mother->getKey(), 'got' => 'born', 'got_on' => $data['born_on'], 'notes' => $data['notes'] ?? null, 'photo_path' => $data['photo_path'] ?? null,
            ], $userId);

            if ($calf->dairy()->exists()) {
                return $calf->load(['asset', 'dairy']);
            }

            $milk = ($data['milk'] ?? true) && Heads::of($mother)->alive > 0;
            self::write($calf, ['father' => $data['father'] ?? null, 'birth_kg' => $data['birth_kg'] ?? null], $userId, $milk ? self::state($mother) : null);
            $milk && self::inMilk($mother, (string) $data['born_on'], $userId);
            // The vaccine plan the farm uses for calves, when it has set one.
            CarePlans::start($calf->load(['asset', 'dairy']), null, $userId);

            return $calf->load(['asset', 'dairy']);
        });
    }

    /**
     * The calf was written wrongly: it goes out of the lists and its mother
     * stands as before. Of twins the later one first. Only while nothing else
     * was written for the calf.
     *
     * @throws LivestockException has_records, from_books
     */
    public static function undoCalf(LivestockUnit $calf, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($calf, $reason, $userId) {
            $row = DairyCow::query()->withoutGlobalScope('business')->where('livestock_unit_id', $calf->getKey())->first();
            Units::remove($calf, $reason, $userId);

            if ($row?->mother_before === null || $calf->mother_unit_id === null) {
                return;
            }

            $mother = LivestockUnit::query()->withoutGlobalScope('business')->findOrFail($calf->mother_unit_id);
            self::restore($mother, $row->mother_before, $userId);
            $row->forceFill(['mother_before' => null])->save();
        });
    }

    /** How she stands now, for restore(): stage, in_milk_since, dry_since. @return array{stage: ?string, in_milk_since: ?string, dry_since: ?string} */
    public static function state(LivestockUnit $cow): array
    {
        $row = DairyCow::query()->withoutGlobalScope('business')->where('livestock_unit_id', $cow->getKey())->first();

        return ['stage' => $row?->stage, 'in_milk_since' => $row?->in_milk_since?->toDateString(), 'dry_since' => $row?->dry_since?->toDateString()];
    }

    /** Put her back as state() had said. @param array{stage: ?string, in_milk_since: ?string, dry_since: ?string} $state */
    public static function restore(LivestockUnit $cow, array $state, ?string $userId): void
    {
        self::set($cow, array_intersect_key($state, ['stage' => 1, 'in_milk_since' => 1, 'dry_since' => 1]), $userId);
    }

    /** She gives milk from this day (she calved, or she was marked dry by mistake). A null day: nobody knows since when. */
    public static function inMilk(LivestockUnit $cow, ?string $since, ?string $userId): void
    {
        self::female($cow);
        self::set($cow, ['stage' => 'milking', 'in_milk_since' => $since, 'dry_since' => null], $userId);
    }

    /** The milk is stopped from this day. */
    public static function dry(LivestockUnit $cow, ?string $on, ?string $userId): void
    {
        self::female($cow);
        self::set($cow, ['stage' => 'dry', 'dry_since' => $on], $userId);
    }

    /** Days she is in milk on a day, or null when it is not known. */
    public static function daysInMilk(LivestockUnit $cow, ?string $day = null): ?int
    {
        $since = $cow->dairy?->in_milk_since;

        if ($since === null || self::group($cow) !== 'milking') {
            return null;
        }

        return max(0, (int) $since->startOfDay()->diffInDays(CarbonImmutable::parse($day ?? LivestockSettings::today()))) + 1;
    }

    /** Calvings: those before HisabDali and the births written here. @param list<string> $ids @return array<string, int> by unit id */
    public static function calvings(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $before = DB::table('dairy_cows')->whereIn('livestock_unit_id', $ids)->pluck('calvings_before', 'livestock_unit_id');
        // A birth of the engine and the calves that were added without one, each day once (twins are one calving).
        $days = DB::table('livestock_records')->whereIn('livestock_unit_id', $ids)->whereNull('cancelled_at')->where('kind', 'birth')->selectRaw('livestock_unit_id as id, done_on as day')
            ->union(DB::table('livestock_units as c')->join('dairy_cows as d', 'd.livestock_unit_id', '=', 'c.id')->whereIn('c.mother_unit_id', $ids)->whereNotNull('d.mother_before')->selectRaw('c.mother_unit_id as id, c.born_on as day'))->get();
        $out = [];

        foreach ($ids as $id) {
            $out[$id] = (int) ($before[$id] ?? 0) + $days->where('id', $id)->pluck('day')->unique()->count();
        }

        return $out;
    }

    /** Others of the farm that are here and carry this tag. */
    public static function sameTag(Business $b, ?string $tag, ?string $exceptId = null): ?LivestockUnit
    {
        $tag = trim((string) $tag);

        return $tag === '' ? null : self::query($b)->where('assets.status', Asset::ACTIVE)->whereRaw('lower(livestock_units.tag) = ?', [mb_strtolower($tag)])->when($exceptId, fn ($q) => $q->where('livestock_units.id', '!=', $exceptId))->first();
    }

    /** Settings were changed: ask again. */
    public static function flush(): void
    {
        self::$months = [];
    }

    // ------------------------------------------------------------------ steps

    /** @return \Illuminate\Database\Eloquent\Builder<LivestockUnit> */
    private static function query(Business $b): \Illuminate\Database\Eloquent\Builder
    {
        return LivestockUnit::query()->withoutGlobalScope('business')->where('livestock_units.business_id', $b->getKey())->where('livestock_units.form', LivestockUnit::ANIMAL)
            ->join('assets', 'assets.id', '=', 'livestock_units.asset_id')->select('livestock_units.*')->with(['asset', 'dairy']);
    }

    private static function months(string $businessId): int
    {
        return self::$months[$businessId] ??= DairySettings::of(Business::query()->findOrFail($businessId))['heifer_months'];
    }

    /** The fields of the form. A key that is not there stays as it is. @param array<string, mixed> $data @param array<string, mixed>|null $motherBefore */
    private static function write(LivestockUnit $unit, array $data, ?string $userId, ?array $motherBefore = null): void
    {
        $set = [];

        foreach (['calvings_before', 'father', 'birth_kg'] as $key) {
            array_key_exists($key, $data) && $set[$key] = filled($data[$key]) ? $data[$key] : ($key === 'calvings_before' ? 0 : null);
        }

        if (array_key_exists('stage', $data)) {
            $stage = ($data['stage'] ?? null) ?: null;

            if ($stage !== null && ! in_array($stage, $unit->sex === 'male' ? self::MALE : self::FEMALE, true)) {
                throw new DairyException('stage', [], 'stage');
            }

            $set['stage'] = $stage;
            $set['in_milk_since'] = $stage === 'milking' ? (($data['in_milk_since'] ?? null) ?: null) : ($stage === 'dry' ? $unit->dairy?->in_milk_since?->toDateString() : null);
            $set['dry_since'] = $stage === 'dry' ? (($data['dry_since'] ?? null) ?: null) : null;

            // The word that follows from the age anyway is not kept, so that a calf grows up by itself.
            if (in_array($stage, ['heifer', 'calf', 'bull'], true)) {
                $probe = (clone $unit)->setRelation('dairy', (new DairyCow)->forceFill(['calvings_before' => $set['calvings_before'] ?? $unit->dairy?->calvings_before ?? 0]));
                self::group($probe) === $stage && $set['stage'] = null;
            }
        }

        $motherBefore === null || $set['mother_before'] = $motherBefore;
        self::set($unit, $set, $userId);
    }

    /** @param array<string, mixed> $set */
    private static function set(LivestockUnit $unit, array $set, ?string $userId): void
    {
        DB::transaction(function () use ($unit, $set, $userId) {
            $u = Heads::lock($unit);

            foreach (['in_milk_since', 'dry_since'] as $day) {
                if (($set[$day] ?? null) !== null && $set[$day] > LivestockSettings::today()) {
                    throw new DairyException('milk_day', [], $day);
                }
            }

            $row = DairyCow::query()->withoutGlobalScope('business')->where('livestock_unit_id', $u->getKey())->first();
            $new = $row === null;
            $row ??= (new DairyCow)->forceFill(['business_id' => $u->business_id, 'livestock_unit_id' => $u->getKey(), 'created_by' => $userId]);
            $row->forceFill($set);

            if ($new || $row->isDirty()) {
                $row->save();
                $changes = $new ? [] : Audit::diff($row);
                unset($changes['mother_before']);
                $changes === [] || Audit::record('agri.livestock.unit.dairy', $u, summary: (string) __('dairy_cows.audit.changed', ['who' => $u->load('asset')->label()], 'bn'), changes: $changes, business: (string) $u->business_id);
            }

            $unit->setRelation('dairy', $row);
        });
    }

    private static function female(LivestockUnit $cow): void
    {
        if ($cow->sex === 'male') {
            throw new DairyException('not_female', [], 'stage');
        }
    }

    /** "লালীর বাছুর", and "লালীর বাছুর ২" when that name is on the farm already. */
    private static function calfName(LivestockUnit $mother): string
    {
        $base = mb_substr((string) __('dairy_cows.calf_name', ['name' => $mother->asset->name], 'bn'), 0, 90);
        $taken = Asset::query()->withoutGlobalScope('business')->where('business_id', $mother->business_id)->where('asset_type', 'animal')->where('name', 'like', addcslashes($base, '%_\\').'%')->pluck('name')->all();

        for ($n = 2, $name = $base; in_array($name, $taken, true); $n++) {
            $name = $base.' '.strtr((string) $n, array_combine(range(0, 9), mb_str_split('০১২৩৪৫৬৭৮৯')));
        }

        return $name;
    }
}
