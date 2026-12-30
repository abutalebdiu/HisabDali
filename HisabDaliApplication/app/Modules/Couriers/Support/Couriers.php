<?php

namespace App\Modules\Couriers\Support;

use App\Models\Business;
use App\Modules\Couriers\Drivers\CourierDriver;
use App\Modules\Couriers\Drivers\PathaoDriver;
use App\Modules\Couriers\Drivers\SteadfastDriver;
use App\Modules\Couriers\Models\Courier;
use App\Modules\Couriers\Models\CourierArea;
use App\Modules\Couriers\Models\Parcel;
use App\Modules\Couriers\Models\SellerCourier;
use App\Modules\Delivery\Support\DeliveryClasses;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\Audit\Audit;
use App\Support\Display;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use App\Support\Site\Upazilas;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M19.04 The courier companies as the admin keeps them: what each takes, how
 * heavy, where and for about how much. The only place that writes couriers
 * and courier_areas. Added by hand (batch 17).
 */
final class Couriers
{
    /** @var array<string, class-string<CourierDriver>> */
    public const DRIVERS = ['steadfast' => SteadfastDriver::class, 'pathao' => PathaoDriver::class];

    /** Those on, in the admin's order. @return Collection<int, Courier> */
    public static function active(): Collection
    {
        return Courier::query()->where('active', true)->orderBy('sort')->orderBy('name_bn')->get();
    }

    public static function driver(SellerCourier $account): CourierDriver
    {
        $class = self::DRIVERS[$account->courier->driver] ?? throw new CourierException('no_server');

        return new $class($account);
    }

    /** @return class-string<CourierDriver>|null */
    public static function driverClass(Courier $courier): ?string
    {
        return self::DRIVERS[$courier->driver] ?? null;
    }

    /**
     * What a seller sees when an order is ready to go: every company that is
     * on, why it cannot take this order, and what it would cost about.
     *
     * @return Collection<int, object{courier: Courier, why: ?string, charge: ?int, account: ?SellerCourier}>
     */
    public static function choices(Business $business, SellerOrder $order): Collection
    {
        $facts = DeliveryClasses::facts($order);
        $accounts = SellerCourier::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('enabled', true)->get()->keyBy('courier_id');

        return self::active()->map(function (Courier $c) use ($order, $facts, $accounts) {
            $why = self::whyNot($c, $order, $facts);

            return (object) [
                'courier' => $c, 'why' => $why?->userMessage(), 'account' => $c->hasServer() ? $accounts->get($c->getKey()) : null,
                'charge' => $why === null ? self::chargePaisa($c, $order, $facts['milli_kg']) : null,
            ];
        });
    }

    /** @param array{kinds: list<string>, milli_kg: int}|null $facts */
    public static function whyNot(Courier $courier, SellerOrder $order, ?array $facts = null, ?int $grams = null): ?CourierException
    {
        $facts ??= DeliveryClasses::facts($order);
        $name = ['courier' => $courier->label()];
        $bad = array_intersect($facts['kinds'], (array) $courier->not_take);

        return match (true) {
            ! $courier->active => new CourierException('off', $name),
            ! $order->isOnline() && ! $courier->cod => new CourierException('no_cod', $name),
            $bad !== [] => new CourierException('kinds', $name + ['kinds' => implode(', ', array_intersect_key(DeliveryClasses::names(), array_flip($bad)))]),
            $courier->max_kg !== null && max($facts['milli_kg'], (int) $grams) > $courier->max_kg * 1000 => new CourierException('heavy', $name + ['max' => Display::number($courier->max_kg)]),
            ! self::serves($courier, (string) $order->buyer_district, (string) $order->buyer_upazila) => new CourierException('area', $name + ['area' => $order->areaLabel()]),
            default => null,
        };
    }

    /** A word about an upazila counts before one about its district; without any, "everywhere" or "only the list" decides. */
    public static function serves(Courier $courier, string $district, string $upazila): bool
    {
        $area = self::area($courier, $district, $upazila);

        return $area === null ? $courier->covers === 'all' : $area->served;
    }

    public static function area(Courier $courier, string $district, string $upazila): ?CourierArea
    {
        return self::about($courier, $district, $upazila)->first();
    }

    /** What was written about an upazila, under its name of today before a former one, and then about its district. @return Collection<int, CourierArea> */
    private static function about(Courier $courier, string $district, string $upazila): Collection
    {
        return CourierArea::query()->where('courier_id', $courier->getKey())->where('district', $district)->whereIn('upazila', array_unique(['', ...Upazilas::spellings($district, $upazila)]))
            ->orderByRaw("upazila = ''")->orderByRaw('upazila <> ?', [Upazilas::current($district, $upazila)])->get();
    }

