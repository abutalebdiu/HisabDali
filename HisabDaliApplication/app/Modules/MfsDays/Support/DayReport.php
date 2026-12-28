<?php

namespace App\Modules\MfsDays\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\MfsDays\Models\MfsDay;
use App\Modules\MfsDays\Models\MfsDayLine;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M65.02 The matched days of a period, one line for each float and the drawer. Reads only. Added by hand (batch 39). */
final class DayReport
{
    public const REPORT = 'commerce.mfs_agent.days';

    /** @return array{rows: list<array<string, string>>, sums: array{short: int, over: int, open: int}} */
    public static function report(Business $business, ReportPeriod $period): array
    {
        $days = MfsDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->closed()->whereBetween('day', [$period->from->toDateString(), $period->to->toDateString()])
            ->with(['lines.float', 'lines.cashCount.voucher', 'by:id,name'])->orderBy('day')->get();

        return ['rows' => $days->flatMap(fn (MfsDay $d) => self::lines($d)->map(fn (MfsDayLine $l) => [
            'day' => Display::date($d->day), 'name' => (string) ($l->float?->name ?? __('mfs_floats.drawer')), 'should' => Money::signed($l->should_paisa), 'found' => Money::show($l->found_paisa),
            'difference' => self::words($l->difference_paisa), 'written' => $l->difference_paisa === 0 ? '' : (string) __('mfs_days.'.($l->isWritten() ? 'written' : 'left_open')), 'by' => (string) $d->by?->name,
        ]))->values()->all(), 'sums' => Days::sums($days)];
    }

    /** Floats in their order, the drawer last. @return Collection<int, MfsDayLine> */
    public static function lines(MfsDay $day): Collection
    {
        return $day->lines->sortBy(fn (MfsDayLine $l) => $l->float === null ? [2, 0, ''] : [$l->float->isRecharge() ? 1 : 0, $l->float->sort, $l->float->name])->values();
    }

    /** "৳২০০ কম", "৳৫০ বেশি" or "মিলেছে". */
    public static function words(int $difference): string
    {
        return $difference === 0 ? (string) __('mfs_days.same') : (string) __('mfs_days.'.($difference < 0 ? 'short' : 'over'), ['sum' => Money::show($difference)]);
    }

    /** @return list<array<string, mixed>> */
    public static function columns(): array
    {
        return array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('mfs_days.cols.'.$c), 'align' => in_array($c, ['should', 'found', 'difference'], true) ? 'right' : 'left', 'numeric' => in_array($c, ['should', 'found'], true)], ['day', 'name', 'should', 'found', 'difference', 'written', 'by']);
    }

    /** @param array{rows: list<array<string, string>>, sums: array<string, int>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns(), $report['rows'], null, $format, true);
    }
}
