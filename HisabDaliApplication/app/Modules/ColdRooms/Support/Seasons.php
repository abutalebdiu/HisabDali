<?php

namespace App\Modules\ColdRooms\Support;

use App\Models\Business;
use App\Modules\ColdRooms\Models\ColdRate;
use App\Modules\ColdRooms\Models\ColdSeason;
use App\Modules\Ledger\Support\Money;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M61.02, M61.03 Seasons of a cold storage and the rent of a sack, and the
 * only writer of cold_seasons and cold_rates. The rent is for a sack and the
 * whole season, whatever the days. A lot keeps the rent it got with its slip;
 * where none was set yet the rates of the season count (rateOf).
 * Added by hand (batch 37).
 */
final class Seasons
{
    /** Newest first. @return Collection<int, ColdSeason> */
    public static function all(Business $b): Collection
    {
        return self::query($b)->with('rates.party')->orderByDesc('starts_on')->orderByDesc('created_at')->get()->toBase();
    }

    /** The season of this day; else the last one that began; else the first to come. */
    public static function current(Business $b, ?string $day = null): ?ColdSeason
    {
        $day ??= Carbon::now('Asia/Dhaka')->toDateString();
        $all = self::all($b);

        return $all->first(fn (ColdSeason $s) => $s->starts_on->toDateString() <= $day && $s->ends_on->toDateString() >= $day)
            ?? $all->first(fn (ColdSeason $s) => $s->starts_on->toDateString() <= $day) ?? $all->last();
    }

    /** One of this storage, or 404. */
    public static function find(Business $b, string $id): ColdSeason
    {
        return (Str::isUuid($id) ? self::query($b)->with('rates.party')->find($id) : null) ?? abort(404);
    }

