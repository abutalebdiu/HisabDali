<?php

namespace App\Modules\CompanyDues\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CompanyDues\Models\CompanyTerm;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FeedGoods\Support\ShopWords;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Reports\Support\ReportSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M60.03 What is owed to companies, and the account with one, on paper, in Excel and as CSV. Added by hand (batch 36). */
final class CompanyReport
{
    public const KEY = 'commerce.feed_shop.companies';

    /** The same report in the list of a pharmacy, with a key of its own (batch 46). */
    public static function key(Business $b): string
    {
        return ShopWords::pharmacy($b) ? 'commerce.pharmacy.companies' : self::KEY;
    }

    /** @param Collection<int, CompanyTerm> $companies @param array<string, array<string, mixed>> $accounts of Companies::accounts() */
    public static function all(Business $b, User $user, Collection $companies, array $accounts, string $format): Response
    {
        $c = self::column(...);
        $today = CompanySettings::today();
        $sum = fn (string $key) => Fmt::money((int) array_sum(array_column($accounts, $key)));

        return ReportExport::respond($b, $user, ReportRegistry::find(self::key($b)), ReportPeriod::make('custom', $today, $today), [$c('company'), $c('terms'), $c('owed', true), $c('late', true), $c('next_on'), $c('next_sum', true), $c('they_owe', true)],
            $companies->map(function (CompanyTerm $company) use ($accounts) {
                $a = $accounts[(string) $company->party_id];

                return ['company' => $company->party->name, 'terms' => $company->pays_in_days === null ? '' : __('company_dues.in_days', ['n' => Display::number($company->pays_in_days)]), 'owed' => Fmt::money($a['owed']), 'late' => Fmt::money($a['late']), 'next_on' => Fmt::date($a['next_on']), 'next_sum' => $a['next_on'] === null ? '' : Fmt::money($a['next_sum']), 'they_owe' => $a['they_owe'] === 0 ? '' : Fmt::money($a['they_owe'])];
            })->all(), ['company' => __('company_dues.total'), 'owed' => $sum('owed'), 'late' => $sum('late'), 'they_owe' => $sum('they_owe')], $format, true);
    }

    /** @param list<array<string, mixed>> $rows of Companies::statement() */
    public static function one(Business $b, User $user, CompanyTerm $company, array $rows, string $format): Response
    {
        $c = self::column(...);
        $today = CompanySettings::today();
        $least = CarbonImmutable::parse($today)->subYears((int) ReportSettings::get('report.max_years'))->toDateString();
        $left = $rows === [] ? 0 : $rows[count($rows) - 1]['left'];

        return ReportExport::respond($b, $user, ReportRegistry::find(self::key($b)), ReportPeriod::make('custom', max($rows[0]['day'] ?? $today, $least), $today), [$c('day'), $c('what'), $c('said'), $c('number'), $c('more', true), $c('less', true), $c('left', true)],
            array_map(fn (array $r) => ['day' => Fmt::date($r['day']), 'what' => $r['what'], 'said' => $r['said'].($r['change'] === 0 ? ' ('.__('company_dues.at_once', ['sum' => \App\Modules\Ledger\Support\Money::show($r['sum'])]).')' : ''), 'number' => (string) $r['number'], 'more' => $r['change'] > 0 ? Fmt::money($r['change']) : '', 'less' => $r['change'] < 0 ? Fmt::money(-$r['change']) : '', 'left' => Fmt::money($r['left'])], $rows),
            ['day' => __('company_dues.now'), 'left' => Fmt::money($left)], $format, true, [__('company_dues.singular') => $company->party->name]);
    }

    /** @return array<string, mixed> */
    private static function column(string $key, bool $money = false): array
    {
        return ['key' => $key, 'label' => __('company_dues.columns.'.$key), 'money' => $money, 'align' => $money ? 'right' : 'left'];
    }
}
