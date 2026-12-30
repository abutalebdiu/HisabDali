<?php

namespace App\Modules\AdSearches\Support;

use App\Models\User;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\AdSearches\Models\AdSearch;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdField;
use App\Modules\Classifieds\Support\AdCatalog;
use App\Modules\Classifieds\Support\AdFilters;
use App\Modules\Classifieds\Support\AdMarket;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdTree;
use App\Modules\Classifieds\Support\OptionLines;
use App\Modules\Storefront\Support\ShopWords;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M80.15 Searches of the ads that somebody keeps: the only writer of
 * ad_searches besides the job (AdSearchNews). What is kept is what AdFilters
 * read from the address of the list, with the place written out, so that the
 * same search always finds the same. It needs a category or words, one
 * person keeps so many, and one that nobody opens for search_days ends by
 * itself (told before). Whose it is says mine(). Added by hand (batch 24).
 */
final class AdSearches
{
    public static function mine(User $user, string $id): AdSearch
    {
        return AdSearch::query()->where('user_id', $user->getKey())->with('category')->findOrFail($id);
    }

    /** @return Collection<int, AdSearch> with "fresh" (new since the last visit), "found" and "last_ad" (the newest that everybody still sees) */
    public static function list(User $user): Collection
    {
        $rows = AdSearch::query()->where('user_id', $user->getKey())->with('category')->orderByDesc('created_at')->orderByDesc('id')->get();
        $ids = $rows->modelKeys();
        $sums = DB::table('ad_search_hits as h')->join('ad_searches as s', 's.id', '=', 'h.ad_search_id')->whereIn('s.id', $ids)->groupBy('s.id')
            ->selectRaw('s.id, count(*) as found, count(*) filter (where h.found_at > s.visited_at) as fresh')->get()->keyBy('id');
        $last = DB::table('ad_search_hits')->whereIn('ad_search_id', $ids)->whereIn('ad_id', Ad::query()->shown()->select('ads.id'))
            ->selectRaw('distinct on (ad_search_id) ad_search_id, ad_id, found_at')->orderBy('ad_search_id')->orderByDesc('found_at')->orderByDesc('id')->get()->keyBy('ad_search_id');
        $ads = Ad::query()->with('photos')->findMany($last->pluck('ad_id')->all())->keyBy(fn (Ad $a) => (string) $a->getKey());

        return $rows->each(function (AdSearch $s) use ($sums, $last, $ads) {
            $id = (string) $s->getKey();
            $s->setAttribute('found', (int) ($sums[$id]->found ?? 0))->setAttribute('fresh', (int) ($sums[$id]->fresh ?? 0));
            $s->setRelation('last_ad', isset($last[$id]) ? $ads->get((string) $last[$id]->ad_id) : null);
        });
    }

    public static function count(User $user): int
    {
        return AdSearch::query()->where('user_id', $user->getKey())->count();
    }

    /** New ads for this person that they have not looked at. */
    public static function fresh(User $user): int
    {
        return DB::table('ad_search_hits as h')->join('ad_searches as s', 's.id', '=', 'h.ad_search_id')->where('s.user_id', $user->getKey())->where('s.is_on', true)
            ->whereColumn('h.found_at', '>', 's.visited_at')->distinct()->count('h.ad_id');
    }

    /** What stands in the address of a list or in the form, read as the list reads it. @param array<string, mixed> $typed */
    public static function read(array $typed): AdFilters
    {
        $in = is_string($typed['in'] ?? null) ? $typed['in'] : null;
        // Without a place the list takes the reader's own; a kept search says its place.
        $typed += ['district' => 'all'];

        return AdFilters::read(Request::create('/', 'GET', $typed), $in === null ? null : AdTree::pick($in));
    }

    /** The search as it goes into an address, the place always written out. @return array<string, mixed> */
    public static function address(AdFilters $filters): array
    {
        return $filters->query([
            'district' => $filters->division !== null ? 'division:'.$filters->division : ($filters->district ?? 'all'), 'sort' => null,
        ]);
    }

