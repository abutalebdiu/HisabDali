<?php

namespace App\Modules\Depreciation\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Symfony\Component\HttpFoundation\Response;

/** M33.05 The register and the plan of one asset on paper, in Excel and as CSV, through the one way of every report (ReportExport). Added by hand (batch 25). */
final class DepreciationReport
{
    public const REGISTER = 'core.asset.depreciation.register';

    public const PLAN = 'core.asset.depreciation.plan';

    private const MONEY = ['cost', 'before', 'year', 'moved', 'lost', 'value'];

    /** @param array<string, mixed> $register as Register::of() @param array<string, string> $filters */
    public static function register(Business $business, User $user, string $from, string $to, array $register, array $filters, string $format): Response
    {
        $rows = array_map(fn (array $r) => ['asset' => $r['asset']->label(), 'used' => Fmt::date($r['book']?->used_from?->toDateString()), 'rule' => self::state($r['book'])] + self::sums($r), $register['rows']);

        if ($register['loose'] !== null) {
            $rows[] = ['asset' => __('depreciation.register.loose'), 'used' => '', 'rule' => ''] + self::sums($register['loose']);
        }

        return ReportExport::respond($business, $user, ReportRegistry::find(self::REGISTER), ReportPeriod::make('custom', $from, $to), self::columns(['asset', 'used', 'rule', ...self::MONEY], 'register', self::MONEY), $rows,
            $rows === [] ? null : ['asset' => __('depreciation.register.total')] + self::sums($register['totals']), $format, true, $filters);
    }

    /** @param array{rows: list<array<string, mixed>>, more: bool} $plan */
    public static function plan(Business $business, User $user, AssetBook $book, array $plan, string $format): Response
    {
        $today = DepreciationSettings::today();
        $money = ['open', 'moved', 'written', 'planned', 'close'];
        $rows = array_map(fn (array $r) => ['year' => Display::digits($r['year'])] + array_map(Fmt::money(...), array_intersect_key($r, array_flip($money))), $plan['rows']);

        return ReportExport::respond($business, $user, self::planEntry(), ReportPeriod::make('custom', $today, $today), self::columns(['year', ...$money], 'plan', $money), $rows, null, $format, true,
            [__('depreciation.fields.asset') => $book->asset->label(), __('depreciation.fields.rule') => Books::rule($book->term())]);
    }

    /** The plan of one asset is opened from its page, so it is not in the list of reports; whose it is and who may is as with the register. @return array<string, mixed> */
    public static function planEntry(): array
    {
        return ['key' => self::PLAN, 'label_bn' => __('depreciation.plan.report', [], 'bn'), 'label_en' => __('depreciation.plan.report', [], 'en')] + (array) ReportRegistry::find(self::REGISTER);
    }

    /** Its rule, or that it is gone. */
    public static function state(?AssetBook $book): string
    {
        return match (true) {
            $book === null => __('depreciation.register.no_rule'),
            $book->disposal !== null => __('depreciation.kinds.'.$book->disposal->kind).', '.Display::date($book->disposal->gone_on),
            default => Books::rule($book->term()),
        };
    }

    /** @return array<string, string> */
    private static function sums(array $row): array
    {
        return array_map(Fmt::money(...), array_intersect_key($row, array_flip(self::MONEY)));
    }

    /** @param list<string> $keys @param list<string> $money @return list<array<string, mixed>> */
    private static function columns(array $keys, string $table, array $money): array
    {
        return array_map(fn (string $k) => ['key' => $k, 'label' => __('depreciation.'.$table.'.columns.'.$k), 'money' => in_array($k, $money, true), 'align' => in_array($k, $money, true) ? 'right' : 'left'], $keys);
    }
}
