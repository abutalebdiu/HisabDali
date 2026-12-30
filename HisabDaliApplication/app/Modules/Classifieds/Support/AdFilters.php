<?php

namespace App\Modules\Classifieds\Support;

use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdBrand;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdField;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\BanglaInput;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use App\Support\Site\UnionPick;
use App\Support\Site\Unions;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * M80.04 The filters of the ads, read from the address: the words, the
 * place, the price, who gives it, the condition, brand and model, the
 * category's own fields, and the order. The lists of ads and the ads part of
 * the one search read them here. Anything that is not on a list is left out,
 * never an error; figures may be in Bangla or English digits.
 *
 * The place starts with the reader's own district (BuyerArea) until they
 * pick one; "all" is the whole country and "division:dhaka" a division.
 * "Verified sellers only" (M80.13, batch 22) asks for the mark of whoever the
 * ad is from. Added by hand (batch 20); the union since batch 50 (M16.02).
 */
final class AdFilters
{
    public const SORTS = ['new', 'price_low', 'price_high'];

    public const BY = ['person', 'business'];

    /**
     * @param  bool  $picked  the place stands in the address, not taken from the reader's own
     * @param  array<string, string|array{from: ?float, to: ?float}>  $details  key of a field => the choice, or from and to
     * @param  Collection<int, AdField>  $fields  what this category can be filtered by
     */
    private function __construct(
        public readonly ?AdCategory $category,
        public readonly string $words,
        public readonly ?string $division,
        public readonly ?string $district,
        public readonly ?string $upazila,
        public readonly bool $picked,
        public readonly ?int $min,
        public readonly ?int $max,
        public readonly ?string $by,
        public readonly ?string $condition,
        public readonly ?string $brand,
        public readonly ?string $model,
        public readonly array $details,
        public readonly Collection $fields,
        public readonly string $sort,
        public readonly bool $verified = false,
        public readonly ?string $union = null,
    ) {}

    /** @param bool $wordsOnly only the words and the place count (the number on a tab that is not open) */
    public static function read(Request $request, ?AdCategory $category = null, bool $wordsOnly = false): self
    {
        $text = fn (string $key) => is_string($v = $request->query($key)) ? trim($v) : '';
        $typed = fn (string $key) => $wordsOnly ? '' : $text($key);
        $one = fn (string $key, array $of) => in_array($typed($key), array_map(strval(...), $of), true) ? $typed($key) : null;

        $picked = ! $wordsOnly && $request->has('district');
        [$division, $district] = self::place($picked ? $typed('district') : (string) BuyerArea::district());
        $prices = array_map(fn (string $key) => self::figure($typed($key), 999999999), ['min', 'max']);
        // Written the wrong way round is still understood.
        [$min, $max] = $prices[0] !== null && $prices[1] !== null && $prices[0] > $prices[1] ? array_reverse($prices) : $prices;

        $fields = $category === null || $wordsOnly ? collect() : self::fieldsOf($category);
        $brand = $category === null ? null : $one('brand', self::brandsOf($category));
        $upazila = $picked && Upazilas::valid($district, $typed('upazila')) ? Upazilas::current($district, $typed('upazila')) : null;

        return new self(
            category: $category,
            words: mb_substr($text('q'), 0, 100),
            division: $division,
            district: $district,
            upazila: $upazila,
            picked: $picked,
            min: $min === null ? null : (int) $min,
            max: $max === null ? null : (int) $max,
            by: $one('by', self::BY),
            condition: $category === null ? null : $one('condition', array_keys(AdTree::conditions($category))),
            brand: $brand,
            model: $brand === null ? null : $one('model', self::modelsOf($category, $brand)),
            details: self::details((array) $request->query('f', []), $fields),
            fields: $fields,
            sort: $one('sort', self::SORTS) ?? 'new',
            verified: $typed('verified') === '1',
            union: UnionPick::read($district, $upazila, $typed('union'), $request->query('union_of')),
        );
    }

    /** Only the place, for the numbers beside the categories. */
    public function onPlace(Builder $query): Builder
    {
        return $query->when($this->division !== null, fn (Builder $q) => $q->whereIn('ads.district', $this->districts()))
            ->when($this->district !== null, fn (Builder $q) => $q->where('ads.district', $this->district))
            // An ad may still hold a former name of its place.
            ->when($this->upazila !== null, fn (Builder $q) => $q->whereIn('ads.upazila', UnionPick::upazilaSpellings($this->district, (string) $this->upazila)))
            ->when($this->union !== null, fn (Builder $q) => $q->whereIn('ads.union_name', UnionPick::unionSpellings($this->district, $this->upazila, (string) $this->union)));
    }

