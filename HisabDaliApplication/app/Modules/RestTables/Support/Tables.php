<?php

namespace App\Modules\RestTables\Support;

use App\Models\Business;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Support\OrderException;
use App\Modules\RestOrders\Support\OrderSettings;
use App\Modules\RestTables\Models\RestTable;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M82.02 The only writer of rest_tables. A table is switched off, never deleted, and not while an order is open on it. Added by hand (batch 46). */
final class Tables
{
    /** @return Builder<RestTable> */
    public static function query(Business $business): Builder
    {
        return RestTable::query()->withoutGlobalScope('business')->where('rest_tables.business_id', $business->getKey());
    }

    /** By place in the order of the first table of each, then as sorted, 9 before 10. @return Collection<int, RestTable> */
    public static function all(Business $business, bool $onlyOn = true): Collection
    {
        $rows = self::query($business)->when($onlyOn, fn ($q) => $q->active())->get();
        $first = $rows->groupBy(fn (RestTable $t) => (string) $t->place)->map(fn (Collection $g) => $g->min('sort'));

        return $rows->sort(fn (RestTable $a, RestTable $b) => $first[(string) $a->place] <=> $first[(string) $b->place] ?: strcmp((string) $a->place, (string) $b->place)
            ?: $a->sort <=> $b->sort ?: strnatcasecmp((string) BanglaInput::digits((string) $a->name), (string) BanglaInput::digits((string) $b->name)))->values();
    }

    /** @return list<string> places that are written already, to pick from */
    public static function places(Business $business): array
    {
        return self::query($business)->whereNotNull('place')->distinct()->orderBy('place')->pluck('place')->all();
    }

    /** Letters and digits only; Bangla digits count as English ones. */
    public static function key(mixed $words): string
    {
        return mb_substr(mb_strtolower((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', (string) BanglaInput::digits((string) $words))), 0, 40);
    }

    /** @param array<string, mixed> $data name, place, seats, sort @throws OrderException name, there, tables_max */
    public static function add(Business $business, array $data, string $userId): RestTable
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            self::lock($business);
            $row = self::make($business, $data, $userId, 1 + (int) self::query($business)->max('sort'));
            self::log('created', $row);

            return $row;
        });
    }

    /**
     * "1" to "12", or "A1" to "A6": all or none. A number that is there already in this place is left out, so a form sent twice makes them once.
     *
     * @param  array<string, mixed>  $data  from, to, place, seats
     * @return Collection<int, RestTable> the new ones
     *
     * @throws OrderException span, many, tables_max
     */
    public static function many(Business $business, array $data, string $userId): Collection
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            self::lock($business);
            $place = self::place($data['place'] ?? null);
            $have = self::query($business)->whereRaw("lower(coalesce(place, '')) = ?", [mb_strtolower((string) $place)])->pluck('name_key')->flip();
            $sort = (int) self::query($business)->max('sort');
            $made = collect();

            foreach (self::span((string) ($data['from'] ?? ''), (string) ($data['to'] ?? '')) as $name) {
                $have->has(self::key($name)) || $made->push(self::make($business, ['name' => $name, 'place' => $place, 'seats' => $data['seats'] ?? null], $userId, ++$sort));
            }

            $made->isEmpty() || Audit::record('service.restaurant.table.many', null, summary: __('rest_tables.audit.many', ['n' => Display::number($made->count())], 'bn'), meta: ['tables' => $made->count()], business: $business);

