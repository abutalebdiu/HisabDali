<?php

namespace App\Modules\MfsDays\Tests;

use App\Modules\MfsDays\Models\MfsDay;
use App\Modules\MfsDays\Support\DayNews;
use App\Modules\MfsDays\Support\Days;
use App\Modules\MfsDays\Support\Hints;
use App\Modules\MfsFloats\Support\Drawer;
use App\Modules\MfsFloats\Support\FloatBook;
use App\Modules\MfsFloats\Support\Floats;
use App\Modules\MfsFloats\Support\MfsException;
use App\Modules\MfsFloats\Tests\MfsSetup;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M65.02 Matching the day: what should be there, the look, closing with and without writing, opening again, the reminder. Added by hand (batch 39). */
class MfsDaysTest extends TestCase
{
    use MfsSetup;
    use RefreshDatabase;

    private const TODAY = '2026-12-29';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openAgent();
    }

    /** What stands in every place, with changes in taka. @param array<string, int> $change @return array<string, string> */
    private function found(array $change = [], ?string $day = null): array
    {
        return collect($this->balances($day))->map(fn ($taka, $id) => number_format($taka + ($change[$id] ?? 0), 2, '.', ''))->all();
    }

    /** @param array<string, string> $found @return array<string, mixed> what the page sends after a look */
    private function looked(array $found, array $more = [], string $day = self::TODAY): array
    {
        return $more + ['found' => $found, 'looked' => array_map(fn ($t) => (int) round((float) $t * 100), $found), 'seen' => array_column(FloatBook::day($this->agent, $day), 'balance', 'id'), 'form_key' => (string) Str::uuid()];
    }

    public function test_what_should_be_there_from_the_start_to_the_end(): void
    {
        $this->write($this->bkash, 'in', 3000, 1, ['commission' => 1230]);
        $this->write($this->bkash, 'out', 1000);
        $this->write($this->gp, 'recharge', 98, 1, ['taken' => 10000]);
        Floats::transfer($this->agent, (string) Drawer::of($this->agent)->account_id, (string) $this->bkash->account_id, 200000, (string) Str::uuid(), $this->by);
        $day = array_column(FloatBook::day($this->agent, self::TODAY), null, 'id');
        $of = fn ($r) => array_map(fn ($k) => $r[$k], ['start', 'in', 'out', 'recharge', 'commission', 'other', 'balance']);
        $this->assertSame([2000000, -300000, 100000, 0, 1230, 200000, 2001230], $of($day[$this->bkash->id]));
        $this->assertSame([300000, 0, 0, -9800, 0, 0, 290200], $of($day[$this->gp->id]));
        $this->assertSame([1500000, 300000, -100000, 10000, 0, -200000, 1510000], $of($day['drawer']));
        $this->get('/panel/mfs_days/'.self::TODAY)->assertOk()->assertSee('২০,০১২.৩০')->assertSee('মিলিয়ে দেখুন');
        $this->get('/panel/mfs_days/2026-12-30')->assertNotFound();
        $this->get('/panel/mfs_days/2026-02-31')->assertNotFound();
        $this->get('/panel/mfs_days/2026-10-01')->assertOk()->assertDontSee('name="found', false);
    }

    public function test_a_look_writes_nothing_and_says_where_to_look(): void
    {
        $wrong = $this->write($this->bkash, 'in', 1000); // it was a cash out
        $this->write($this->nagad, 'in', 300);
        $this->write($this->nagad, 'in', 300);
        $rows = Days::compare($this->agent, self::TODAY, array_map(fn ($t) => (int) ($t * 100), $this->found([$this->bkash->id => 2000, 'drawer' => -2000])));
        $this->assertSame([200000, 0, 0, -200000], array_column($rows, 'difference'));
        $hints = Hints::of($this->agent, self::TODAY, $rows);
        $this->assertSame([(string) $wrong->id, 'half'], [(string) $hints[0]['entry']->id, $hints[0]['why']]);
        $this->assertContains('twice', array_column($hints, 'why'));
        $exact = Hints::of($this->agent, self::TODAY, Days::compare($this->agent, self::TODAY, array_map(fn ($t) => (int) ($t * 100), $this->found([$this->nagad->id => 300]))));
        $this->assertSame('same', $exact[0]['why']);

        $url = '/panel/mfs_days/'.self::TODAY;
        $this->post($url.'/check', ['found' => $this->found([$this->bkash->id => 200, 'drawer' => -50])])->assertOk()->assertSee('৳২০০.০০ বেশি')->assertSee('৳৫০.০০ কম')->assertSee('আগে এগুলো দেখুন')->assertSee('#e-', false);
        $this->post($url.'/check', ['found' => []])->assertRedirect($url)->assertSessionHasErrors('found.'.$this->bkash->id);
        $this->post($url.'/check', ['found' => ['drawer' => 'abc']])->assertRedirect($url)->assertSessionHasErrors('found.drawer');
        $this->assertSame([0, 0], [MfsDay::query()->count(), DB::table('cash_counts')->count()]);
    }

    public function test_close_with_notes_and_only_a_ticked_difference_is_written(): void
    {
        $this->write($this->bkash, 'in', 1000);
        $url = '/panel/mfs_days/'.self::TODAY;
        $found = ['drawer' => ''] + $this->found([$this->bkash->id => -200, $this->nagad->id => 70]);
        // ৳১৫,৯৫০ in notes, ৳৫০ less than there should be.
        $notes = ['notes' => ['1000' => '১৫', '500' => '1', '100' => '4', '50' => '1']];
        $looked = ['looked' => ['drawer' => 1595000] + $this->looked($found)['looked']];
        $form = $looked + $notes + $this->looked($found, ['write' => ['drawer', $this->bkash->id], 'note' => 'বিকেলে তাড়া ছিল']);
        $this->post($url.'/close', ['note' => 'করিম ০১৭১১-২২৩৩৪৪'] + $form)->assertRedirect($url)->assertSessionHasErrors('note');
        $this->post($url.'/close', $form)->assertRedirect($url)->assertSessionHasNoErrors();
        $this->post($url.'/close', $form)->assertRedirect($url);
        $day = MfsDay::query()->with('lines.cashCount.voucher')->sole();
        $lines = $day->lines->keyBy(fn ($l) => $l->float_id ?? 'drawer');
        $this->assertSame([-20000, true, 7000, false, 0, -5000, true], [$lines[$this->bkash->id]->difference_paisa, $lines[$this->bkash->id]->isWritten(), $lines[$this->nagad->id]->difference_paisa, $lines[$this->nagad->id]->isWritten(), $lines[$this->gp->id]->difference_paisa, $lines['drawer']->difference_paisa, $lines['drawer']->isWritten()]);
        $this->assertSame(15, collect($lines['drawer']->cashCount->breakdown)->firstWhere('note', 1000)['count']);
        $this->assertEquals([18800, 10000, 3000, 15950], array_values($this->balances()));
        $this->assertEquals(250, $this->ledger('5920'));
        $this->assertSame(['short' => 25000, 'over' => 0, 'open' => 7000], Days::sums([$day]));

        $this->get($url)->assertOk()->assertSee('৳২০০.০০ কম')->assertSee('৳৭০.০০ বেশি')->assertDontSee('মিলানোর পরে এই দিনের');
        $this->get('/panel/mfs_days')->assertOk()->assertSee('৳২৫০');
        $this->get('/panel/mfs_days/report')->assertOk()->assertSee('bKash এজেন্ট');
        foreach (['xlsx', 'pdf'] as $format) {
            $this->get('/panel/mfs_days/report?export='.$format)->assertSuccessful();
        }
        $this->assertStringNotContainsString('বিকেলে', DB::table('audit_logs')->where('event', 'like', 'commerce.mfs_agent.day%')->get()->toJson());
    }

    public function test_closed_takes_nothing_until_it_is_opened_with_a_word(): void
    {
        $entry = $this->write($this->bkash, 'in', 1000);
        $url = '/panel/mfs_days/'.self::TODAY;
        $this->post($url.'/close', $this->looked($this->found(['drawer' => -40]), ['write' => ['drawer']]))->assertSessionHasNoErrors();
        $day = MfsDay::query()->sole();

        foreach ([fn () => $this->write($this->bkash, 'in', 10), fn () => $this->write($this->bkash, 'in', 10, 1, ['day' => '2026-12-28'])] as $do) {
            try {
                $do();
                $this->fail('closed');
            } catch (MfsException $e) {
                $this->assertSame('day_closed', $e->reason);
            }
        }
        try {
            Vouchers::reverse($entry->voucher, 'ভুল করে লেখা হয়েছিল', $this->by);
            $this->fail('closed');
        } catch (VoucherException $e) {
            $this->assertSame('mfs_day_closed', $e->codeKey);
        }
        $this->get('/panel/mfs_entries')->assertOk()->assertDontSee('id="mfs-entry"', false);

        // Something else moved after it: said on the page.
        Floats::transfer($this->agent, (string) Drawer::of($this->agent)->account_id, (string) $this->bkash->account_id, 100000, (string) Str::uuid(), $this->by);
        $this->get($url)->assertSee('মিলানোর পরে এই দিনের');

        $this->post('/panel/mfs_days/'.$day->id.'/open', ['word' => ''])->assertSessionHasErrors('word');
        $this->post('/panel/mfs_days/'.$day->id.'/open', ['word' => 'একটা বাদ পড়েছে'])->assertRedirect($url)->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->ledger('5920'), 'its difference is taken back');
        $this->assertFalse($day->fresh()->isClosed());
        $this->write($this->bkash, 'in', 10);
        $this->get($url)->assertOk()->assertSee('একটা বাদ পড়েছে');
        $this->post($url.'/close', $this->looked($this->found()))->assertSessionHasNoErrors();
        $this->assertSame([1, 1], [MfsDay::query()->closed()->count(), MfsDay::query()->where('state', 'opened')->count()]);
    }

    public function test_the_books_moved_or_a_figure_changed_since_the_look(): void
    {
        $url = '/panel/mfs_days/'.self::TODAY;
        $form = $this->looked($found = $this->found());
        $this->post($url.'/close', ['found' => ['drawer' => '14000'] + $found] + $form)->assertOk()->assertSee('৳১,০০০.০০ কম');
        $this->write($this->bkash, 'in', 100);
        $this->post($url.'/close', $form)->assertRedirect($url)->assertSessionHasErrors('day');
        $this->assertSame(0, MfsDay::query()->count());
    }

    public function test_a_past_day_is_noted_not_written(): void
    {
        $this->write($this->bkash, 'in', 500, 3, ['day' => '2026-12-28']);
        $url = '/panel/mfs_days/2026-12-28';
        $this->get($url)->assertOk()->assertSee('এটা আগের একটা দিন');
        $form = $this->looked($this->found(['drawer' => -100], '2026-12-28'), [], '2026-12-28');
        $this->post($url.'/close', ['write' => ['drawer']] + $form)->assertSessionHasErrors('write');
        $this->post($url.'/close', $form)->assertSessionHasNoErrors();
        $this->assertSame([-10000, 0], [MfsDay::query()->sole()->difference_paisa, DB::table('cash_counts')->count()]);
        $this->write($this->bkash, 'in', 500);
        $this->post('/panel/mfs_days/'.self::TODAY.'/close', $this->looked($this->found(['drawer' => -100])))->assertSessionHasNoErrors();
        $days = MfsDay::query()->closed()->with('lines.cashCount.voucher')->get();
        $this->assertSame(['short' => 0, 'over' => 0, 'open' => -10000], Days::sums($days), 'the same ৳100 is not counted twice');
        $early = $days->first(fn ($d) => $d->day->toDateString() === '2026-12-28');
        $this->post('/panel/mfs_days/'.$early->id.'/open', ['word' => 'আবার দেখি'])->assertSessionHasErrors('word');
        $this->get($url)->assertOk()->assertSee('এর পরের একটা দিন মিলানো আছে');
    }

    public function test_the_reminder_in_the_evening(): void
    {
        $news = fn () => DB::table('notifications')->where('type', 'mfs.day')->where('channel', 'in_app')->count();
        $this->assertSame(0, DayNews::run(), 'no entries');
        $entry = $this->write($this->bkash, 'in', 100);
        Carbon::setTestNow('2026-12-29 21:30:00 Asia/Dhaka');
        $this->assertSame([1, 0], [DayNews::run(), DayNews::run()]);
        $this->assertSame(1, $news());
        $this->assertSame('/panel/mfs_days/2026-12-29', DB::table('notifications')->where('type', 'mfs.day')->value('url'));
        Carbon::setTestNow('2026-12-30 21:30:00 Asia/Dhaka');
        $this->assertSame(0, DayNews::run());
        $e = $this->write($this->bkash, 'in', 100);
        $this->post('/panel/mfs_days/2026-12-30/close', $this->looked($this->found(), [], '2026-12-30'))->assertSessionHasNoErrors();
        $this->assertSame(0, DayNews::run(), 'matched already');
        $this->assertTrue($entry->stands() && $e->stands());
    }

    public function test_who_may_match(): void
    {
        $id = $this->bkash->id;
        $this->signInStaff($this->agent, 'data_entry');
        $this->get('/panel/mfs_days/'.self::TODAY)->assertOk();
        $this->signInStaff($this->agent, 'viewer');
        $this->get('/panel/mfs_days/'.self::TODAY)->assertForbidden();
        $this->post('/panel/mfs_days/'.self::TODAY.'/close', ['found' => [$id => '1']])->assertForbidden();
        $this->assertSame(0, MfsDay::query()->withoutGlobalScopes()->count());
    }
}