    /** Everything chosen, on a query of ads. */
    public function apply(Builder $query): Builder
    {
        $category = $this->category;

        $this->onPlace(AdWords::filter($query, $this->words))
            ->when($category !== null, fn (Builder $q) => $q->whereIn('ads.ad_category_id', AdCategory::query()->select('id')->whereKey($category->getKey())->orWhere('parent_id', $category->getKey())))
            ->when($this->min !== null, fn (Builder $q) => $q->where('ads.price_paisa', '>=', $this->min * 100))
            ->when($this->max !== null, fn (Builder $q) => $q->where('ads.price_paisa', '<=', $this->max * 100))
            ->when($this->by === 'person', fn (Builder $q) => $q->whereNull('ads.business_id'))
            ->when($this->by === 'business', fn (Builder $q) => $q->whereNotNull('ads.business_id'))
            ->when($this->verified, fn (Builder $q) => $q->whereRaw(Ad::verifiedSql()))
            ->when($this->condition !== null, fn (Builder $q) => $q->where('ads.condition', $this->condition));

        if ($this->brand !== null) {
            // The same brand may stand under several categories, and some posters write it themselves.
            $query->where(fn (Builder $q) => $q->whereIn('ads.ad_brand_id', AdBrand::query()->select('id')->where('name_en', $this->brand))->orWhereRaw('lower(ads.brand_name) = ?', [mb_strtolower($this->brand)]));
        }

        if ($this->model !== null) {
            $query->where(fn (Builder $q) => $q->whereExists(fn ($m) => $m->selectRaw('1')->from('ad_models')->whereColumn('ad_models.id', 'ads.ad_model_id')->where('ad_models.name', $this->model))
                ->orWhereRaw('lower(ads.model_name) = ?', [mb_strtolower($this->model)]));
        }

        foreach ($this->details as $key => $value) {
            if (is_string($value)) {
                $query->whereRaw('ads.details @> ?::jsonb', [json_encode([$key => $value], JSON_UNESCAPED_UNICODE)]);

                continue;
            }

            // Kept as text; one that is no figure is not in the range.
            $figure = "(case when ads.details->>? ~ '^[0-9]+(\\.[0-9]+)?$' then (ads.details->>?)::numeric end)";
            $value['from'] === null || $query->whereRaw($figure.' >= ?', [$key, $key, $value['from']]);
            $value['to'] === null || $query->whereRaw($figure.' <= ?', [$key, $key, $value['to']]);
        }

        return $query;
    }

    /** Districts of the chosen division, or the chosen one; empty = the whole country. @return list<string> */
    public function districts(): array
    {
        return $this->district !== null ? [$this->district]
            : ($this->division === null ? [] : array_keys(array_filter(Locations::districts(), fn (array $d) => $d['division'] === $this->division)));
    }

    public function isWholeCountry(): bool
    {
        return $this->district === null && $this->division === null;
    }

    /** "সাভার, ঢাকা", "ঢাকা বিভাগ", or null for the whole country. */
    public function placeLabel(): ?string
    {
        return match (true) {
            $this->division !== null => (string) __('ads_public.place.division', ['name' => SampleCatalog::t(Locations::divisions()[$this->division])]),
            $this->district === null => null,
            default => collect([$this->union === null ? null : Unions::label($this->district, $this->upazila, $this->union), $this->upazila === null ? null : Upazilas::label($this->district, $this->upazila), SampleCatalog::t(Locations::district($this->district))])->filter()->join(', '),
        };
    }

    /** Nothing chosen besides the category, the words, the place and the order. */
    public function isPlain(): bool
    {
        return $this->min === null && $this->max === null && $this->by === null && ! $this->verified && $this->condition === null && $this->brand === null && $this->details === [];
    }

    /** The same search somewhere else. */
    public function everywhere(): self
    {
        return $this->with(['division' => null, 'district' => null, 'upazila' => null, 'union' => null, 'picked' => true]);
    }

    /** The same search in the whole upazila of the chosen union. */
    public function wholeUpazila(): self
    {
        return $this->with(['union' => null]);
    }

    /** @param array<string, mixed> $change */
    private function with(array $change): self
    {
        return new self(...array_replace(get_object_vars($this), $change));
    }

