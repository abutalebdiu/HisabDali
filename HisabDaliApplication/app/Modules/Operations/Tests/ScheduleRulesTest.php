<?php

namespace App\Modules\Operations\Tests;

use App\Modules\Operations\Support\ScheduleRules;
use PHPUnit\Framework\TestCase;

/**
 * M41.03 rule semantics (BR-M41.03-02) and the potato example
 * (BR-M41.03-01): the same vectors the phone app must pass (FR-M41.03-02).
 * Pure functions, no database. Written by hand, not run yet (no vendor/ in
 * the build box).
 */
class ScheduleRulesTest extends TestCase
{
    public function test_after_start_is_the_operation_start_plus_the_offset(): void
    {
        $rule = ['freq' => 'after_start', 'offset_days' => 25];

        $this->assertSame(['2026-12-15'], ScheduleRules::dates($rule, '2026-11-20', null, '2026-11-01', '2027-03-01', '2026-11-20'));
    }

    public function test_irrigation_every_ten_days_until_the_end_of_february(): void
    {
        $rule = ['freq' => 'daily', 'interval' => 10, 'until' => '2027-02-28'];
        $dates = ScheduleRules::dates($rule, '2026-11-30', null, '2026-11-01', '2027-12-31');

        $this->assertSame(['2026-11-30', '2026-12-10', '2026-12-20', '2026-12-30'], array_slice($dates, 0, 4));
        $this->assertSame('2027-02-28', end($dates));
        $this->assertCount(10, $dates);
    }

    public function test_pest_check_on_eight_saturdays(): void
    {
        $rule = ['freq' => 'weekly', 'interval' => 1, 'by_weekday' => ['sat'], 'count' => 8];
        $dates = ScheduleRules::dates($rule, '2026-12-05', null, '2026-11-01', '2027-12-31');

        $this->assertSame(['2026-12-05', '2026-12-12', '2026-12-19', '2026-12-26'], array_slice($dates, 0, 4));
        $this->assertCount(8, $dates);
    }

    public function test_once_is_the_start_plus_the_offset(): void
    {
        $this->assertSame('2026-12-20', ScheduleRules::first(['freq' => 'once', 'offset_days' => 10], '2026-12-10', null));
        $this->assertSame('2026-12-10', ScheduleRules::first(['freq' => 'once'], '2026-12-10', null));
    }

    public function test_monthly_falls_back_to_the_last_day_of_a_short_month(): void
    {
        $rule = ['freq' => 'monthly', 'interval' => 1, 'count' => 3];

        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31'], ScheduleRules::dates($rule, '2027-01-31', null, '2027-01-01', '2027-12-31'));
        $this->assertSame(['2028-01-31', '2028-02-29', '2028-03-31'], ScheduleRules::dates($rule, '2028-01-31', null, '2028-01-01', '2028-12-31'));
    }

    public function test_half_yearly_lease_dates_keep_the_last_day_of_november(): void
    {
        // SRS Part 3b, PL-005: monthly, interval 6, from 31/05/2027, ends_on 30/11/2028.
        $rule = ['freq' => 'monthly', 'interval' => 6];

        $this->assertSame(['2027-05-31', '2027-11-30', '2028-05-31', '2028-11-30'], ScheduleRules::dates($rule, '2027-05-31', '2028-11-30', '2027-01-01', '2029-12-31'));
    }

    public function test_yearly_on_29_february_uses_28_february_in_other_years(): void
    {
        $rule = ['freq' => 'yearly', 'interval' => 1, 'count' => 3];

        $this->assertSame(['2028-02-29', '2029-02-28', '2030-02-28'], ScheduleRules::dates($rule, '2028-02-29', null, '2028-01-01', '2031-12-31'));
    }

    public function test_weekly_every_second_week_counts_from_the_week_of_the_start(): void
    {
        // Weeks start on Saturday; 2026-12-07 is a Monday in the week of Sat 05/12.
        $rule = ['freq' => 'weekly', 'interval' => 2, 'by_weekday' => ['sat', 'tue'], 'count' => 4];

        $this->assertSame(['2026-12-08', '2026-12-19', '2026-12-22', '2027-01-02'], ScheduleRules::dates($rule, '2026-12-07', null, '2026-12-01', '2027-12-31'));
    }

    public function test_generation_stops_at_whichever_of_count_until_and_ends_on_comes_first(): void
    {
        $rule = ['freq' => 'daily', 'interval' => 1, 'count' => 10, 'until' => '2026-12-05'];

        $this->assertCount(3, ScheduleRules::dates($rule, '2026-12-01', '2026-12-03', '2026-12-01', '2026-12-31'));
        $this->assertCount(5, ScheduleRules::dates(['freq' => 'daily', 'interval' => 1, 'count' => 10, 'until' => '2026-12-05'], '2026-12-01', null, '2026-12-01', '2026-12-31'));
        $this->assertCount(10, ScheduleRules::dates(['freq' => 'daily', 'interval' => 1, 'count' => 10], '2026-12-01', null, '2026-12-01', '2026-12-31'));
    }

    public function test_the_window_only_limits_what_is_returned_not_the_count(): void
    {
        $rule = ['freq' => 'daily', 'interval' => 10, 'count' => 3];

        // 30/11 is before the window but still uses one of the three slots.
        $this->assertSame(['2026-12-10', '2026-12-20'], ScheduleRules::dates($rule, '2026-11-30', null, '2026-12-01', '2027-12-31'));
        $this->assertSame(1, ScheduleRules::countBefore($rule, '2026-11-30', null, '2026-12-01'));
    }

    public function test_preview_gives_the_next_dates_from_today(): void
    {
        $rule = ['freq' => 'daily', 'interval' => 10];

        $this->assertSame(['2026-12-10', '2026-12-20', '2026-12-30'], ScheduleRules::preview($rule, '2026-11-30', null, '2026-12-01', 3));
    }
}
