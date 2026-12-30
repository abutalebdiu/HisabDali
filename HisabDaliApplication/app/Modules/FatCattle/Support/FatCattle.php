<?php

namespace App\Modules\FatCattle\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\FatCattle\Models\FatAnimal;
use App\Modules\FatCattle\Models\FatLot;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Units;
use App\Modules\LivestockBooks\Support\Trades;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M59.01 The animals of a fattening farm: a simple front on the animals of
 * M30.02 with a row of its own (fat_animals) for the lot, the haat and the
 * first weight. The only writer of fat_animals. An animal without a row (made
 * on another page) counts too and stands in no lot.
 *
 * For other pages: all(), find(), lots(), ofLot(). Several bought on one day:
 * FatBuys. Lock order: the business (new animals), then the unit.
 * Added by hand (batch 36).
 */
final class FatCattle
{
    /** What it is: a male, a male made so (ox, khasi), a female. */
    public const SORTS = ['bull', 'ox', 'female'];

    public const PLACES = ['haat', 'home', 'other'];

    /** By name, with asset and fat. @return Collection<int, LivestockUnit> keyed 0..n */
    public static function all(Business $b, bool $gone = false): Collection
    {
        return self::query($b)->when($gone, fn ($q) => $q->where('assets.status', '!=', Asset::ACTIVE)->orderByDesc('assets.status_on'), fn ($q) => $q->where('assets.status', Asset::ACTIVE))
            ->orderBy('assets.name')->orderBy('livestock_units.id')->limit((int) FatSettings::get('animals_max'))->get();
    }

    /** One of this farm, or 404. */
    public static function find(Business $b, string $unitId): LivestockUnit
    {
        abort_unless(Str::isUuid($unitId), 404);

        return self::query($b)->where('livestock_units.id', $unitId)->first() ?? abort(404);
    }

    /** The lots, the latest first. @return array<string, string> id => name */
    public static function lots(Business $b): array
    {
        return FatLot::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->orderByDesc('starts_on')->orderBy('name')->limit(200)->pluck('name', 'id')->all();
    }

    /** Every animal of a lot, also those that are gone. @return Collection<int, LivestockUnit> */
    public static function ofLot(Business $b, string $lotId): Collection
    {
        return Str::isUuid($lotId) ? self::query($b)->whereIn('livestock_units.id', FatAnimal::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('fat_lot_id', $lotId)->select('livestock_unit_id'))->orderBy('assets.name')->orderBy('livestock_units.id')->get() : collect();
    }

    /** 'bull', 'ox', 'female' or null when nobody said it. */
    public static function sort(LivestockUnit $u): ?string
    {
        return $u->sex === 'female' ? 'female' : ($u->sex === 'male' ? ($u->fat?->is_ox ? 'ox' : 'bull') : null);
    }

    /** "ষাঁড়" for cattle, "পুরুষ" for a goat. */
    public static function sortName(LivestockUnit $u): string
    {
        $sort = self::sort($u);

        return $sort === null ? '' : self::sortWord($sort, $u->kind);
    }

    public static function sortWord(string $sort, string $kind): string
    {
        return (string) __('fat_cattle.sorts.'.(in_array($kind, ['goat', 'sheep'], true) ? 'small' : 'big').'.'.$sort);
    }

