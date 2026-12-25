<?php

namespace App\Modules\MyPapers\Support;

use App\Models\Business;
use App\Modules\Documents\Support\ExpiryMath;
use App\Modules\MyPapers\Models\MyPaper;
use App\Modules\Notifications\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M56.02 The notice that a paper comes to its last day, in the app only: at
 * each of its days (ExpiryMath of M34) and once when it is over. It names no
 * paper and no person; several papers of a morning are one notice. A paper
 * written long after it was over is not told. Added by hand (batch 34).
 */
final class PaperNews
{
    /** @return int notices written */
    public static function run(?string $today = null): int
    {
        $today ??= Papers::today();
        $day = CarbonImmutable::parse($today);
        $told = 0;

        MyPaper::query()->withoutGlobalScope('business')->where('watch', true)
            ->whereBetween('expires_on', [$day->subDays((int) Papers::get('late_days'))->toDateString(), $day->addDays(365)->toDateString()])
            ->whereIn('business_id', Business::query()->where('status', 'active')->select('id'))
            ->orderBy('business_id')->get()->groupBy('business_id')
            ->each(function (Collection $rows, string $id) use ($today, &$told) {
                try {
                    $told += self::tell(Business::query()->findOrFail($id), $rows, $today);
                } catch (Throwable $e) {
                    // The others go on; tomorrow this one is tried again.
                    report($e);
                }
            });

        return $told;
    }

    /** @param Collection<int, MyPaper> $rows */
    private static function tell(Business $business, Collection $rows, string $today): int
    {
        return DB::transaction(function () use ($business, $rows, $today) {
            $say = [];

            foreach ($rows as $row) {
                $end = $row->expires_on->toDateString();
                $step = ExpiryMath::step(ExpiryMath::daysLeft($today, $end), Papers::days($row));

                if ($step === null) {
                    continue;
                }
                // Two runs at once: only one of them changes the row.
                $mine = DB::table('my_papers')->where('id', $row->getKey())
                    ->where(fn ($q) => $q->whereNull('told_for')->orWhere('told_for', '!=', $end)->orWhere('told_step', '>', $step))
                    ->update(['told_for' => $end, 'told_step' => $step]);
                $mine === 0 || $say[$step === 0 ? 'over' : 'soon'][] = $row;
            }

            $told = 0;

            foreach ($say as $when => $papers) {
                $text = fn (string $key) => ['bn' => (string) __('my_papers.notice.'.$key, [], 'bn'), 'en' => (string) __('my_papers.notice.'.$key, [], 'en')];
                $told += Notify::send($business, null, 'my.paper', ['title' => $text('title'), 'body' => $text($when.(count($papers) > 1 ? '_many' : '')), '_dedupe' => $business->getKey().':paper:'.$today.':'.$when,
                    '_push_dedupe' => $business->getKey().':paper:'.$today], count($papers) === 1 ? route('panel.my_papers.show', $papers[0], false) : route('panel.my_papers.index', absolute: false));
            }

            return $told;
        });
    }
}
