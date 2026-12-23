<?php

namespace App\Modules\Committees\Support;

use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\CommunityPeople\Support\People;

/** M48.01 Posts of a committee: keys of config hisabdali.community.posts with their names in lang committees.posts, or own words. They give no rights in the software. Added by hand (batch 29). */
final class Posts
{
    /** @return array<string, string> key => name */
    public static function options(?string $locale = null): array
    {
        return array_combine($keys = array_values((array) CommunitySettings::get('posts')), array_map(fn (string $k) => self::label($k, $locale), $keys));
    }

    public static function label(string $post, ?string $locale = null): string
    {
        return in_array($post, (array) CommunitySettings::get('posts'), true) ? (string) __('committees.posts.'.$post, [], $locale) : $post;
    }

    /** What is kept: own words that are the name of a known post are that post. */
    public static function keep(?string $post, ?string $words): string
    {
        $words = trim((string) $words);

        if ($words === '') {
            return in_array($post, (array) CommunitySettings::get('posts'), true) ? (string) $post : '';
        }

        foreach (['bn', 'en'] as $locale) {
            foreach (self::options($locale) as $key => $label) {
                if (People::flat($label) === People::flat($words)) {
                    return $key;
                }
            }
        }

        return mb_substr($words, 0, 60);
    }

    /** One person usually holds it. */
    public static function single(string $post): bool
    {
        return in_array($post, (array) CommunitySettings::get('single_posts'), true);
    }

    /** Where the post stands in the list of the committee; own words after the known ones, plain members last. */
    public static function place(string $post): int
    {
        $keys = array_values((array) CommunitySettings::get('posts'));
        $at = array_search($post, $keys, true);

        return $at === false ? count($keys) * 10 - 5 : ($at + 1) * 10;
    }
}
