<?php

namespace App\Modules\SchoolOrders\Tests;

use App\Models\Voucher;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Parties\Models\Party;
use App\Modules\SchoolOrders\Database\Seeders\SchoolOrderDemo;
use App\Modules\SchoolOrders\Models\BookList;
use App\Modules\SchoolOrders\Models\School;
use App\Modules\SchoolOrders\Models\SchoolOrder;
use App\Modules\SchoolOrders\Support\OrderBook;
use App\Modules\SchoolOrders\Support\SchoolNews;
use App\Modules\SchoolOrders\Support\SchoolOrders;
use App\Modules\SchoolOrders\Support\Schools;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M66.03 The pages of schools as people use them, on a phone and in Bangla. Added by hand (batch 39). */
class SchoolPagesTest extends TestCase
{
    use RefreshDatabase;
    use SchoolSetup;

    public function test_a_school_and_its_list_are_written_in_bangla(): void
    {
        $this->clean($this->get(route('panel.schools.create')));
        $data = ['party_name' => 'সবুজ উচ্চ বিদ্যালয়', 'party_mobile' => '০১৭১২৩৪৫৬৭৮', 'kind' => 'school', 'eiin' => '১২৩৪৫৬', 'contact_post' => 'প্রধান শিক্ষক', 'discount_percent' => '৭.৫', 'credit_days' => '৪৫'];
        $this->post(route('panel.schools.store'), ['eiin' => '123'] + $data)->assertSessionHasErrors('eiin');
        $this->post(route('panel.schools.store'), ['contact_post' => 'স্যার ০১৭১২৩৪৫৬৭৮'] + $data)->assertSessionHasErrors('contact_post');
        $this->post(route('panel.schools.store'), ['party_name' => ''] + $data)->assertSessionHasErrors('party_id');
        $this->post(route('panel.schools.store'), $data)->assertSessionHasNoErrors();
        $school = School::query()->with('party')->sole();
        $this->assertSame(['123456', '7.50', 45, '+8801712345678'], [$school->eiin, $school->discount_percent, $school->party->credit_days, $school->party->mobile]);
        $this->assertContains('customer', $school->party->roleKeys());
        // The same customer is one school only.
        $this->post(route('panel.schools.store'), ['kind' => 'college', 'party_id' => $school->party_id])->assertSessionHasErrors('party_id');

        $this->book('বাংলা পাঠ', ['year' => 2027]);
        $this->book('রুল খাতা', ['kind' => 'exercise_book']);
        $list = ['school_id' => $school->id, 'class_key' => 'c9', 'section' => 'বিজ্ঞান', 'year' => '২০২৭', 'lines' => [['good' => 'বাংলা পাঠ (2027)', 'qty' => ''], ['good' => 'রুল খাতা', 'qty' => '৬'], ['good' => '', 'qty' => ''], ['good' => 'রুল খাতা', 'qty' => '২']]];
        $this->clean($this->get(route('panel.book_lists.create', ['school' => $school->id])))->assertSee('school_goods');
        $this->post(route('panel.book_lists.store'), ['lines' => [['good' => 'নেই এমন বই', 'qty' => '1']]] + $list)->assertSessionHasErrors('lines.0.good');
        $this->post(route('panel.book_lists.store'), $list)->assertSessionHasNoErrors();
        $row = BookList::query()->with('lines')->sole();
        $this->assertSame([2027, ['1.000', '8.000']], [$row->year, $row->lines->pluck('qty')->all()]);
        $this->post(route('panel.book_lists.store'), $list)->assertSessionHasErrors('class_key');
        $this->clean($this->get(route('panel.book_lists.show', $row)))->assertSee('৯ম শ্রেণি, বিজ্ঞান');
        // Next year's list from this one.
        $this->clean($this->get(route('panel.book_lists.create', ['from' => $row->id])))->assertSee('value="২০২৮"', false)->assertSee('রুল খাতা');
        $this->put(route('panel.book_lists.update', $row), ['lines' => [['good' => 'রুল খাতা', 'qty' => '৫']]] + $list)->assertSessionHasNoErrors();
        $this->assertSame(1, $row->lines()->count());
        // A school with a list is closed, not deleted.
        $this->delete(route('panel.schools.destroy', $school))->assertSessionHas('error');
        $this->post(route('panel.schools.state', $school), ['open' => 0]);
        $this->assertFalse($school->fresh()->isOpen());
        $this->delete(route('panel.book_lists.destroy', $row))->assertRedirect();
        $this->assertSame(0, BookList::query()->count());
    }