    /**
     * What stands in the address, for a link that changes one of them.
     *
     * @param  array<string, mixed>  $change  null takes one out
     * @return array<string, mixed>
     */
    public function query(array $change = []): array
    {
        return array_filter(array_replace([
            'q' => $this->words,
            'district' => ! $this->picked ? null : ($this->division !== null ? 'division:'.$this->division : ($this->district ?? 'all')),
            'upazila' => $this->upazila, 'union' => $this->union, 'min' => $this->min, 'max' => $this->max, 'by' => $this->by, 'verified' => $this->verified ? '1' : null, 'condition' => $this->condition, 'brand' => $this->brand, 'model' => $this->model,
            'f' => array_map(fn ($v) => is_string($v) ? $v : array_filter($v, fn ($n) => $n !== null), $this->details),
            'sort' => $this->sort === 'new' ? null : $this->sort,
        ], $change), fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /** @return list<string> English names, once each */
    public static function brandsOf(AdCategory $category): array
    {
        return self::brandRows($category)->pluck('name_en')->unique()->sort()->values()->all();
    }

    /** @return array<string, string> name for the address => name in the page language */
    public static function brandOptions(AdCategory $category): array
    {
        return self::brandRows($category)->sortBy('name_en')->mapWithKeys(fn (AdBrand $b) => [(string) $b->name_en => $b->label()])->all();
    }

    /** @return list<string> */
    public static function modelsOf(AdCategory $category, string $brand): array
    {
        return self::brandRows($category)->where('name_en', $brand)->load(['models' => fn ($q) => $q->where('is_active', true)->orderBy('name')])->flatMap->models->pluck('name')->unique()->values()->all();
    }

    // -------------------------------------------------------------- inside

    /** @return Collection<int, AdBrand> of the category, the one above and those under it */
    private static function brandRows(AdCategory $category): Collection
    {
        return AdBrand::query()->where('is_active', true)->whereIn('ad_category_id', [...AdTree::ids($category), ...self::under($category)])->get();
    }

    /** @return list<string> */
    private static function under(AdCategory $category): array
    {
        return AdCategory::query()->where('parent_id', $category->getKey())->where('is_active', true)->pluck('id')->map(strval(...))->all();
    }

    /**
     * The fields the admin ticked as filters: the category's own and those
     * above it; on a main category also what more than half of its
     * sub-categories ask for ("which year" on "vehicles").
     *
     * @return Collection<int, AdField>
     */
    private static function fieldsOf(AdCategory $category): Collection
    {
        $own = AdTree::fields($category)->filter(fn (AdField $f) => $f->in_filter && $f->type !== 'text');
        $under = self::under($category);

        if ($under !== []) {
            $shared = AdField::query()->whereIn('ad_category_id', $under)->where('is_active', true)->where('in_filter', true)->where('type', '!=', 'text')->orderBy('sort')->get()
                ->groupBy(fn (AdField $f) => $f->key.'|'.$f->type)->filter(fn (Collection $same) => $same->count() * 2 > count($under))->map->first();
            $own = $own->concat($shared->values());
        }

        return $own->unique('key')->values();
    }

    /** @param array<string, mixed> $typed @param Collection<int, AdField> $fields @return array<string, string|array{from: ?float, to: ?float}> */
    private static function details(array $typed, Collection $fields): array
    {
        $out = [];

        foreach ($fields as $field) {
            $value = $typed[$field->key] ?? null;

            if (in_array($field->type, ['number', 'year'], true)) {
                $range = is_array($value) ? $value : [];
                $from = self::figure($range['from'] ?? null, 9999999999, decimals: true);
                $to = self::figure($range['to'] ?? null, 9999999999, decimals: true);
                [$from, $to] = $from !== null && $to !== null && $from > $to ? [$to, $from] : [$from, $to];

                if ($from !== null || $to !== null) {
                    $out[$field->key] = ['from' => $from, 'to' => $to];
                }
            } elseif (is_string($value) && ($field->type === 'yes_no' ? in_array($value, ['0', '1'], true) : isset($field->choiceList()[$value]))) {
                $out[$field->key] = $value;
            }
        }

        return $out;
    }

    /** "২৫,০০০" is 25000; anything else is null. */
    private static function figure(mixed $typed, int $most, bool $decimals = false): int|float|null
    {
        $value = is_string($typed) || is_int($typed) ? BanglaInput::number(trim((string) $typed)) : null;

        if (! is_numeric($value) || $value < 0) {
            return null;
        }

        return $decimals && (float) $value !== floor((float) $value) ? min($most, (float) $value) : min($most, (int) $value);
    }

    /** @return array{0: ?string, 1: ?string} division, district */
    private static function place(string $typed): array
    {
        if (str_starts_with($typed, 'division:')) {
            $division = mb_substr($typed, 9);

            return [isset(Locations::divisions()[$division]) ? $division : null, null];
        }

        return [null, Locations::district($typed) === null ? null : $typed];
    }
}