    public static function mayKeep(AdFilters $filters): bool
    {
        return (bool) AdSettings::get('searches_on') && ($filters->category !== null || ShopWords::split($filters->words) !== []);
    }

    /** The SMS can be asked for: the admin has it on, and the number is proved. */
    public static function smsOffered(User $user): bool
    {
        return (bool) AdSettings::get('sms_search') && $user->mobile_verified_at !== null && CodeSms::ready();
    }

    /**
     * Keeps a search; the same one again is the one that is there, switched on.
     *
     * @return array{0: AdSearch, 1: bool} the search, and whether it is new
     *
     * @throws AdSearchException off, wide, many
     */
    public static function keep(User $user, AdFilters $filters, ?string $name, string $how, bool $sms): array
    {
        if (! AdSettings::get('searches_on')) {
            throw new AdSearchException('off');
        }

        if (! self::mayKeep($filters)) {
            throw new AdSearchException('wide');
        }

        $address = self::address($filters);
        $hash = sha1($filters->category?->getKey().'|'.mb_strtolower((string) json_encode($address, JSON_UNESCAPED_UNICODE)));

        return DB::transaction(function () use ($user, $filters, $name, $how, $sms, $address, $hash) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ad_searches.'.$user->getKey()]);
            $row = AdSearch::query()->where('user_id', $user->getKey())->where('query_hash', $hash)->lockForUpdate()->first();
            $new = $row === null;

            if ($new) {
                $most = (int) AdSettings::get('searches_max');

                if (self::count($user) >= $most) {
                    throw new AdSearchException('many', ['max' => Display::number($most)]);
                }

                $row = (new AdSearch)->forceFill(['user_id' => $user->getKey(), 'query' => $address, 'query_hash' => $hash] + self::columns($filters));
            }

            $row->forceFill(['name' => self::name($name, $filters), 'how' => $how, 'with_sms' => $sms && self::smsOffered($user), 'visited_at' => now(), 'warned_at' => null]);

            // One that is there and on goes on counting from where it was.
            if ($new || ! $row->is_on) {
                $row->forceFill(['is_on' => true, 'ended_at' => null, 'from_at' => now()]);
            }

            $row->save();

            return [$row->refresh(), $new];
        });
    }

    /** Another name, or another way to hear. */
    public static function change(AdSearch $search, User $user, ?string $name, string $how, bool $sms): void
    {
        self::move($search, fn (AdSearch $row) => $row->forceFill([
            'name' => self::name($name, self::filters($row)), 'how' => $how,
            // While the admin has the SMS off nobody sees the box: the wish stays as it was.
            'with_sms' => self::smsOffered($user) ? $sms : $row->with_sms,
        ]));
    }

    /** On again counts from now: what came in between is not told late. */
    public static function set(AdSearch $search, bool $on): void
    {
        if ($on && ! AdSettings::get('searches_on')) {
            throw new AdSearchException('off');
        }

        self::move($search, function (AdSearch $row) use ($on) {
            if ($row->is_on !== $on) {
                $row->forceFill($on ? ['is_on' => true, 'from_at' => now(), 'visited_at' => now(), 'warned_at' => null, 'ended_at' => null] : ['is_on' => false]);
                DB::table('ad_search_hits')->where('ad_search_id', $row->getKey())->whereNull('told_at')->update(['told_at' => now()]);
            }
        });
    }

    /** The person opened it, or said that it shall go on. */
    public static function visited(AdSearch $search): void
    {
        self::move($search, fn (AdSearch $row) => $row->forceFill(['visited_at' => now(), 'warned_at' => null]));
    }

    public static function delete(AdSearch $search): void
    {
        AdSearch::query()->whereKey($search->getKey())->delete();
    }

    /** M01.05 The account is deleted. */
    public static function forget(string $userId): void
    {
        AdSearch::query()->where('user_id', $userId)->delete();
        DB::table('ad_sms')->where('user_id', $userId)->where('event', 'search')->delete();
    }

    /** The day from which it ends by itself. */
    public static function endsOn(AdSearch $search): Carbon
    {
        return $search->visited_at->copy()->addDays((int) AdSettings::get('search_days'));
    }

    // ------------------------------------------------------ what it looks for

    public static function filters(AdSearch $search): AdFilters
    {
        // The category itself, also one that takes no new ads any more.
        return AdFilters::read(Request::create('/', 'GET', (array) $search->query + ['district' => 'all']), $search->category);
    }

    /** The list with these filters; null when its category has no page any more. */
    public static function url(AdSearch $search): ?string
    {
        $address = self::address(self::filters($search));

        if ($search->category === null) {
            // Without one of these words /ads is the front page of the ads.
            return route('ads.index', $address + ['sort' => 'new']);
        }

        return AdTree::pick($search->category->key) === null && AdCatalog::closing($search->category->key) === null ? null : route('ads.category', [$search->category->key] + $address);
    }

    /** What is looked for, piece by piece, in the language of the page. @return list<string> */
    public static function says(AdFilters $filters): array
    {
        $out = [
            $filters->category?->label(),
            $filters->words === '' ? null : '"'.$filters->words.'"',
            $filters->placeLabel() ?? (string) __('ads_public.place.whole'),
            match (true) {
                $filters->min !== null && $filters->max !== null => (string) __('ad_search.says.between', ['min' => self::taka($filters->min), 'max' => self::taka($filters->max)]),
                $filters->min !== null => (string) __('ad_search.says.from', ['min' => self::taka($filters->min)]),
                $filters->max !== null => (string) __('ad_search.says.to', ['max' => self::taka($filters->max)]),
                default => null,
            },
            $filters->by === null ? null : (string) __('ads_public.filter.'.$filters->by),
            $filters->verified ? (string) __('ad_search.says.verified') : null,
            $filters->condition === null ? null : OptionLines::label(AdTree::conditions($filters->category)[$filters->condition]),
            $filters->brand === null ? null : (AdFilters::brandOptions($filters->category)[$filters->brand] ?? $filters->brand),
            $filters->model,
        ];

        foreach ($filters->fields as $field) {
            /** @var AdField $field */
            $value = $filters->details[$field->key] ?? null;

            if (is_string($value)) {
                $out[] = $field->label().': '.$field->show($value);
            } elseif ($value !== null) {
                $out[] = $field->label().': '.implode(' – ', array_map(fn ($n) => $n === null ? '…' : Display::digits((string) $n), [$value['from'], $value['to']]));
            }
        }

        return array_values(array_filter($out, fn ($s) => $s !== null && $s !== ''));
    }

    // -------------------------------------------------------------- inside

    /** The search taken apart for AdSearchMatch. @return array<string, mixed> */
    private static function columns(AdFilters $f): array
    {
        return [
            'ad_category_id' => $f->category?->getKey(), 'words' => ShopWords::split($f->words), 'districts' => $f->districts(), 'upazila' => $f->upazila, 'union_name' => $f->union,
            'min_paisa' => $f->min === null ? null : $f->min * 100, 'max_paisa' => $f->max === null ? null : $f->max * 100, 'given_by' => $f->by, 'verified' => $f->verified,
            'condition' => $f->condition, 'brand' => $f->brand, 'model' => $f->model,
            'same' => array_filter($f->details, is_string(...)), 'ranges' => array_filter($f->details, is_array(...)),
        ];
    }

    /** The person's own name for it, else what it looks for. */
    private static function name(?string $typed, AdFilters $filters): string
    {
        return filled($typed) ? mb_substr(trim((string) $typed), 0, 60) : self::suggest($filters);
    }

    public static function suggest(AdFilters $filters): string
    {
        return mb_substr(implode(', ', array_slice(self::says($filters), 0, 3)), 0, 60);
    }

    private static function taka(int $taka): string
    {
        return AdMarket::taka($taka * 100);
    }

    private static function move(AdSearch $search, callable $do): void
    {
        DB::transaction(function () use ($search, $do) {
            $row = AdSearch::query()->whereKey($search->getKey())->with('category')->lockForUpdate()->firstOrFail();
            $do($row);
            $row->save();
        });
    }
}