            return $made;
        });
    }

    /** @return list<string> @throws OrderException span, many */
    public static function span(string $from, string $to): array
    {
        [$from, $to] = [trim((string) BanglaInput::digits($from)), trim((string) BanglaInput::digits($to))];
        $most = (int) OrderSettings::get('many_max');

        if (preg_match('/^(.*?)(\d{1,6})$/u', $from, $a) !== 1 || preg_match('/^(.*?)(\d{1,6})$/u', $to, $b) !== 1 || mb_strtolower($a[1]) !== mb_strtolower($b[1]) || (int) $b[2] < (int) $a[2]) {
            throw new OrderException('rest_tables.span', [], 'to');
        }

        (int) $b[2] - (int) $a[2] >= $most && throw new OrderException('rest_tables.many', ['n' => Display::number($most)], 'to');

        return array_map(fn (int $n) => $a[1].str_pad((string) $n, strlen($a[2]), '0', STR_PAD_LEFT), range((int) $a[2], (int) $b[2]));
    }

    /** @param array<string, mixed> $data as add() @throws OrderException name, there */
    public static function update(RestTable $table, array $data): RestTable
    {
        return DB::transaction(function () use ($table, $data) {
            [$business, $row] = self::fresh($table);
            self::fill($business, $row, $data + ['sort' => $row->sort]);

            if ($row->isDirty()) {
                $fields = array_values(array_diff(array_keys($row->getDirty()), ['name_key']));
                $row->save();
                self::log('updated', $row, ['fields' => $fields]);
            }

            return $row;
        });
    }

    /** On or off: off, it is not offered for new orders; what was ordered at it stays. @throws OrderException busy */
    public static function switch(RestTable $table, bool $on): RestTable
    {
        return DB::transaction(function () use ($table, $on) {
            [$business, $row] = self::fresh($table);

            if ($row->is_active !== $on) {
                ! $on && RestOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('table_id', $row->getKey())->open()->exists()
                    && throw new OrderException('rest_tables.busy', ['table' => $row->title()]);
                $row->forceFill(['is_active' => $on])->save();
                self::log($on ? 'on' : 'off', $row);
            }

            return $row;
        });
    }

    // -------------------------------------------------------------- inside

    /** @param array<string, mixed> $data */
    private static function make(Business $business, array $data, string $userId, int $sort): RestTable
    {
        $most = (int) OrderSettings::get('tables_max');
        self::query($business)->count() >= $most && throw new OrderException('rest_tables.tables_max', ['n' => Display::number($most)], 'name');
        $row = (new RestTable)->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId]);
        self::fill($business, $row, ['sort' => $data['sort'] ?? $sort] + $data);
        $row->save();

        return $row;
    }

    /** @param array<string, mixed> $data */
    private static function fill(Business $business, RestTable $row, array $data): void
    {
        $name = Str::squish((string) ($data['name'] ?? ''));
        $key = self::key($name);
        $key === '' && throw new OrderException('rest_tables.name', [], 'name');
        $place = self::place($data['place'] ?? null);
        self::query($business)->where('name_key', $key)->whereRaw("lower(coalesce(place, '')) = ?", [mb_strtolower((string) $place)])->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->exists()
            && throw new OrderException('rest_tables.there', ['name' => Display::digits($name)], 'name');
        $row->forceFill(['name' => mb_substr($name, 0, 40), 'name_key' => $key, 'place' => $place, 'seats' => filled($data['seats'] ?? null) ? (int) $data['seats'] : null, 'sort' => (int) ($data['sort'] ?? 0)]);
    }

    private static function place(mixed $words): ?string
    {
        $words = mb_substr(Str::squish((string) $words), 0, 60);

        return $words === '' ? null : $words;
    }

    /** @return array{0: Business, 1: RestTable} */
    private static function fresh(RestTable $table): array
    {
        $business = Business::query()->findOrFail($table->business_id);
        self::lock($business);

        return [$business, self::query($business)->lockForUpdate()->findOrFail($table->getKey())];
    }

    private static function lock(Business $business): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['rest.tables:'.$business->getKey()]);
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, RestTable $row, array $meta = []): void
    {
        Audit::record('service.restaurant.table.'.$what, $row, summary: __('rest_tables.audit.'.$what, ['name' => (string) $row->name], 'bn'), meta: $meta, business: $row->business_id);
    }
}
