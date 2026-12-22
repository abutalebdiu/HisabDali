<?php

namespace App\Modules\Reports\Support;

use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * BR-M23.06-04 rule 1 The period of a report, resolved in Asia/Dhaka from the
 * M13.06 presets. Added by hand.
 *
 * Presets (report.presets): today, yesterday, this_week (from the latest
 * Saturday), this_month, last_month (whole), this_year (1 January), this_fy
 * (1 July), custom (from, to; Bangla digits and DD/MM/YYYY allowed). Every
 * period ends on or before today. Default this_month.
 *
 * A wrong custom range (to before from, to after today, longer than
 * report.max_years, a date missing) gives the default period with
 * $error set to a reports.period.errors.* key, which the frame shows.
 *
 *     $p = ReportPeriod::fromRequest($request);
 *     Voucher::query()->whereBetween('voucher_date', [$p->from->toDateString(), $p->to->toDateString()]);
 *     route('panel.reports.sales', $p->query());
 */
final class ReportPeriod
{
    private function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $preset,
        public readonly CarbonImmutable $asOf,
        public readonly ?string $error = null,
        public readonly ?string $inputFrom = null,
        public readonly ?string $inputTo = null,
    ) {}

    public static function fromRequest(Request $r, ?string $default = 'this_month'): self
    {
        return self::make(self::str($r->query('period')) ?? '', self::str($r->query('from')), self::str($r->query('to')), $default);
    }

    /** The same rules without a request (cards, tests, the dashboard). */
    public static function make(string $preset, ?string $from = null, ?string $to = null, ?string $default = 'this_month', ?string $today = null): self
    {
        $presets = self::presets();
        $default = in_array($default, $presets, true) && $default !== 'custom' ? $default : (string) ReportSettings::get('report.default_preset');
        $preset = in_array($preset, $presets, true) ? $preset : $default;
        $asOf = CarbonImmutable::now('Asia/Dhaka');
        $today = CarbonImmutable::parse($today ?? $asOf->toDateString(), 'Asia/Dhaka')->startOfDay();

        if ($preset !== 'custom') {
            [$f, $t] = self::range($preset, $today);

            return new self($f, $t, $preset, $asOf);
        }

        $f = self::date($from);
        $t = self::date($to);
        $error = match (true) {
            $f === null || $t === null => 'dates_needed',
            $t < $f => 'to_before_from',
            $t > $today->toDateString() => 'future',
            CarbonImmutable::parse($f)->addYears((int) ReportSettings::get('report.max_years'))->toDateString() < $t => 'span_too_long',
            default => null,
        };

        if ($error !== null) {
            [$df, $dt] = self::range($default, $today);

            return new self($df, $dt, $default, $asOf, $error, $from, $to);
        }

        return new self(CarbonImmutable::parse($f, 'Asia/Dhaka'), CarbonImmutable::parse($t, 'Asia/Dhaka'), 'custom', $asOf, null, $f, $t);
    }

    /** @return list<string> */
    public static function presets(): array
    {
        return array_values((array) ReportSettings::get('report.presets'));
    }

    /** "এই মাস (০১-১২-২০২৬ – ১৩-১২-২০২৬)" */
    public function label(): string
    {
        $range = Display::date($this->from).($this->from->equalTo($this->to) ? '' : ' – '.Display::date($this->to));

        return __('reports.presets.'.$this->preset).' ('.$range.')';
    }

    /** The period as query values, for links and exports. @return array{period: string, from: string, to: string} */
    public function query(): array
    {
        return ['period' => $this->preset, 'from' => $this->from->toDateString(), 'to' => $this->to->toDateString()];
    }

    /** True for a period that is one day. */
    public function isOneDay(): bool
    {
        return $this->from->toDateString() === $this->to->toDateString();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private static function range(string $preset, CarbonImmutable $today): array
    {
        return match ($preset) {
            'today' => [$today, $today],
            'yesterday' => [$today->subDay(), $today->subDay()],
            'this_week' => [$today->subDays(($today->dayOfWeek + 1) % 7), $today],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'this_year' => [$today->startOfYear(), $today],
            'this_fy' => [CarbonImmutable::parse(\App\Modules\YearClose\Support\FiscalYear::start($today->toDateString()), 'Asia/Dhaka'), $today],
            default => [$today->startOfMonth(), $today],
        };
    }

    /** A Y-m-d string from Y-m-d or DD/MM/YYYY (Bangla digits allowed); null when it is not a date. */
    public static function date(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $value = strtr(trim($value), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $value;
        }

        if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $value, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        return null;
    }

    private static function str(mixed $v): ?string
    {
        return is_string($v) ? $v : null;
    }
}