    /** The rows of one district by the name of today of their upazila; '' = the district itself. @return Collection<string, CourierArea> */
    public static function areasOf(Courier $courier, string $district): Collection
    {
        return CourierArea::query()->where('courier_id', $courier->getKey())->where('district', $district)->get()
            ->sortBy(fn (CourierArea $a) => $a->upazila === Upazilas::current($district, $a->upazila) ? 1 : 0)->keyBy(fn (CourierArea $a) => Upazilas::current($district, $a->upazila));
    }

    /** The courier's own numbers for a place; what the upazila does not say, its district does. @return array{city: ?string, zone: ?string, area: ?string} */
    public static function theirArea(Courier $courier, string $district, string $upazila): array
    {
        $rows = self::about($courier, $district, $upazila);
        $first = fn (string $column) => $rows->pluck($column)->first(fn ($v) => filled($v));

        return ['city' => $first('their_city'), 'zone' => $first('their_zone'), 'area' => $first('their_area')];
    }

    /** About what the seller pays this company, paisa: the way, the weight, and the part for bringing the money; null when the admin wrote no price. */
    public static function chargePaisa(Courier $courier, SellerOrder $order, ?int $grams): ?int
    {
        $base = $courier->{'charge_'.match ($order->tier) {
            'division' => 'division', 'country' => 'country', default => 'district'
        }};

        if ($base === null) {
            return null;
        }

        $more = max(0, intdiv(max(0, (int) $grams - 1000) + 999, 1000)) * (int) $courier->extra_kg;
        // Hundredths of a percent, so that no figure passes through a float.
        $bp = (int) round((float) $courier->cod_percent * 100);

        return ($base + $more) * 100 + ($order->isOnline() ? 0 : intdiv((int) $order->total_paisa * $bp + 5000, 10000));
    }

    // ------------------------------------------------------- the admin's pages

    /** @param array<string, mixed> $data validated form fields */
    public static function save(?Courier $courier, array $data): Courier
    {
        return DB::transaction(function () use ($courier, $data) {
            $new = $courier === null;
            $courier ??= new Courier;
            $data['not_take'] = array_values((array) ($data['not_take'] ?? []));
            $courier->fill($data)->save();
            Audit::record('admin.courier.'.($new ? 'created' : 'updated'), $courier, summary: __('couriers.audit.saved', ['name' => $courier->name_bn], 'bn'), changes: $new ? [] : Audit::diff($courier), business: false);

            return $courier;
        });
    }

    /** False when a parcel went with it. */
    public static function delete(Courier $courier): bool
    {
        if (Parcel::query()->withoutGlobalScope('business')->where('courier_id', $courier->getKey())->exists()) {
            return false;
        }

        try {
            DB::transaction(function () use ($courier) {
                Audit::record('admin.courier.deleted', $courier, summary: __('couriers.audit.deleted', ['name' => $courier->name_bn], 'bn'), business: false);
                $courier->delete();
            });
        } catch (QueryException $e) {
            // A parcel was made at this very moment.
            return $e->getCode() === '23503' ? false : throw $e;
        }

        return true;
    }

    /**
     * One district's page: the district itself ('' ) and its upazilas. A row
     * that says nothing (served as usual, no numbers) is not kept.
     *
     * @param  array<string, array{served: ?bool, their_city: ?string, their_zone: ?string, their_area: ?string}>  $rows  upazila or '' => served null = as usual
     */
    public static function saveAreas(Courier $courier, string $district, array $rows): int
    {
        return DB::transaction(function () use ($courier, $district, $rows) {
            Courier::query()->whereKey($courier->getKey())->lockForUpdate()->firstOrFail();
            $changed = 0;

            foreach ($rows as $upazila => $row) {
                $changed += self::put($courier, $district, (string) $upazila, $row);
            }

            if ($changed > 0) {
                Audit::record('admin.courier.areas', $courier, summary: __('couriers.audit.areas', ['name' => $courier->name_bn, 'count' => Display::number($changed)], 'bn'), meta: ['district' => $district, 'changed' => $changed], business: false);
            }

            return $changed;
        });
    }

