<?php

namespace App\Modules\Storefront\Support;

use App\Modules\BigListings\Support\BigFilter;
use App\Modules\Sellers\Models\SellerProfile;
use App\Support\BanglaInput;
use App\Support\Site\Locations;
use App\Support\Site\ShopCatalog;
use App\Support\Site\ShopCategories;
use App\Support\Site\UnionPick;
use App\Support\Site\Unions;
use App\Support\Site\Upazilas;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * M16.02 The filters of the shop's list, read from the address: the
 * category, the words, the price, where the seller is, what kind of seller,
 * and the order. The product list and the shop part of the one search read
 * them here, so both work the same. Anything that is not on a list is left
 * out, never an error. Added by hand (batch 13); the seller's union since
 * batch 50: it narrows to the shops of that union, and moreInUpazila() says
 * what the whole upazila has, so nobody is hidden without a word.
 */
final class ShopFilters
{
    /**
     * @param  list<string>  $areas  English names of the sellers' districts
     * @param  string|null  $upazila  "bogura:শেরপুর"
     * @param  string|null  $union  its Bangla name, only with an upazila
     * @param  list<string>  $kinds  SellerProfile::KINDS
     * @param  bool  $all  also products that do not reach the buyer
     * @param  array<string, string|int>  $big  BigFilter::read(), only in a category of vehicles or machines ($onBig; M15.14, batch 17)
     */
    private function __construct(
        public readonly ?string $category,
        public readonly string $words,
        public readonly string $sort,
        public readonly ?int $min,
        public readonly ?int $max,
        public readonly array $areas,
        public readonly ?string $upazila,
        public readonly array $kinds,
        public readonly bool $all,
        public readonly ?string $district,
        public readonly ?string $buyerUpazila,
        public readonly array $big = [],
        public readonly bool $onBig = false,
        public readonly ?string $union = null,
        public readonly ?string $buyerUnion = null,
    ) {}

    public static function read(Request $request): self
    {
        $text = fn (string $key) => is_string($v = $request->query($key)) ? trim($v) : '';
        $list = fn (string $key) => array_filter((array) $request->query($key, []), is_string(...));
        $taka = function (string $key) use ($text): ?int {
            $value = BanglaInput::number($text($key));

            return is_numeric($value) ? (int) min(999999999, max(0, (int) $value)) : null;
        };
        $district = BuyerArea::district();
        $areas = array_values(array_intersect(array_unique($list('area')), array_keys(ShopCatalog::areas())));

        // An old address ("books") opens the category that stands for it now.
        $category = ShopCatalog::category($text('category'))['slug'] ?? null;
        $onBig = ShopCategories::isBig($category);

        $upazila = self::upazilaKey($text('upazila'), $areas);
        [$from, $in] = array_pad(explode(':', (string) $upazila, 2), 2, null);

        return new self(
            category: $category,
            words: mb_substr($text('q'), 0, 100),
            sort: in_array($text('sort'), ShopCatalog::sorts($district), true) ? $text('sort') : 'popular',
            min: $taka('min'),
            max: $taka('max'),
            areas: $areas,
            upazila: $upazila,
            kinds: array_values(array_intersect(SellerProfile::KINDS, $list('kind'))),
            all: $request->boolean('all'),
            district: $district,
            buyerUpazila: BuyerArea::upazila(),
            big: $onBig ? BigFilter::read($request) : [],
            onBig: $onBig,
            union: $upazila === null ? null : UnionPick::read($from, $in, $text('union'), $request->query('union_of')),
            buyerUnion: BuyerArea::union(),
        );
    }

    /** One page of what they find. */
    public function products(): LengthAwarePaginator
    {
        return ShopCatalog::search($this->category, $this->words, $this->forCatalog($this->all ? null : $this->district));
    }

    /** The same filters for the products in front (M21.03, batch 18): always only what reaches the buyer. @return array<string, mixed> */
    public function forFeatured(): array
    {
        return $this->forCatalog($this->district);
    }

    /** How many of the found products do not reach the buyer: left out, or greyed while all are shown. */
    public function notReaching(int $shown): int
    {
        return match (true) {
            $this->district === null => 0,
            $this->all => $shown - ShopCatalog::total($this->category, $this->words, $this->forCatalog($this->district)),
            default => ShopCatalog::total($this->category, $this->words, $this->forCatalog(null)) - $shown,
        };
    }

    /** How many more there are in the whole upazila than in the chosen union, counted as this list is. */
    public function moreInUpazila(int $shown): int
    {
        return $this->union === null ? 0
            : max(0, ShopCatalog::total($this->category, $this->words, ['union' => null] + $this->forCatalog($this->all ? null : $this->district)) - $shown);
    }

    /** The unions of the chosen upazila, to pick from. @return array<string, string> Bangla name => name in the page language */
    public function unions(): array
    {
        [$district, $upazila] = $this->place();

        return array_combine(Unions::names($district, $upazila), array_map(fn (string $name) => Unions::label($district, $upazila, $name), Unions::names($district, $upazila)));
    }

    /** The chosen union and upazila as the page writes them. @return array{union: string, upazila: string} */
    public function unionWords(): array
    {
        [$district, $upazila] = $this->place();

        return ['union' => Unions::label($district, $upazila, $this->union), 'upazila' => Upazilas::label($district, $upazila)];
    }

    /** Nothing chosen but the category and the words. */
    public function isPlain(): bool
    {
        return $this->min === null && $this->max === null && $this->areas === [] && $this->upazila === null && $this->kinds === [] && $this->big === [];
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
            'category' => $this->category, 'q' => $this->words, 'min' => $this->min, 'max' => $this->max,
            'area' => $this->areas, 'upazila' => $this->upazila, 'union' => $this->union, 'kind' => $this->kinds,
            'sort' => $this->sort === 'popular' ? null : $this->sort, 'all' => $this->all ? 1 : null,
        ] + array_replace(array_fill_keys(BigFilter::KEYS, null), $this->big), $change), fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /** @return array<string, mixed> as ShopCatalog::search() takes them */
    private function forCatalog(?string $reach): array
    {
        return [
            'sort' => $this->sort, 'min' => $this->min, 'max' => $this->max, 'areas' => $this->areas, 'upazila' => $this->upazila, 'union' => $this->union,
            'kinds' => $this->kinds, 'reach' => $reach, 'near' => $this->district === null ? null : [$this->district, $this->buyerUpazila, $this->buyerUnion],
        ] + ($this->big === [] ? [] : ['big' => $this->big]);
    }

    /** An upazila on its district's list; one outside the ticked districts would find nothing, so it is left out. */
    private static function upazilaKey(string $typed, array $areas): ?string
    {
        [$key, $name] = array_pad(explode(':', $typed, 2), 2, '');
        $district = Locations::district($key);

        return $district !== null && Upazilas::valid($key, $name) && ($areas === [] || in_array($district['en'], $areas, true)) ? $key.':'.Upazilas::current($key, $name) : null;
    }

    /** @return array{0: ?string, 1: ?string} district key and upazila */
    private function place(): array
    {
        return $this->upazila === null ? [null, null] : array_pad(explode(':', $this->upazila, 2), 2, null);
    }
}
