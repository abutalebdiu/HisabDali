<?php

namespace App\Modules\BookWarnings\Support;

use App\Models\Business;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M36.06 One notice a day at most, in the app only and never an SMS, for
 * new warnings nobody has opened yet. Each person hears only how many there
 * are of what the person may see: no names and no sums. Added by hand
 * (batch 24).
 */
final class WarningNews
{
    /** @return int notices */
    public static function tell(Business $business): int
    {
        if (WarningSettings::of($business)['notice'] !== 1) {
            return 0;
        }

        $id = (string) $business->getKey();
        $day = WarningSettings::today()->toDateString();
        $last = DB::table('book_warning_looks')->where('business_id', $id)->value('told_at');
        $last = $last === null ? null : CarbonImmutable::parse($last, 'UTC');

        if ($last !== null && $last->timezone('Asia/Dhaka')->toDateString() === $day) {
            return 0;
        }

        $counts = BookWarning::withoutGlobalScope('business')->where('book_warnings.business_id', $id)->open()->where('state', BookWarning::FRESH)
            ->when($last, fn ($q) => $q->where('found_at', '>', $last))->groupBy('kind')->selectRaw('kind, COUNT(*) AS n')->pluck('n', 'kind')->map(fn ($n) => (int) $n)->all();

        if ($counts === []) {
            return 0;
        }

        // People who see the same get the same words.
        $by = [];

        foreach (WarningAccess::people($business) as $userId => $kinds) {
            $topics = [];

            foreach (BookWarning::KINDS as $topic => $all) {
                $n = array_sum(array_intersect_key($counts, array_flip(array_intersect($all, $kinds))));
                $n === 0 || $topics[$topic] = $n;
            }

            if ($topics !== []) {
                $by[json_encode($topics)][] = (string) $userId;
            }
        }

        Looks::note($id, ['told_at' => now()]);
        $told = 0;

        foreach ($by as $topics => $users) {
            $told += Notify::send($business, $users, 'book.warning', self::words((array) json_decode($topics, true)) + ['_dedupe' => $id.':'.$day], route('panel.book_warnings.index', absolute: false));
        }

        return $told;
    }

    /** @param array<string, int> $topics @return array{title: array<string, string>, body: array<string, string>} */
    private static function words(array $topics): array
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $list = implode(', ', array_map(fn (string $topic, int $n) => __('book_warnings.notice.of.'.$topic, ['count' => Display::number($n)]), array_keys($topics), $topics));
                $texts['title'][$locale] = trans_choice('book_warnings.notice.title', array_sum($topics), ['count' => Display::number(array_sum($topics))]);
                $texts['body'][$locale] = __('book_warnings.notice.body', ['list' => $list]);
            }
        } finally {
            app()->setLocale($now);
        }

        return $texts;
    }
}
