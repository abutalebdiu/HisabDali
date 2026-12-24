<?php

namespace App\Modules\MosqueAssets\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Assets\Support\AreaUnits;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueAssets\Models\MosqueAsset;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M48.07 Reading the assets of a mosque with the rows beside them, and what each brought in. Added by hand (batch 30). */
final class AssetsBook
{
    /** Assets of M33 but for animals. @return Builder<Asset> */
    public static function query(Business $business, ?string $group = null): Builder
    {
        return Asset::query()->withoutGlobalScope('business')->where('assets.business_id', $business->getKey())->whereNotIn('assets.asset_type', ['animal', 'animal_group'])
            ->when($group === 'places', fn (Builder $q) => $q->whereIn('assets.asset_type', MosqueAsset::PLACES))->when($group === 'things', fn (Builder $q) => $q->whereNotIn('assets.asset_type', MosqueAsset::PLACES));
    }

    /** Name, code, mouza, dag, khatian, deed, who uses it; Bangla digits match English ones. */
    public static function search(Builder $query, string $term): Builder
    {
        if (($term = trim($term)) === '') {
            return $query;
        }

        $like = fn (string $v) => '%'.addcslashes(mb_strtolower($v), '%_\\').'%';
        [$words, $digits] = [$like($term), $like((string) BanglaInput::digits($term))];

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(assets.name) like ?', [$words])->orWhereRaw('lower(assets.code) like ?', [$digits])
            ->orWhereIn('assets.id', MosqueAsset::query()->withoutGlobalScope('business')->select('asset_id')->where(function ($m) use ($words, $digits) {
                foreach (['mouza' => $words, 'used_by' => $words, 'came_by' => $words, 'kept_at' => $words, 'dag' => $digits, 'khatian' => $digits, 'deed_no' => $digits, 'waqf_no' => $digits] as $column => $value) {
                    $m->orWhereRaw("lower({$column}) like ?", [$value]);
                }
            })));
    }

    /** The rows of these assets; an asset added in M33 has none yet. @param iterable<Asset> $assets @return Collection<string, MosqueAsset> */
    public static function rows(iterable $assets): Collection
    {
        return MosqueAsset::query()->withoutGlobalScope('business')->whereIn('asset_id', collect($assets)->map(fn (Asset $a) => (string) $a->getKey())->all())->get()->keyBy(fn (MosqueAsset $m) => (string) $m->asset_id);
    }

    /** The row of one asset, an empty one when nothing was written. */
    public static function row(Asset $asset): MosqueAsset
    {
        return self::rows([$asset])->first() ?? (new MosqueAsset)->forceFill(['asset_id' => $asset->getKey(), 'business_id' => $asset->business_id]);
    }

    /** What came in for each asset between two days, on any heading of income. @param list<string>|null $assetIds @return array<string, int> asset id => paisa */
    public static function income(Business $business, string $from, string $until, ?array $assetIds = null): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('a.account_type', 'income')->where('l.is_closing', false)->whereNotNull('l.asset_id')
            ->when($assetIds !== null, fn ($q) => $q->whereIn('l.asset_id', $assetIds))->whereBetween('l.entry_date', [$from, $until])->groupBy('l.asset_id')
            ->selectRaw('l.asset_id, sum(l.credit - l.debit) as n')->pluck('n', 'asset_id')->map(fn ($n) => (int) $n)->filter()->all();
    }

    /** Vouchers that brought income of an asset, the last ones first. @return Collection<int, Voucher> */
    public static function incomes(Asset $asset, int $limit): Collection
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $asset->business_id)->where('voucher_type', 'income')->where('status', Voucher::POSTED)
            ->where(fn ($q) => $q->where('asset_id', $asset->getKey())->orWhereHas('lines', fn ($l) => $l->withoutGlobalScope('business')->where('asset_id', $asset->getKey())))->orderByDesc('voucher_date')->orderByDesc('created_at')->limit($limit)->get();
    }

    /** What the rent agreed now comes to in this calendar year; null without one. */
    public static function agreed(MosqueAsset $row, ?string $today = null): ?int
    {
        if ($row->rent_paisa === null) {
            return null;
        }

        $year = CarbonImmutable::parse($today ?? now('Asia/Dhaka')->toDateString())->year;
        $from = $row->rent_from;

        if ($from !== null && $from->year > $year) {
            return 0;
        }

        return $row->rent_per === 'year' ? $row->rent_paisa : $row->rent_paisa * ($from !== null && $from->year === $year ? 13 - $from->month : 12);
    }

    /** "৳২,০০০ মাসে". */
    public static function rentWords(MosqueAsset $row, ?string $locale = null): string
    {
        return $row->rent_paisa === null ? '' : (string) __('mosque_assets.rent.'.$row->rent_per, ['sum' => Money::show($row->rent_paisa)], $locale);
    }

    public static function area(Asset $asset, Business $business): string
    {
        return $asset->areaDec() === null ? '' : AreaUnits::show($asset->areaDec(), $business);
    }

    /** Things nobody looked at for a year, or never. @param iterable<Asset> $things @param Collection<string, MosqueAsset> $rows */
    public static function notLooked(iterable $things, Collection $rows): int
    {
        $since = CarbonImmutable::now('Asia/Dhaka')->subMonths((int) AssetsSettings::get('look_months'))->toDateString();

        return collect($things)->filter(fn (Asset $a) => ($day = ($rows[(string) $a->getKey()] ?? null)?->looked_on?->toDateString()) === null || $day < $since)->count();
    }

    /** One line about an asset for a list. */
    public static function line(Asset $asset, ?MosqueAsset $row, Business $business): string
    {
        return $row === null ? self::area($asset, $business) : implode(' · ', array_filter(MosqueAsset::isPlace((string) $asset->asset_type)
            ? [self::area($asset, $business), $row->mouza ? __('mosque_assets.short.mouza', ['v' => $row->mouza]) : null, $row->dag ? __('mosque_assets.short.dag', ['v' => Display::digits($row->dag)]) : null, $row->used_for ? __('mosque_assets.uses.'.$row->used_for) : null, $row->used_by]
            : [$row->pieces !== null ? __('mosque_assets.short.pieces', ['n' => Display::number((string) $row->pieces)]) : null, $row->kept_at, $row->condition ? __('mosque_assets.conditions.'.$row->condition) : null]));
    }
}
