<?php

namespace App\Modules\AdSearches\Support;

use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdWords;
use App\Modules\Sellers\Support\WordMatch;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M80.15 Lays the ads that are new beside all kept searches, in one
 * statement of the database for each heap of ads, however many searches
 * there are. The conditions are those of AdFilters::apply() and
 * AdWords::filter(); the test AdSearchMatchTest holds the two together, so
 * a change there needs the same change here.
 *
 *  - words: each different word of all searches is looked for in the few new
 *    ads here in PHP (the names of categories, brands and places as AdWords
 *    reads them); the database gets the list "word, ad";
 *  - never the person's own ad, nor one between two of whom one has blocked
 *    the other or HisabDali has stopped one; never to an account that is shut;
 *  - only ads that went live since the search was kept or switched on.
 *
 * Added by hand (batch 24).
 */
final class AdSearchMatch
{
    /** Ads laid beside the searches at once. */
    private const HEAP = 200;

    /** @return int how many ads were new */
    public static function run(int $heaps = 25): int
    {
        $done = 0;

        for ($i = 0; $i < $heaps; $i++) {
            $ads = Ad::query()->shown()->whereRaw('ads.search_live_at IS DISTINCT FROM ads.live_at')->orderBy('ads.live_at')->orderBy('ads.id')
                ->with(['brand', 'brandModel'])->limit(self::HEAP)->get();

            if ($ads->isEmpty()) {
                break;
            }

            DB::transaction(function () use ($ads) {
                self::find($ads);
                self::seen($ads);
            });
            $done += $ads->count();
        }

        return $done;
    }

    /** Nobody is told of what is live now (searches are switched off). */
    public static function skip(): void
    {
        DB::update("UPDATE ads SET search_live_at = live_at WHERE state = 'live' AND search_live_at IS DISTINCT FROM live_at");
    }

    /** Writes what fits. @param Collection<int, Ad> $ads @return int pairs found now */
    public static function find(Collection $ads): int
    {
        $ids = $ads->map(fn (Ad $a) => (string) $a->getKey())->values()->all();
        $verified = Ad::verifiedSql();

        return DB::affectingStatement(<<<SQL
            WITH fresh AS (
                SELECT ads.id, ads.user_id, ads.business_id, ads.ad_category_id, c.parent_id AS main_id, ads.district, ads.upazila, ads.price_paisa, ads.condition, ads.details, ads.live_at,
                    b.name_en AS brand, lower(ads.brand_name) AS brand_name, m.name AS model, lower(ads.model_name) AS model_name, {$verified} AS verified
                FROM ads LEFT JOIN ad_categories c ON c.id = ads.ad_category_id LEFT JOIN ad_brands b ON b.id = ads.ad_brand_id LEFT JOIN ad_models m ON m.id = ads.ad_model_id
                WHERE ads.id IN (SELECT jsonb_array_elements_text(CAST(? AS jsonb))::uuid)
            ), worded AS (
                SELECT x.word, x.ad_id FROM jsonb_to_recordset(CAST(? AS jsonb)) AS x(word text, ad_id uuid)
            ), pairs AS (
                SELECT s.id AS search_id, w.ad_id FROM ad_searches s CROSS JOIN LATERAL jsonb_array_elements_text(s.words) AS k(word) JOIN worded w ON w.word = k.word
                WHERE s.is_on GROUP BY s.id, w.ad_id HAVING count(*) = jsonb_array_length(s.words)
                UNION ALL
                SELECT s.id, a.id FROM fresh a JOIN ad_searches s ON s.ad_category_id IN (a.ad_category_id, a.main_id) WHERE s.is_on AND s.words = '[]'::jsonb
            )
            INSERT INTO ad_search_hits (id, ad_search_id, user_id, ad_id, found_at)
            SELECT gen_random_uuid(), s.id, s.user_id, a.id, ?
            FROM pairs p JOIN ad_searches s ON s.id = p.search_id JOIN fresh a ON a.id = p.ad_id JOIN users u ON u.id = s.user_id AND u.status = 'active'
            WHERE a.user_id <> s.user_id AND a.live_at >= s.from_at
                AND (s.ad_category_id IS NULL OR s.ad_category_id IN (a.ad_category_id, a.main_id))
                AND (s.districts = '[]'::jsonb OR jsonb_exists(s.districts, a.district))
                AND (s.upazila IS NULL OR s.upazila = a.upazila)
                AND (s.min_paisa IS NULL OR a.price_paisa >= s.min_paisa) AND (s.max_paisa IS NULL OR a.price_paisa <= s.max_paisa)
                AND (s.given_by IS NULL OR (s.given_by = 'person') = (a.business_id IS NULL))
                AND (NOT s.verified OR a.verified)
                AND (s.condition IS NULL OR s.condition = a.condition)
                AND (s.brand IS NULL OR s.brand = a.brand OR lower(s.brand) = a.brand_name)
                AND (s.model IS NULL OR s.model = a.model OR lower(s.model) = a.model_name)
                AND a.details @> s.same
                AND NOT EXISTS (
                    SELECT 1 FROM jsonb_each(s.ranges) AS r(key, val)
                    CROSS JOIN LATERAL (SELECT CASE WHEN a.details->>r.key ~ '^[0-9]+(\\.[0-9]+)?$' THEN (a.details->>r.key)::numeric END AS figure) f
                    WHERE f.figure IS NULL OR f.figure < (r.val->>'from')::numeric OR f.figure > (r.val->>'to')::numeric
                )
                AND NOT EXISTS (
                    SELECT 1 FROM ad_chat_blocks k
                    WHERE (k.user_id = s.user_id AND (k.by_id IS NULL OR k.by_id = a.user_id)) OR (k.user_id = a.user_id AND (k.by_id IS NULL OR k.by_id = s.user_id))
                )
            ON CONFLICT (ad_search_id, ad_id) DO NOTHING
            SQL, [json_encode($ids), json_encode(self::words($ads), JSON_UNESCAPED_UNICODE), now()]);
    }

