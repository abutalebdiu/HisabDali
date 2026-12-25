<?php

namespace App\Modules\FamilySummary\Support;

use App\Models\Business;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyMonth;
use App\Modules\Home\Support\Home;
use App\Modules\Notifications\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M53.05 On the first morning of a month: "the summary of last month is
 * ready", in the app only, to each member who may open the page. It names no
 * sum and nobody; what the page then shows is what that reader may see. Once
 * for a month and a person (the key of the notice), not for a family that
 * wrote nothing in that month, and not when the head switched it off.
 *
 * Added by hand (batch 33).
 */
final class SummaryNews
{
    public const SETTING = 'summary_news';

    /** @return int notices */
    public static function run(): int
    {
        $month = CarbonImmutable::parse(Family::today())->startOfMonth()->subMonth()->format('Y-m');
        [$from, $until] = FamilyMonth::days($month);
        $told = 0;

        Business::query()->where('type', Home::FAMILY)->where('status', 'active')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries')->whereColumn('ledger_entries.business_id', 'businesses.id')->whereBetween('entry_date', [$from, $until]))
            ->orderBy('id')->chunkById(200, function ($families) use (&$told, $month) {
                foreach ($families as $family) {
                    try {
                        $told += DB::transaction(fn () => self::tell($family, $month));
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $told;
    }

    private static function tell(Business $family, string $month): int
    {
        if (! Family::on($family) || ! Family::setting($family, self::SETTING, true)) {
            return 0;
        }

        $text = fn (string $k) => ['bn' => (string) __('family_summary.notice.'.$k, [], 'bn'), 'en' => (string) __('family_summary.notice.'.$k, [], 'en')];

        return Notify::send($family, null, 'family.summary', ['title' => $text('title'), 'body' => $text('body'), '_dedupe' => $family->getKey().':'.$month], route('panel.family_summary.index', ['month' => $month], absolute: false));
    }
}
