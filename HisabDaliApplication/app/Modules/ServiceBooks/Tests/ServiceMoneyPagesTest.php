<?php

namespace App\Modules\ServiceBooks\Tests;

use App\Models\Voucher;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBooks\Support\BooksSettings;
use App\Modules\ServiceBooks\Support\JobBooks;
use App\Modules\ServiceBooks\Support\ServiceMoney;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.11 The pages: income and dues of a month, job cards, the books on the page of a booking, a cost of a job. Added by hand (batch 23). */
class ServiceMoneyPagesTest extends TestCase
{
    use BooksTestSetup, RefreshDatabase;

    /** Every word of ours is there, in both languages. */
    private function reads(string $url, array $see = [], array $not = []): void
    {
        foreach (['en', 'bn'] as $locale) {
            $page = $this->withSession(['locale' => $locale])->get($url)->assertOk()->assertDontSee('service_books.');
            $locale === 'bn' && collect($see)->each(fn ($s) => $page->assertSee($s)) && collect($not)->each(fn ($s) => $page->assertDontSee($s));
        }
    }

    public function test_the_month_is_right_and_only_of_this_business(): void
    {
        $first = $this->finished();
        $bill = $this->bill($first, [['kind' => 'work', 'unit' => 100000], ['kind' => 'part', 'unit' => 20000], ['kind' => 'fee', 'unit' => 3000]], ['commission_bp' => 1000, 'commission_base_paisa' => 100000, 'commission_paisa' => 10000, 'vat_paisa' => 1500, 'job_fee_paisa' => 500]);
        $this->take($bill, 50000);
        $this->let($bill, 1000);
        // Last month, and one of somebody else.
        $second = $this->finished(['slot' => '14-16']);
        $this->bill($second, [['kind' => 'work', 'unit' => 77700]], ['issued_at' => '2026-11-30 17:59:00']);
        $theirs = $this->booking(['provider' => $this->cold->slug, 'slot' => '16-18']);
        $theirs->forceFill(['state' => 'done', 'done_at' => now()])->save();
        $this->bill($theirs, [['kind' => 'work', 'unit' => 999900]], [], false);

        $f = ServiceMoney::figures($this->shop(), ServiceMoney::month('2026-12'));
        $this->assertSame([1, 120000, 3000, 1000, 12000, 107000, ['cash' => 50000], 50000], [$f['jobs'], $f['own'], $f['buyer_fee'], $f['let_off'], $f['share'], $f['stays'], $f['taken'], $f['taken_all']]);
        // 23:59 of 30 November in Bangladesh is November.
        $this->assertSame([1, 77700], [ServiceMoney::figures($this->shop(), ServiceMoney::month('2026-11'))['jobs'], ServiceMoney::figures($this->shop(), ServiceMoney::month('2026-11'))['own']]);
        $this->assertSame([2, 72000 + 77700], [ServiceMoney::owed($this->shop())['count'], ServiceMoney::owed($this->shop())['paisa']]);
        // A month to come and nonsense are this month.
        $this->assertSame(['2026-12', '2026-12'], [ServiceMoney::month('2031-01')->format('Y-m'), ServiceMoney::month('x')->format('Y-m')]);

        $this->asProvider();
        $this->reads(route('panel.service_money.index'), ['৳১,২০০', '৳১,০৭০', '৳৫০০', '৳১,৪৯৭', $first->number, 'ডিসেম্বর ২০২৬'], ['৯,৯৯৯', $theirs->number, '01755667788', '০১৭৫৫৬৬৭৭৮৮']);
        $this->reads(route('panel.service_money.index', ['month' => '2026-11']), ['৳৭৭৭']);
        $this->reads(route('panel.service_money.print', ['month' => '2026-12']), ['৳১,২০০'], ['৯,৯৯৯']);
        $this->reads(route('panel.service_jobs.index'), ['JC-26-SRV0-0001', 'JC-26-SRV0-0002', '৳১,১৯০'], [$theirs->number]);
        $this->reads(route('panel.service_jobs.index', ['q' => 'করিম', 'state' => 'cancelled']), [__('service_books.cards.none_found')]);
        $this->reads(route('panel.service_jobs.index', ['q' => 'jc-26-srv0-০০০১']), [$first->number, 'JC-26-SRV0-0001'], ['JC-26-SRV0-0002']);

        $this->reads(route('panel.service_jobs.index', ['q' => 'করিম']), ['JC-26-SRV0-0001', 'মো. করিম উদ্দিন']);

        // The other provider sees nothing of it.
        $this->asProvider($this->cold);
        $this->reads(route('panel.service_jobs.index'), [__('service_books.cards.none')], [$first->number]);
        $this->post(route('panel.service_jobs.again', $first->number))->assertNotFound();
        $this->post(route('panel.service_jobs.expense', $first->number), [])->assertStatus(302);
        $this->post(route('panel.service_jobs.expense', $first->number), $this->cost($this->cold))->assertNotFound();
        $this->assertSame(0, Voucher::withoutGlobalScope('business')->where('voucher_type', 'expense')->count());

        // Long after the job the name of the buyer goes from the list, as from the page of the booking.
        $this->travel(60)->days();
        $this->asProvider();
        $this->reads(route('panel.service_jobs.index'), ['JC-26-SRV0-0001'], ['করিম']);
        $this->reads(route('panel.service_jobs.index', ['q' => 'করিম']), [__('service_books.cards.none_found')]);
    }

