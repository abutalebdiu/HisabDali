<?php

namespace App\Modules\AdRatings\Support;

use App\Modules\AdRatings\Models\AdRating;
use App\Modules\AdRatings\Models\AdRatingSum;
use Illuminate\Support\Facades\DB;

/**
 * M80.15 The added stars of people who post ads, counted again from the
 * opinions at every change under one lock for each person. Lists of ads
 * load them with one question (Ad::posterStars in AdCatalog::WITH). The
 * stars of a hidden opinion stay in the average, unless it was about
 * another matter. Added by hand (batch 24).
 */
final class AdRatingSums
{
    /** Only inside a transaction, before any opinion about this person is read to be changed. */
    public static function lock(string $posterId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ad_ratings.'.$posterId]);
    }

    /** The caller holds lock(). */
    public static function work(string $posterId): void
    {
        $out = AdRating::NOT_COUNTED;
        $in = '(hidden_reason is null or hidden_reason not in ('.implode(', ', array_fill(0, count($out), '?')).'))';
        $rows = AdRating::query()->toBase()->where('poster_id', $posterId)->selectRaw('count(*) filter (where hidden_at is not null) as hidden')
            ->selectRaw("count(*) filter (where {$in}) as ratings", $out)->selectRaw("coalesce(sum(stars) filter (where {$in}), 0) as stars", $out);

        foreach (range(1, 5) as $n) {
            $rows->selectRaw("count(*) filter (where stars = {$n} and {$in}) as s{$n}", $out);
        }

        $row = AdRatingSum::query()->find($posterId) ?? new AdRatingSum;
        $row->forceFill(['user_id' => $posterId] + array_map(intval(...), (array) $rows->first()))->save();
    }

    public static function of(string $posterId): AdRatingSum
    {
        return AdRatingSum::query()->find($posterId) ?? new AdRatingSum;
    }
}
