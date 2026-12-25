<?php

namespace App\Modules\MyBills\Tests;

use App\Modules\MyDays\Support\Days;
use App\Modules\MyTasks\Support\Tasks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M56 The lists of the personal assistant with much in them ask the database no more often than with a little. Added by hand (batch 34). */
class MyManyTest extends TestCase
{
    use MySetup;
    use RefreshDatabase;

    private const PAGES = ['my_day', 'my_bills', 'my_papers', 'my_papers/print', 'my_days', 'my_days/calendar', 'my_tasks', 'my_voice'];

    private function fill(int $from, int $until): void
    {
        for ($i = $from; $i <= $until; $i++) {
            $key = fn () => (string) Str::uuid();
            $this->post(route('panel.my_bills.store'), ['kind' => 'other', 'name' => 'বিল '.$i, 'amount_kind' => 'fixed', 'amount' => '1500', 'day' => '24', 'expense_account_id' => $this->homeAccount('5290')])->assertSessionHasNoErrors();
            $this->post(route('panel.my_papers.store'), ['kind' => 'other', 'whose' => 'নাম '.$i, 'expires_on' => '2027-01-10', 'form_key' => $key()])->assertSessionHasNoErrors();
            Days::add($this->home, ['kind' => 'birthday', 'name' => 'মানুষ '.$i, 'day' => 26, 'month' => 12, 'year' => 1990, 'words' => '', 'remind' => [1], 'form_key' => $key()], $this->homeUserId);
            Tasks::add($this->home, ['title' => 'কাজ '.$i, 'day' => '2026-12-24', 'form_key' => $key()], $this->homeUserId);
            Tasks::add($this->home, ['title' => 'রোজ '.$i, 'day' => '2026-12-24', 'time' => '18:00', 'rule' => ['freq' => 'daily', 'interval' => 1], 'form_key' => $key()], $this->homeUserId);
        }
    }

    /** @return array<string, int> */
    private function asked(): array
    {
        $out = [];

        foreach (self::PAGES as $page) {
            $this->freshAccess();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/panel/'.$page)->assertOk();
            $out[$page] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }

        return $out;
    }

    public function test_the_lists_do_not_ask_once_for_each_row(): void
    {
        $this->setUpMine();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->fill(1, 3);
        $few = $this->asked();
        $this->fill(4, 18);
        $more = array_filter($this->asked(), fn (int $n, string $page) => $n - $few[$page] >= 8, ARRAY_FILTER_USE_BOTH);
        $this->assertSame([], array_map(fn (string $page) => $page.': '.$few[$page].' > '.$more[$page], array_keys($more)));
    }
}