    // -------------------------------------------------------------- inside

    /** They were laid beside the searches as they were read here; one that went live anew meanwhile is new again. @param Collection<int, Ad> $ads */
    private static function seen(Collection $ads): void
    {
        $rows = $ads->map(fn (Ad $a) => ['id' => (string) $a->getKey(), 'at' => $a->getRawOriginal('live_at')])->values()->all();
        DB::update('UPDATE ads SET search_live_at = x.at FROM jsonb_to_recordset(CAST(? AS jsonb)) AS x(id uuid, at timestamp) WHERE ads.id = x.id', [json_encode($rows)]);
    }

    /** Which words of the searches stand in which of these ads. @param Collection<int, Ad> $ads @return list<array{word: string, ad_id: string}> */
    private static function words(Collection $ads): array
    {
        $words = DB::table('ad_searches')->where('is_on', true)->selectRaw('DISTINCT jsonb_array_elements_text(words) AS word')->pluck('word')->map(strval(...))->all();

        if ($words === []) {
            return [];
        }

        $known = array_intersect_key(AdWords::known(), $ads->pluck('ad_category_id')->flip()->all());
        $upazilas = $ads->pluck('upazila')->filter()->unique()->flip()->all();
        $names = [];

        foreach (array_merge(...array_values(Upazilas::all())) as $u) {
            isset($upazilas[$u[0]]) && $names[$u[0]] = [...$names[$u[0]] ?? [], WordMatch::clean($u[0]), WordMatch::clean($u[1])];
        }

        // Each ad as AdWords looks at it: what the words may stand in, and the names a word may begin.
        $looks = $ads->map(function (Ad $ad) use ($names) {
            $district = Locations::district($ad->district);

            return [
                'id' => (string) $ad->getKey(), 'category' => (string) $ad->ad_category_id,
                'text' => implode("\n", array_map(self::plain(...), [$ad->title, $ad->brand_name, $ad->model_name, $ad->area]))
                    ."\n".mb_strtolower((string) $ad->brandModel?->name)."\n".($ad->brand === null ? '' : WordMatch::clean($ad->brand->name_bn.' '.$ad->brand->name_en)),
                'places' => [...($district === null ? [] : [WordMatch::clean($district['bn']), WordMatch::clean($district['en'])]), ...($names[(string) $ad->upazila] ?? [])],
            ];
        })->all();
        $out = [];

        foreach ($words as $word) {
            // Only where the letters are there at all is it worth looking for the whole word.
            $near = array_filter($known, fn (array $c) => in_array($word, $c['words'], true) || str_contains($c['names'], $word) || str_contains($word, '-'));
            $in = $near === [] ? [] : array_flip(AdWords::categoriesOf($word, $near));
            $place = mb_strlen($word) >= 4;

            foreach ($looks as $look) {
                if (isset($in[$look['category']]) || str_contains($look['text'], $word) || ($place && array_filter($look['places'], fn (string $n) => str_starts_with($n, $word)) !== [])) {
                    $out[] = ['word' => $word, 'ad_id' => $look['id']];
                }
            }
        }

        return $out;
    }

    /** As the database reads the column in AdWords: small letters, English digits, no invisible joiners. */
    private static function plain(?string $text): string
    {
        return strtr(mb_strtolower((string) $text), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9', "\u{200C}" => '', "\u{200D}" => '']);
    }
}