    public function test_an_order_from_the_pupils_to_the_bill(): void
    {
        $this->goods();
        $this->clean($this->get(route('panel.school_orders.create')))->assertSee('Green School');
        $this->clean($this->get(route('panel.school_orders.create', ['school' => $this->school->id])))->assertSee('pupils['.$this->six->id.']', false);
        $url = route('panel.school_orders.create', ['school' => $this->school->id, 'step' => 2, 'pupils' => [$this->six->id => '১০']]);
        $form = $this->clean($this->get($url))->assertSee('জনে ৩')->assertSee('আছে ২০০, লাগবে ৩০');
        preg_match_all('/name="lines\[(\d+)\]\[qty\]"\s+value="([^"]*)"/u', (string) $form->getContent(), $m);
        $this->assertSame(['১০', '১০', '৩০'], array_slice($m[2], 0, 3));

        $l = fn ($good, string $qty, string $rate) => ['item' => $good->item_id, 'list' => $this->six->id, 'qty' => $qty, 'rate' => $rate, 'percent' => '১০'];
        $data = ['form_key' => (string) Str::uuid(), 'school_id' => $this->school->id, 'year' => '২০২৭', 'needed_by' => '2026-12-31', 'pupils' => [$this->six->id => '১০'],
            'lines' => [$l($this->bangla, '১০', '১৫০'), $l($this->maths, '', '২০০'), $l($this->copy, '৩০', '৪০'), 1000 => ['good' => 'Maths One', 'qty' => '২', 'rate' => '১৯০', 'percent' => '', 'class_key' => 'c7'], 1001 => ['good' => '', 'qty' => '', 'rate' => '', 'percent' => '10', 'class_key' => '']]];
        $this->from($url)->post(route('panel.school_orders.store'), ['lines' => []] + $data)->assertSessionHasErrors('lines');
        $this->from($url)->post(route('panel.school_orders.store'), ['needed_by' => '2026-12-01'] + $data)->assertRedirect($url)->assertSessionHasErrors('needed_by');
        $this->clean($this->get($url));
        $this->from($url)->post(route('panel.school_orders.store'), ['lines' => [1000 => ['good' => 'Maths One', 'qty' => ['1'], 'rate' => '1']]] + $data)->assertSessionHasErrors('lines.1000.qty');
        $this->post(route('panel.school_orders.store'), $data)->assertSessionHasNoErrors();
        $order = SchoolOrder::query()->with('quotation')->sole();
        // 10 x 150 + 30 x 40, less 10%, and 2 x 190.
        $this->assertSame([281000, 'c7'], [(int) $order->quotation->total_paisa, $order->lines()->whereNull('book_list_id')->value('class_key')]);

        $this->clean($this->get(route('panel.school_orders.index')))->assertSee('Green School')->assertSee($order->number());
        $this->clean($this->get(route('panel.school_orders.show', $order)))->assertSee('৬ষ্ঠ শ্রেণি')->assertSee('৭ম শ্রেণি');
        $this->clean($this->get(route('panel.school_orders.deliver', $order)));
        // Class by class: the page of class seven has only its one line.
        $page = $this->clean($this->get(route('panel.school_orders.deliver', ['order' => $order->id, 'class' => 1])));
        $this->assertSame(1, preg_match_all('/name="lines\[/', (string) $page->getContent()));

        $lines = array_map(fn (string $n) => strtr($n, ['1' => '১', '0' => '০']), $this->lines($order, [(string) $this->bangla->item_id => '10', (string) $this->copy->item_id => '10']));
        $move = ['form_key' => (string) Str::uuid(), 'day' => '2026-12-28', 'to_name' => 'প্রধান শিক্ষক', 'lines' => $lines];
        $this->post(route('panel.school_orders.deliver.store', $order), ['lines' => []] + $move)->assertSessionHasErrors('lines');
        $this->post(route('panel.school_orders.deliver.store', $order), $move)->assertSessionHasNoErrors()->assertRedirect(route('panel.school_orders.show', $order));
        $this->clean($this->get(route('panel.school_orders.index', ['tab' => 'bill'])))->assertSee('Green School');
        $this->clean($this->get(route('panel.school_orders.bill', $order)));
        $this->post(route('panel.school_orders.bill.store', $order), ['form_key' => (string) Str::uuid()] + $move)->assertSessionHasNoErrors();
        $this->assertSame(171000, $this->owes($this->school)); // (1500 + 400) x 90%
        $this->get(route('panel.school_orders.bill', $order))->assertRedirect(route('panel.school_orders.show', $order));
        $this->clean($this->get(route('panel.school_orders.bill', ['order' => $order->id, 'all' => 1])));
        // Four maths books are not there: said on the page, nothing written.
        $this->from(route('panel.school_orders.deliver', $order))->post(route('panel.school_orders.deliver.store', $order), ['form_key' => (string) Str::uuid(), 'bill' => 1, 'lines' => $this->lines($order, [(string) $this->maths->item_id => '2'])] + $move)->assertSessionHas('error');
        $this->assertSame(1, SchoolOrders::challans($order)->count());

        foreach (['schools.show' => $this->school, 'school_orders.show' => $order] as $route => $of) {
            $this->clean($this->get(route('panel.'.$route, $of)))->assertSee('১,৭১০');
        }
        $this->put(route('panel.school_orders.update', $order), ['needed_by' => '2027-01-10', 'year' => '২০২৮'])->assertSessionHasNoErrors();
        $this->assertSame(['2027-01-10', 2028], [$order->fresh()->needed_by->toDateString(), $order->fresh()->year]);
        $this->post(route('panel.school_orders.cancel', $order), ['word' => 'আর লাগবে না'])->assertSessionHas('error');
        $this->post(route('panel.school_orders.end', $order), ['word' => 'আর লাগবে না'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.school_orders.show', $order)))->assertSee('আর লাগবে না');
        $this->post(route('panel.school_orders.resume', $order))->assertRedirect();
        $this->assertNull($order->fresh()->ended_on);
    }

    public function test_an_order_written_anew_starts_with_what_was_ordered(): void
    {
        $this->goods();
        $old = $this->order(7, percent: '4');
        $this->clean($this->get(route('panel.school_orders.create', ['from' => $old->id])))->assertSee($old->number())->assertSee('value="২১"', false)->assertSee('name="replaces" value="'.$old->id.'"', false);
        $this->clean($this->get(route('panel.school_orders.show', $old)))->assertSee(route('panel.school_orders.create', ['from' => $old->id]), false);
    }

    public function test_the_common_forms_come_filled_in(): void
    {
        $this->goods();
        // The set of one pupil on a sale.
        $page = $this->followingRedirects()->post(route('panel.book_lists.sell', $this->six))->assertOk();
        foreach ([$this->bangla, $this->maths, $this->copy] as $g) {
            $this->assertMatchesRegularExpression('/<option value="'.$g->item_id.'"[^>]*selected/u', (string) $page->getContent());
        }

        // Money for one bill.
        $order = $this->order(20);
        $one = $this->deliver($order, [(string) $this->bangla->item_id => '4'], true);
        $two = $this->deliver($order, [(string) $this->bangla->item_id => '6'], true);
        $page = $this->followingRedirects()->get(route('panel.schools.money', ['school' => $this->school->id, 'bill' => $two->voucher_id]))->assertOk();
        $this->assertMatchesRegularExpression('/name="allocations\['.$two->voucher_id.'\]"\s+value="810"/', (string) $page->getContent());
        $this->assertDoesNotMatchRegularExpression('/name="allocations\['.$one->voucher_id.'\]"\s+value="\d/', (string) $page->getContent());
        $this->followingRedirects()->get(route('panel.schools.money', $this->school))->assertOk()->assertSee('Green School');

        // What to buy of one publisher on a purchase.
        $this->clean($this->get(route('panel.school_orders.to_buy')))->assertSee('South House')->assertSee('২০');
        $page = $this->followingRedirects()->post(route('panel.school_orders.buy'), ['publisher' => 'South House'])->assertOk();
        $this->assertMatchesRegularExpression('/<option value="'.$this->maths->item_id.'"[^>]*selected/u', (string) $page->getContent());
        $this->assertDoesNotMatchRegularExpression('/<option value="'.$this->bangla->item_id.'"[^>]*selected/u', (string) $page->getContent());
    }

    public function test_the_list_for_parents_has_prices_and_no_stock(): void
    {
        $this->goods();
        $page = $this->clean($this->get(route('panel.book_lists.print', $this->six)))->assertSee('Green School')->assertSee('Bangla One')->assertSee('৳৪৭০.০০')->assertSee('North House');
        $this->assertStringNotContainsString('আছে', strip_tags((string) preg_replace('/<(style|script)\b.*?<\/\1>/su', '', (string) $page->getContent())));
    }

    public function test_every_page_in_english_empty_and_full(): void
    {
        foreach (['school_orders.index', 'schools.index', 'schools.create', 'book_lists.index', 'school_orders.to_buy', 'school_orders.report'] as $route) {
            $this->english(route('panel.'.$route));
        }

        $this->goods();
        $order = $this->order();
        $this->deliver($order, [(string) $this->bangla->item_id => '3'], true);
        $this->deliver($order, [(string) $this->copy->item_id => '3']);
        DB::table('quotation_lines')->update(['description' => 'x']);
        $urls = [route('panel.school_orders.index'), route('panel.school_orders.index', ['tab' => 'bill']), route('panel.school_orders.index', ['tab' => 'done']), route('panel.school_orders.create'), route('panel.school_orders.create', ['school' => $this->school->id]), route('panel.school_orders.create', ['school' => $this->school->id, 'step' => 2, 'pupils' => [$this->six->id => 5]]),
            route('panel.school_orders.show', $order), route('panel.school_orders.deliver', $order), route('panel.school_orders.bill', $order), route('panel.school_orders.to_buy', ['order' => $order->id]), route('panel.schools.index'), route('panel.schools.show', $this->school), route('panel.schools.edit', $this->school),
            route('panel.book_lists.index'), route('panel.book_lists.create'), route('panel.book_lists.show', $this->six), route('panel.book_lists.edit', $this->six)];
        foreach (['school', 'class', 'publisher'] as $by) {
            $urls[] = route('panel.school_orders.report', ['by' => $by]);
        }
        foreach ($urls as $url) {
            $this->english($url);
        }
    }

    public function test_print_and_excel(): void
    {
        $this->goods();
        $order = $this->order();
        $this->deliver($order, [(string) $this->bangla->item_id => '3'], true);

        foreach ([route('panel.schools.index'), route('panel.schools.show', $this->school), route('panel.school_orders.index'), route('panel.school_orders.to_buy'), route('panel.school_orders.report', ['by' => 'publisher'])] as $url) {
            $to = fn (string $f) => $url.(str_contains($url, '?') ? '&' : '?').'export='.$f;
            $this->clean($this->get($to('pdf')));
            $this->assertStringContainsString('spreadsheet', (string) $this->get($to('xlsx'))->assertOk()->headers->get('content-type'));
        }
    }

    public function test_who_may_see_and_do_what(): void
    {
        $this->goods();
        $order = $this->order();
        $this->assertNotContains('commerce.book_shop.school.view', Permissions::templates()['viewer']);

        $this->only(['core.sales.sale.view']);
        $this->get(route('panel.school_orders.index'))->assertForbidden();
        $this->get(route('panel.schools.show', $this->school))->assertForbidden();

        $this->only(['commerce.book_shop.school.view']);
        $page = $this->clean($this->get(route('panel.school_orders.show', $order)));
        $page->assertDontSee(route('panel.school_orders.deliver', $order), false)->assertDontSee(route('panel.school_orders.cancel', $order), false);
        $this->get(route('panel.schools.show', $this->school))->assertOk();
        foreach (['school_orders.create', 'schools.create', 'book_lists.create'] as $route) {
            $this->get(route('panel.'.$route))->assertForbidden();
        }
        $this->post(route('panel.book_lists.sell', $this->six))->assertForbidden();
        $this->post(route('panel.school_orders.cancel', $order), ['word' => 'no more'])->assertForbidden();

        // A challan, but no bill.
        $this->only(['commerce.book_shop.school.view', 'commerce.book_shop.school.manage', 'core.sales.challan.create']);
        $data = ['form_key' => (string) Str::uuid(), 'day' => '2026-12-28', 'to_name' => 'Office', 'lines' => $this->lines($order, [(string) $this->bangla->item_id => '1'])];
        $this->post(route('panel.school_orders.deliver.store', $order), $data + ['bill' => 1])->assertForbidden();
        $this->post(route('panel.school_orders.deliver.store', $order), $data)->assertSessionHasNoErrors();
        $this->assertSame('prepared', SchoolOrders::challans($order)->first()->status);
        $this->get(route('panel.school_orders.bill', $order))->assertForbidden();
        // Days to pay are a term of the customer: not theirs to change.
        $this->put(route('panel.schools.update', $this->school), ['kind' => 'college', 'discount_percent' => '10', 'credit_days' => '300'])->assertSessionHasNoErrors();
        $this->assertSame(['college', 30], [$this->school->fresh()->kind, $this->school->party->fresh()->credit_days]);
    }

    public function test_another_shop_sees_nothing_and_no_number_is_on_the_pages(): void
    {
        $this->goods();
        $order = $this->order();
        Party::query()->whereKey($this->school->party_id)->update(['mobile' => '+8801799887766']);

        foreach ([route('panel.schools.index'), route('panel.schools.show', $this->school), route('panel.schools.edit', $this->school), route('panel.school_orders.index'), route('panel.school_orders.show', $order), route('panel.school_orders.deliver', $order), route('panel.schools.create'), route('panel.book_lists.print', $this->six)] as $url) {
            $html = strtr((string) $this->get($url)->assertOk()->getContent(), array_combine(preg_split('//u', '০১২৩৪৫৬৭৮৯', -1, PREG_SPLIT_NO_EMPTY), range(0, 9)));
            $this->assertStringNotContainsString('1799887766', $html, $url);
        }

        [, $other] = $this->owner('books');
        DB::table('business_modules')->updateOrInsert(['business_id' => $other->id, 'module' => 'M66'], ['id' => (string) Str::uuid(), 'enabled' => true]);
        $this->freshAccess();
        $this->get(route('panel.school_orders.index'))->assertOk()->assertDontSee('Green School');
        foreach (['schools.show' => $this->school, 'school_orders.show' => $order, 'school_orders.deliver' => $order, 'book_lists.show' => $this->six, 'book_lists.print' => $this->six] as $route => $of) {
            $this->get(route('panel.'.$route, $of))->assertNotFound();
        }
        $this->post(route('panel.school_orders.store'), ['form_key' => (string) Str::uuid(), 'school_id' => $this->school->id, 'year' => 2027, 'lines' => [['item' => $this->bangla->item_id, 'qty' => '1', 'rate' => '1']]])->assertNotFound();
    }

    public function test_one_line_in_the_morning_and_what_goes_when_the_account_goes(): void
    {
        $this->goods();
        $this->order();
        $this->order(2, ['needed_by' => '2027-01-20']);
        $this->assertSame(0, SchoolNews::run()); // noon
        $this->clockAt('2026-12-29 08:20');
        $this->assertSame(1, SchoolNews::run());
        SchoolNews::run();
        $all = Notification::query()->where('type', 'school_order.day')->where('channel', Notification::IN_APP)->get();
        $this->assertCount(1, $all);
        $this->assertStringContainsString('৩ দিনের মধ্যে ১টা', $all->first()->body);
        $this->assertStringNotContainsString('Green', json_encode($all->first()->getAttributes(), JSON_UNESCAPED_UNICODE));
        $this->clockAt('2027-01-02 08:20');
        SchoolNews::run();
        $this->assertStringContainsString('পেরিয়েছে', Notification::query()->where('type', 'school_order.day')->where('channel', Notification::IN_APP)->orderByDesc('created_at')->first()->body);

        Schools::change($this->business, $this->school, ['kind' => 'school', 'contact_post' => 'Head teacher', 'eiin' => '123456'], $this->by());
        Schools::forget($this->by());
        $this->assertSame('123456', $this->school->fresh()->eiin); // the shop is open
        DB::table('businesses')->where('id', $this->business->id)->update(['status' => 'closed']);
        Schools::forget($this->by());
        $this->assertSame([null, null], [$this->school->fresh()->eiin, $this->school->fresh()->contact_post]);
    }

    public function test_the_demo_stands_once(): void
    {
        SchoolOrderDemo::fill($this->business, $this->by());
        $this->assertSame(0, School::query()->count()); // no goods yet
        foreach (['ক', 'খ', 'গ', 'ঘ'] as $i => $n) {
            $this->buy($this->book('নমুনা বই '.$n, ['publisher' => 'নমুনা প্রকাশনী']), (string) (5 + $i));
        }
        SchoolOrderDemo::fill($this->business, $this->by());
        SchoolOrderDemo::fill($this->business, $this->by());
        $this->assertSame([2, 2, 2, 1, 1], [School::query()->count(), BookList::query()->count(), SchoolOrder::query()->count(), Voucher::query()->where('voucher_type', 'sale')->count(), DB::table('challans')->count()]);
        $this->assertSame(2, OrderBook::only(SchoolOrders::query($this->business), 'deliver')->count());
        $this->assertSame(0, Party::query()->whereIn('id', School::query()->select('party_id'))->whereNotNull('mobile')->count());
        foreach (['school_orders.index', 'schools.index', 'book_lists.index', 'school_orders.to_buy'] as $route) {
            $this->clean($this->get(route('panel.'.$route)))->assertSee('নমুনা');
        }
    }
}