    /**
     * The company's own list of places (Imports\Support\SheetReader::raw):
     * columns district, upazila, served, city, zone, area in Bangla or
     * English. Nothing is saved while a row is wrong.
     *
     * @param  array<int, list<string>>  $rows
     * @return int rows that changed something
     *
     * @throws CourierException area_columns, area_rows
     */
    public static function importAreas(Courier $courier, array $rows): int
    {
        $names = (array) __('couriers.areas.columns', [], 'bn');
        $map = null;
        $read = [];
        $wrong = [];
        $districts = [];

        foreach (Locations::districts() as $key => $d) {
            foreach ([$key, $d['bn'] ?? null, $d['en'] ?? null, SampleCatalog::t($d)] as $word) {
                filled($word) && $districts[self::plain((string) $word)] = $key;
            }
        }

        foreach ($rows as $no => $cells) {
            $cells = array_map(fn ($c) => trim((string) $c), $cells);

            if (array_filter($cells, filled(...)) === []) {
                continue;
            }

            if ($map === null) {
                $plain = array_map(self::plain(...), $cells);

                foreach ($names as $column => $words) {
                    $at = array_values(array_intersect($plain, array_map(self::plain(...), (array) $words)));
                    $at === [] || $map[$column] = (int) array_search($at[0], $plain, true);
                }

                if (! isset($map['district'])) {
                    throw new CourierException('area_columns', field: 'file');
                }

                continue;
            }

            $cell = fn (string $c) => isset($map[$c]) ? ($cells[$map[$c]] ?? '') : '';
            $district = $districts[self::plain($cell('district'))] ?? null;
            $upazila = $cell('upazila') === '' ? '' : self::upazila($district, $cell('upazila'));
            $served = self::served($cell('served'));

            if ($district === null || $upazila === null || $served === false) {
                $wrong[] = $no;

                continue;
            }

            $read[$district][$upazila] = ['served' => $served[0], 'their_city' => mb_substr($cell('city'), 0, 40) ?: null, 'their_zone' => mb_substr($cell('zone'), 0, 40) ?: null, 'their_area' => mb_substr($cell('area'), 0, 40) ?: null];
        }

        if ($wrong !== [] || $read === []) {
            throw new CourierException($wrong === [] ? 'area_empty' : 'area_rows', ['rows' => implode(', ', array_map(fn ($n) => Display::number($n), array_slice($wrong, 0, 10))), 'count' => Display::number(count($wrong))], 'file');
        }

        return DB::transaction(fn () => array_sum(array_map(fn (string $d) => self::saveAreas($courier, $d, $read[$d]), array_keys($read))));
    }

    // -------------------------------------------------------------- inside

    /** @param array{served: ?bool, their_city: ?string, their_zone: ?string, their_area: ?string} $row */
    private static function put(Courier $courier, string $district, string $upazila, array $row): int
    {
        // One row an upazila: one under a former name gets the name of today (batch 50).
        $there = $upazila === '' ? self::about($courier, $district, '') : self::about($courier, $district, $upazila)->where('upazila', '<>', '')->values();
        $there->slice(1)->each->delete();
        $area = $there->first() ?? new CourierArea;
        $theirs = array_map(fn ($v) => filled($v) ? (string) $v : null, array_intersect_key($row, array_flip(['their_city', 'their_zone', 'their_area'])));

        if ($row['served'] === null && array_filter($theirs) === []) {
            return $area->exists ? (int) $area->delete() : 0;
        }

        // Numbers of a place without a word about serving it: as its district or the company says now.
        $served = $row['served'] ?? ($area->exists ? $area->served : self::serves($courier, $district, ''));
        $area->forceFill(['courier_id' => $courier->getKey(), 'district' => $district, 'upazila' => $upazila, 'served' => $served] + $theirs);

        return $area->isDirty() ? (int) $area->save() : 0;
    }

    private static function upazila(?string $district, string $typed): ?string
    {
        foreach (Upazilas::of($district) as [$bn, $en]) {
            if (in_array(self::plain($typed), [self::plain($bn), self::plain($en)], true)) {
                return $bn;
            }
        }

        return null;
    }

    /** @return array{0: ?bool}|false yes, no, not said; false = a word we do not know */
    private static function served(string $word): array|false
    {
        $word = self::plain($word);

        return match (true) {
            $word === '' => [null],
            in_array($word, ['1', '১', 'yes', 'y', 'হ্যাঁ', 'হ্যা', 'হ্যাঁ'], true) => [true],
            in_array($word, ['0', '০', 'no', 'n', 'না'], true) => [false],
            default => false,
        };
    }

    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($text)), " .:\u{FEFF}\u{00A0}");
    }
}