    /** @param array<string, mixed> $over @return array<string, mixed> */
    private function cost(Provider $p, array $over = []): array
    {
        $account = fn (string $code) => (string) DB::table('accounts')->where('business_id', $p->business_id)->where('code', $code)->value('id');

        return $over + ['job_amount' => '১২০.৫০', 'job_category' => $account('5120'), 'job_account' => $account('1010'), 'job_day' => '2026-12-27', 'job_note' => 'রিকশা ভাড়া', 'job_key' => (string) Str::uuid()];
    }

    public function test_a_cost_of_the_job_is_written_once_and_counts_for_its_profit(): void
    {
        $booking = $this->finished();
        $this->bill($booking, [['kind' => 'work', 'unit' => 100000]]);
        $this->asProvider();
        $form = $this->cost($this->cool);
        $this->post(route('panel.service_jobs.expense', $booking->number), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.service_bookings.show', $booking->number).'#books');
        $this->post(route('panel.service_jobs.expense', $booking->number), $form)->assertSessionHasNoErrors();
        $op = (string) $this->book($booking)->operation_id;
        $this->assertSame([12050, -12050, 1], [$this->account('5120', $op), $this->account('1010'), Voucher::withoutGlobalScope('business')->where('voucher_type', 'expense')->count()]);
        $this->assertSame(87950, ServiceMoney::results($this->shop(), [$op])[$op]['profit']);
        $this->reads(route('panel.service_bookings.show', $booking->number), ['JC-26-SRV0-0001', 'রিকশা ভাড়া', '৳১২০.৫০', '৳৮৭৯.৫০']);
        $this->post(route('panel.service_jobs.expense', $booking->number), $this->cost($this->cool, ['job_amount' => '0', 'job_category' => (string) Str::uuid()]))->assertSessionHasErrors(['job_amount', 'job_category']);
    }

    public function test_the_page_says_why_it_is_not_in_the_books_and_the_buttons_help(): void
    {
        $gas = $this->part('গ্যাস R32', 1, 40000);
        $booking = $this->finished();
        $this->bill($booking, [['kind' => 'part', 'unit' => 70000, 'qty' => '2.000', 'item' => (string) $gas->getKey()]]);
        $this->asProvider();
        $show = route('panel.service_bookings.show', $booking->number);
        $this->reads($show, [__('service_books.problems.stock', ['note' => 'গ্যাস R32']), __('service_books.trouble.without_stock')]);
        $this->reads(route('panel.service_money.index'), [__('service_books.trouble.title')]);
        $this->post(route('panel.service_jobs.again', $booking->number))->assertSessionHas('error');
        $this->post(route('panel.service_jobs.again', $booking->number), ['how' => 'without_stock'])->assertSessionHas('success');
        $this->reads($show, [__('service_books.entries.title'), 'SL-26-'], [__('service_books.trouble.without_stock')]);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'commerce.service.books.again')->whereNotNull('meta')->count());