    /**
     * An animal. $data: form_key, kind, sort, name (empty: "গরু ৪"), tag,
     * breed, colour, born_on, notes, got (had|bought), got_on, photo_path,
     * lot_id, buy_id, place, place_name, teeth, kg, how, girth, length
     * (inches), price_words, price_paisa (of one that was there before: a cost
     * paid before the books began, on 5980 against the opening balance).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FatException lot; and those of Livestock and LivestockBooks
     */
    public static function add(Business $b, array $data, ?string $userId): LivestockUnit
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            DB::table('businesses')->where('id', $b->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $data['name'] = self::nameFor($b, $data);
            $unit = Units::create($b, ['form' => LivestockUnit::ANIMAL, 'born_about' => true] + self::sexOf($data) + $data, $userId);

            if ($unit->fat()->exists()) {
                return $unit->load(['asset', 'fat']);
            }

            self::write($unit, $data, $userId);

            if ((int) ($data['price_paisa'] ?? 0) > 0) {
                Trades::write($b, $unit, ['form_key' => $data['form_key'], 'kind' => 'buy', 'what' => 'heads', 'done_on' => $data['got_on'], 'lines' => [['amount_paisa' => (int) $data['price_paisa']]], 'pay' => 'before'], $userId);
            }

            return $unit->load(['asset', 'fat']);
        });
    }

    /** Facts of the animal and of its row. @param array<string, mixed> $data @throws FatException lot; and those of Livestock */
    public static function change(LivestockUnit $unit, array $data, ?string $userId): LivestockUnit
    {
        return DB::transaction(function () use ($unit, $data, $userId) {
            $row = Units::update($unit, self::sexOf($data) + $data);
            self::write($row, $data, $userId);

            return $row->load(['asset', 'fat']);
        });
    }

    // ------------------------------------------------------------------ steps

    /** @return Builder<LivestockUnit> */
    private static function query(Business $b): Builder
    {
        return LivestockUnit::query()->withoutGlobalScope('business')->where('livestock_units.business_id', $b->getKey())->where('livestock_units.form', LivestockUnit::ANIMAL)
            ->join('assets', 'assets.id', '=', 'livestock_units.asset_id')->select('livestock_units.*')->with(['asset', 'fat']);
    }

    /** @param array<string, mixed> $data @return array{sex?: ?string} */
    private static function sexOf(array $data): array
    {
        return array_key_exists('sort', $data) ? ['sex' => match ($data['sort']) {
            'bull', 'ox' => 'male', 'female' => 'female', default => null,
        }] : [];
    }

    /** The name, else the tag, else "গরু ৪": the next number that is free. @param array<string, mixed> $data */
    private static function nameFor(Business $b, array $data): string
    {
        foreach (['name', 'tag'] as $field) {
            if (filled($data[$field] ?? null)) {
                return trim((string) $data[$field]);
            }
        }

        $base = (string) __('livestock.kinds.'.$data['kind']);
        $taken = Asset::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('asset_type', 'animal')->where('name', 'like', addcslashes($base, '%_\\').' %')->pluck('name')->flip();

        for ($n = 1; isset($taken[$name = $base.' '.Display::number($n)]); $n++);

        return $name;
    }

    /** A key that is not there stays as it is. @param array<string, mixed> $data @throws FatException lot */
    private static function write(LivestockUnit $unit, array $data, ?string $userId): void
    {
        $u = Heads::lock($unit);
        $set = [];

        foreach (['lot_id' => 'fat_lot_id', 'buy_id' => 'fat_buy_id', 'place' => 'place', 'place_name' => 'place_name', 'teeth' => 'teeth', 'price_words' => 'price_words', 'note' => 'note'] as $from => $to) {
            array_key_exists($from, $data) && $set[$to] = filled($data[$from]) ? $data[$from] : null;
        }

        array_key_exists('sort', $data) && $set['is_ox'] = $data['sort'] === 'ox';

        if (array_key_exists('kg', $data)) {
            $kg = filled($data['kg']) ? (float) $data['kg'] : null;
            $set += ['bought_kg' => $kg, 'bought_how' => $kg === null ? null : ($data['how'] ?? 'scale'), 'girth_in' => $kg === null ? null : ($data['girth'] ?? null), 'length_in' => $kg === null ? null : ($data['length'] ?? null)];
        }
        if (isset($set['fat_lot_id']) && ! FatLot::query()->withoutGlobalScope('business')->where('business_id', $u->business_id)->whereKey($set['fat_lot_id'])->exists()) {
            throw new FatException('lot', [], 'lot_id');
        }

        $row = FatAnimal::query()->withoutGlobalScope('business')->where('livestock_unit_id', $u->getKey())->first();
        $new = $row === null;
        $row ??= (new FatAnimal)->forceFill(['business_id' => $u->business_id, 'livestock_unit_id' => $u->getKey(), 'created_by' => $userId]);
        $row->forceFill($set);

        if ($new || $row->isDirty()) {
            $row->save();
            $changes = $new ? [] : Audit::diff($row);
            unset($changes['price_words'], $changes['note']);
            $changes === [] || Audit::record('agri.livestock.unit.fat', $u, summary: (string) __('fat_cattle.audit.changed', ['who' => $u->load('asset')->label()], 'bn'), changes: $changes, business: (string) $u->business_id);
        }

        $unit->setRelation('fat', $row);
    }
}