    /** @param array{name: string, starts_on: string, ends_on: string, note?: ?string} $data @throws ColdException season_name */
    public static function save(Business $b, ?ColdSeason $season, array $data, ?string $userId): ColdSeason
    {
        return DB::transaction(function () use ($b, $season, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

            if (self::query($b)->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])->when($season, fn ($q) => $q->whereKeyNot($season->getKey()))->exists()) {
                throw new ColdException('season_name', [], 'name');
            }

            $new = $season === null;
            $season ??= (new ColdSeason)->forceFill(['business_id' => $b->getKey(), 'created_by' => $userId]);
            $season->forceFill(['name' => $data['name'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'note' => ($data['note'] ?? null) ?: null])->save();
            Audit::record('agri.rice_mill.storage.season_'.($new ? 'created' : 'updated'), $season, summary: (string) __('cold_seasons.audit.'.($new ? 'created' : 'updated'), ['name' => $season->name], 'bn'), meta: ['starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on']], business: $b);

            return $season;
        });
    }

    /** @throws ColdException season_used */
    public static function remove(Business $b, ColdSeason $season): void
    {
        DB::transaction(function () use ($b, $season) {
            self::query($b)->whereKey($season->getKey())->lockForUpdate()->firstOrFail();

            if (DB::table('cold_lots')->where('season_id', $season->getKey())->exists()) {
                throw new ColdException('season_used');
            }

            Audit::record('agri.rice_mill.storage.season_deleted', $season, summary: (string) __('cold_seasons.audit.deleted', ['name' => $season->name], 'bn'), business: $b);
            $season->delete();
        });
    }

    /**
     * The rent of a sack of these goods; a second one for the same goods, size and farmer takes the place of the first. Lots that have their rent already keep it.
     *
     * @param  array{goods: string, sack_kilos?: ?int, rent_paisa: int, party_id?: ?string}  $data
     *
     * @throws ColdException rates_full
     */
    public static function rate(Business $b, ColdSeason $season, array $data, ?string $userId): ColdRate
    {
        return DB::transaction(function () use ($b, $season, $data, $userId) {
            self::query($b)->whereKey($season->getKey())->lockForUpdate()->firstOrFail();
            $rates = $season->rates()->get();
            $row = $rates->first(fn (ColdRate $r) => self::flat($r->goods) === self::flat($data['goods']) && (int) $r->sack_kilos === (int) ($data['sack_kilos'] ?? 0) && (string) $r->party_id === (string) ($data['party_id'] ?? ''));

            if ($row === null && $rates->count() >= (int) ColdSettings::get('rates_max')) {
                throw new ColdException('rates_full', [], 'goods');
            }

            $row ??= (new ColdRate)->forceFill(['business_id' => $b->getKey(), 'season_id' => $season->getKey(), 'goods' => trim($data['goods']), 'sack_kilos' => ($data['sack_kilos'] ?? null) ?: null, 'party_id' => ($data['party_id'] ?? null) ?: null, 'created_by' => $userId]);
            $row->forceFill(['rent_paisa' => $data['rent_paisa']])->save();
            Audit::record('agri.rice_mill.storage.rate_set', $row, summary: (string) __('cold_seasons.audit.rate', ['goods' => $row->goods, 'season' => $season->name], 'bn'), meta: ['rent_paisa' => $row->rent_paisa, 'sack_kilos' => $row->sack_kilos, 'own' => $row->party_id !== null], business: $b);

            return $row;
        });
    }

    public static function removeRate(Business $b, ColdSeason $season, string $rateId): void
    {
        $row = (Str::isUuid($rateId) ? $season->rates()->find($rateId) : null) ?? abort(404);
        Audit::record('agri.rice_mill.storage.rate_deleted', $row, summary: (string) __('cold_seasons.audit.rate_gone', ['goods' => $row->goods, 'season' => $season->name], 'bn'), meta: ['rent_paisa' => $row->rent_paisa], business: $b);
        $row->delete();
    }

    /**
     * Rent of a sack, or null when none fits: the farmer's own price before the common one, a sack of this size before "any size".
     * A sack whose weight is not known takes a price of a size only when there is no other.
     *
     * @param  iterable<ColdRate>  $rates  of the season
     */
    public static function rateOf(iterable $rates, string $goods, ?float $sackKilos, ?string $partyId): ?int
    {
        $fits = collect($rates)->filter(fn (ColdRate $r) => self::flat($r->goods) === self::flat($goods));

        foreach ($partyId === null ? [null] : [$partyId, null] as $who) {
            $of = $fits->filter(fn (ColdRate $r) => ($r->party_id === null ? null : (string) $r->party_id) === $who);
            $one = ($sackKilos === null ? null : $of->first(fn (ColdRate $r) => $r->sack_kilos !== null && abs($r->sack_kilos - $sackKilos) < 0.5))
                ?? $of->first(fn (ColdRate $r) => $r->sack_kilos === null)
                ?? ($sackKilos === null && $of->count() === 1 ? $of->first() : null);

            if ($one !== null) {
                return $one->rent_paisa;
            }
        }

        return null;
    }

    /**
     * The line of the highest rent (source S4), when this rent comes to more than it for a kilo and the notice is still in force. It blocks nothing.
     */
    public static function ceiling(string $goods, ?int $rentPaisa, ?float $sackKilos, ?string $today = null): ?string
    {
        $c = (array) ColdSettings::get('rent_ceiling');
        $today ??= Carbon::now('Asia/Dhaka')->toDateString();

        if ($c === [] || $rentPaisa === null || $sackKilos === null || $sackKilos <= 0 || $today > (string) $c['until'] || collect((array) $c['goods'])->doesntContain(fn ($word) => str_contains(self::flat($goods), self::flat((string) $word)))) {
            return null;
        }

        $kilo = $rentPaisa / $sackKilos;

        return $kilo <= (int) $c['paisa'] ? null : (string) __('cold_seasons.ceiling', ['kilo' => Money::show((int) round($kilo)), 'most' => Money::show((int) $c['paisa']), 'until' => Display::date(Carbon::parse((string) $c['until'])), 'source' => __('cold_seasons.ceiling_source')]);
    }

    public static function flat(string $goods): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($goods)) ?? $goods);
    }

    private static function query(Business $b): Builder
    {
        return ColdSeason::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }
}
