<?php

namespace App\Modules\AdReview\Support;

use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdPhoto;
use App\Modules\Classifieds\Support\AdCheck;
use App\Modules\Classifieds\Support\AdMarket;
use App\Modules\Classifieds\Support\AdPhotos;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdText;
use App\Modules\Sellers\Support\WordMatch;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * M80.07 What the server finds by itself in an ad that was just sent, for the
 * admin who looks at it. Nothing here refuses an ad; but one with anything in
 * the list never goes live by itself. Kept in ads.flags as it was found.
 *
 *     word        a word to look at first          {word}
 *     photo_other a picture of somebody else's ad  {number, exact, more}
 *     same_title  the person sent the same lately  {number, exact}
 *     same_photo  a picture of theirs again        {number, exact}
 *     price_low, price_high  far from the middle   {middle, percent, count}
 *     contact     a number or link hidden in words
 *     name        a number typed into the name
 *     photo_look  small, blurred, screenshot       {warnings}
 *     reports     people reported it before        {count}
 *
 * Added by hand (batch 20).
 */
final class AdFlags
{
    /** So many words of two titles in common (of all words of both) make them nearly the same. */
    private const NEARLY = 0.7;

    /** @return list<array<string, mixed>> */
    public static function of(Ad $ad): array
    {
        $photos = $ad->photos()->get();

        return array_values(array_filter([
            self::word($ad),
            self::photoOther($ad),
            self::sameTitle($ad),
            self::samePhoto($ad, $photos),
            self::price($ad),
            SpokenNumber::in(AdCheck::words($ad)) ? ['key' => 'contact'] : null,
            self::name($ad),
            self::look($photos),
            self::reports($ad),
        ]));
    }

    /** One of them in plain words. @param array<string, mixed> $flag */
    public static function words(array $flag): string
    {
        $key = (string) ($flag['key'] ?? '');

        return (string) match ($key) {
            'word' => __('ad_review.flags.word', ['word' => (string) ($flag['word'] ?? '')]),
            'photo_other', 'same_title', 'same_photo' => __('ad_review.flags.'.$key.(($flag['exact'] ?? false) ? '' : '_like'), ['number' => (string) ($flag['number'] ?? '')])
                .(($more = (int) ($flag['more'] ?? 0)) > 0 ? ' '.__('ad_review.flags.more', ['count' => Display::number($more)]) : ''),
            'price_low', 'price_high' => __('ad_review.flags.'.$key, ['middle' => AdMarket::taka((int) ($flag['middle'] ?? 0)), 'percent' => Display::number((int) ($flag['percent'] ?? 0)), 'count' => Display::number((int) ($flag['count'] ?? 0))]),
            'photo_look' => collect((array) ($flag['warnings'] ?? []))->map(fn ($w) => __('classifieds.photo.warnings.'.$w))->join(' '),
            'reports' => __('ad_review.flags.reports', ['count' => Display::number((int) ($flag['count'] ?? 0))]),
            'contact', 'name' => __('ad_review.flags.'.$key),
            default => '',
        };
    }

    /** Titles that say the same: the same words in any order, or nearly all of them. */
    public static function alike(string $one, string $two): ?string
    {
        $clean = fn (string $t) => trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', WordMatch::clean($t)));
        [$one, $two] = [$clean($one), $clean($two)];

        if ($one === '' || $two === '') {
            return null;
        }

        if (str_replace(' ', '', $one) === str_replace(' ', '', $two)) {
            return 'exact';
        }

        [$a, $b] = [array_unique(explode(' ', $one)), array_unique(explode(' ', $two))];
        $both = count(array_intersect($a, $b));

        return $both / (count($a) + count($b) - $both) >= self::NEARLY ? 'nearly' : null;
    }

    // -------------------------------------------------------------- inside

    /** @return array<string, mixed>|null */
    private static function word(Ad $ad): ?array
    {
        return $ad->check_word === null ? null : ['key' => 'word', 'word' => $ad->check_word];
    }