        // Written off by the switch, then put in.
        BooksSettings::save($this->shop(), ['auto' => false, 'accounts' => []]);
        $other = $this->finished(['slot' => '14-16']);
        $this->bill($other, [['kind' => 'work', 'unit' => 100000]]);
        $this->asProvider();
        $this->reads(route('panel.service_bookings.show', $other->number), [__('service_books.trouble.off')]);
        $this->post(route('panel.service_jobs.again', $other->number))->assertSessionHas('success');
    }

    public function test_the_settings_and_who_may_what(): void
    {
        $booking = $this->finished();
        $this->bill($booking, [['kind' => 'work', 'unit' => 100000]]);
        $this->asProvider();
        $id = fn (string $code) => (string) DB::table('accounts')->where('business_id', $this->cool->business_id)->where('code', $code)->value('id');
        $this->put(route('panel.service_money.settings'), ['auto' => '1', 'account_cash' => $id('1010'), 'account_bkash' => $id('4010'), 'account_nagad' => $id('1031')])->assertSessionHasErrors('account_bkash');
        $this->put(route('panel.service_money.settings'), ['account_cash' => $id('1010'), 'account_bkash' => $id('1031'), 'account_nagad' => $id('1031')])->assertSessionHasNoErrors();
        $this->assertSame([false, $id('1031'), $id('1010')], [BooksSettings::auto($this->shop()), BooksSettings::accountId($this->shop(), 'bkash'), BooksSettings::accountId($this->shop(), 'cash')]);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'commerce.service.books.settings')->count());

        // A worker who does the job and takes the money sees no income of the business.
        $this->signInStaff($this->shop(), 'data_entry');
        $this->get(route('panel.service_money.index'))->assertForbidden();
        $this->get(route('panel.service_jobs.index'))->assertForbidden();
        $this->put(route('panel.service_money.settings'), [])->assertForbidden();
        $this->get(route('panel.service_bookings.show', $booking->number))->assertOk()->assertDontSee(__('service_books.cards.profit'));

        // Module off: gone.
        DB::table('business_modules')->where('business_id', $this->cool->business_id)->where('module', 'M81')->update(['enabled' => false]);
        $this->asProvider();
        $this->assertContains($this->get(route('panel.service_money.index'))->status(), [302, 403, 404]);
    }

    public function test_an_empty_business_and_a_list_without_a_question_for_each_row(): void
    {
        $this->asProvider();
        $this->reads(route('panel.service_money.index'), [__('service_books.money.none'), __('service_books.money.owed_none')]);
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('panel.service_jobs.index'))->assertOk();
            $this->get(route('panel.service_money.index'))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $this->finished(['slot' => '09-11', 'day' => '2026-12-28']);
        $this->bill(ServiceBooking::query()->latest('id')->first(), [['kind' => 'work', 'unit' => 100000]]);
        $this->asProvider();
        $count();
        $one = $count();

        foreach (['11-13', '14-16', '16-18'] as $slot) {
            $this->bill($this->finished(['slot' => $slot, 'day' => '2026-12-29']), [['kind' => 'work', 'unit' => 100000]]);
        }
        $this->asProvider();
        $this->assertLessThanOrEqual($one + 1, $count());
        $this->nobody();
        $this->assertSame(0, JobBooks::run()['tried']);
    }
}