    /** What AdPhotos::match() has just written. @return array<string, mixed>|null */
    private static function photoOther(Ad $ad): ?array
    {
        $found = AdPhotos::others($ad)->flatten(1)->sortByDesc('exact')->unique(fn (array $r) => $r['ad']->getKey())->values();

        return $found->isEmpty() ? null : ['key' => 'photo_other', 'number' => (string) $found[0]['ad']->number, 'exact' => (bool) $found[0]['exact'], 'more' => $found->count() - 1];
    }

    /** @return array<string, mixed>|null */
    private static function sameTitle(Ad $ad): ?array
    {
        $near = null;

        foreach (Ad::query()->sent()->where('user_id', $ad->user_id)->whereKeyNot($ad->getKey())->where('submitted_at', '>', self::since())->orderByDesc('submitted_at')->limit(200)->get(['id', 'number', 'title']) as $other) {
            $how = self::alike((string) $ad->title, (string) $other->title);

            if ($how === 'exact') {
                return ['key' => 'same_title', 'number' => (string) $other->number, 'exact' => true];
            }

            $near ??= $how === null ? null : ['key' => 'same_title', 'number' => (string) $other->number, 'exact' => false];
        }

        return $near;
    }

    /** @param Collection<int, AdPhoto> $photos @return array<string, mixed>|null */
    private static function samePhoto(Ad $ad, Collection $photos): ?array
    {
        $most = (int) AdSettings::get('look_distance');
        $near = null;

        foreach ($photos as $photo) {
            $distance = $photo->look_hash === null ? '64' : "coalesce(bit_count(('x' || ad_photos.look_hash)::bit(64) # ('x' || ?)::bit(64)), 64)";
            $binds = $photo->look_hash === null ? [] : [$photo->look_hash];
            $other = AdPhoto::query()->join('ads', 'ads.id', '=', 'ad_photos.ad_id')->where('ads.user_id', $ad->user_id)->where('ads.id', '!=', $ad->getKey())->where('ads.state', '!=', Ad::DRAFT)
                ->where('ads.submitted_at', '>', self::since())->where(fn ($q) => $q->where('ad_photos.file_hash', $photo->file_hash)->orWhereRaw($distance.' <= ?', [...$binds, $most]))
                ->orderByRaw('(ad_photos.file_hash = ?) desc', [$photo->file_hash])->orderByDesc('ads.submitted_at')->first(['ads.number as number', 'ad_photos.file_hash']);

            if ($other !== null && $other->file_hash === $photo->file_hash) {
                return ['key' => 'same_photo', 'number' => (string) $other->number, 'exact' => true];
            }

            $near ??= $other === null ? null : ['key' => 'same_photo', 'number' => (string) $other->number, 'exact' => false];
        }

        return $near;
    }

    /** @return array<string, mixed>|null */
    private static function price(Ad $ad): ?array
    {
        $range = AdMarket::of($ad);

        if ($range === null || $range['middle'] <= 0 || $ad->price_paisa === null) {
            return null;
        }

        $percent = intdiv($ad->price_paisa * 100, $range['middle']);
        $key = match (true) {
            $percent < (int) AdSettings::get('price_low') => 'price_low',
            $percent > (int) AdSettings::get('price_high') => 'price_high',
            default => null,
        };

        return $key === null ? null : ['key' => $key, 'middle' => $range['middle'], 'percent' => $percent, 'count' => $range['count']];
    }

    /** @return array<string, mixed>|null */
    private static function name(Ad $ad): ?array
    {
        $name = (string) BanglaInput::digits((string) $ad->contact_name);

        return preg_match_all('/\d/', $name) >= 5 || AdText::hasContact($name) || SpokenNumber::in($name) ? ['key' => 'name'] : null;
    }

    /** @param Collection<int, AdPhoto> $photos @return array<string, mixed>|null */
    private static function look(Collection $photos): ?array
    {
        $warnings = $photos->flatMap(fn (AdPhoto $p) => (array) $p->warnings)->unique()->values()->all();

        return $warnings === [] ? null : ['key' => 'photo_look', 'warnings' => $warnings];
    }

    /** @return array<string, mixed>|null */
    private static function reports(Ad $ad): ?array
    {
        $count = AdReports::openOf($ad);

        return $count === 0 ? null : ['key' => 'reports', 'count' => $count];
    }

    private static function since(): Carbon
    {
        return now()->subDays((int) AdSettings::get('same_days'));
    }
}
