<?php

namespace App\Modules\CoopProfit\Tests;

use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopProfit\Models\ProfitShare;
use App\Modules\CoopProfit\Support\Payouts;
use App\Modules\CoopProfit\Support\ProfitShares;
use App\Modules\Meetings\Models\Meeting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M49.05 The pages (/panel/coop_profit): the steps, paying, permissions, another business, English. Added by hand (batch 31). */
class ProfitPagesTest extends TestCase
{
    use ProfitSetup;
    use RefreshDatabase;

    private const Y = self::YEAR;

    public function test_step_by_step_with_bangla_digits(): void
    {
        CoopSettings::save($this->coop, ['kind' => CoopSettings::REGISTERED]);
        $this->earned(1000);
        $r = fn (string $name, mixed $with = []) => route('panel.coop_profit.'.$name, $with);
        // Before it is closed: a draft, and the way to the closing.
        $this->get($r('index'))->assertOk()->assertSee('২০২৬-২৭')->assertSee('এ পর্যন্ত');
        $this->get($r('show', self::Y))->assertOk()->assertSee('(খসড়া)')->assertSee(route('panel.year_close.show', self::Y), false)->assertDontSee('ভাগের কাজ শুরু করুন');
        $this->get($r('keep', self::Y))->assertRedirect($r('show', self::Y))->assertSessionHas('error');
        $this->closeYear();
        $this->get($r('show', self::Y))->assertOk()->assertSee('৳১,০০০')->assertSee('ভাগের কাজ শুরু করুন');
        $this->get($r('keep', self::Y))->assertOk()->assertSee('value="১৫"', false)->assertSee('value="৩"', false)->assertSee('ধারা ৩৪')->assertDontSee('name="losses"', false);
        $this->get($r('way', self::Y))->assertRedirect($r('keep', self::Y));
        $this->from($r('keep', self::Y))->post($r('keep.store', self::Y), ['reserve' => '১৪', 'reserve_how' => 'percent', 'dev' => '৩', 'dev_how' => 'percent'])->assertRedirect($r('keep', self::Y))->assertSessionHasErrors('reserve');
        $this->post($r('keep.store', self::Y), ['reserve' => '১৫০', 'reserve_how' => 'sum', 'dev' => '৩', 'dev_how' => 'percent', 'other' => '২', 'other_how' => 'percent', 'other_name' => 'শিক্ষা'])->assertRedirect($r('way', self::Y))->assertSessionHasNoErrors();
        $this->get($r('way', self::Y))->assertOk()->assertSee('৳৮০০')->assertSee('এক মাসের ভাগ');
        $this->post($r('way.store', self::Y), ['way' => 'both', 'shares_by' => 'months'])->assertSessionHasErrors('shares_percent');
        $this->post($r('way.store', self::Y), ['way' => 'both', 'shares_by' => 'months', 'shares_percent' => '৫০'])->assertRedirect($r('parts', self::Y));
        // 400 by shares (300, 100), 400 by savings (320, 80).
        $this->get($r('parts', self::Y))->assertOk()->assertSee('৳৬২০')->assertSee('৳১০০')->assertSee('৳৮০')->assertSee('শেয়ার-মাস ৬০');
        $this->get($r('parts', [self::Y, 'member' => $this->id(2)]))->assertOk()->assertSee('রহিমা বেগম-এর ভাগ বদলান');
        $this->post($r('change', self::Y), ['party_id' => $this->id(2), 'do' => 'sum', 'sum' => '২০০'])->assertSessionHasErrors('why');
        $this->post($r('change', self::Y), ['party_id' => $this->id(2), 'do' => 'sum', 'sum' => '২০০', 'why' => 'সভার সিদ্ধান্ত'])->assertRedirect($r('parts', self::Y))->assertSessionHasNoErrors();
        $this->get($r('parts', self::Y))->assertOk()->assertSee('সভার সিদ্ধান্ত')->assertSee('নিয়মে হতো ৳১০০');
        $this->get($r('print', self::Y))->assertOk()->assertSee('এখনো ঠিক হয়নি')->assertSee('রহিমা বেগম')->assertDontSee('01711');
        $this->get($r('excel', self::Y))->assertOk()->assertHeader('content-disposition');
        $page = $this->get($r('agree', self::Y))->assertOk()->assertSee('ঠিক করে হিসাবে লিখুন');
        $seal = $this->sealOf($page);
        $this->post($r('book', self::Y), ['day' => '2027-06-30', 'words' => 'সভা হয়েছে', 'seal' => $seal])->assertRedirect($r('agree', self::Y))->assertSessionHasErrors('day');
        $this->post($r('book', self::Y), ['day' => '2027-07-11', 'words' => 'সভা হয়েছে', 'seal' => $seal])->assertSessionHasErrors('day');
        $this->post($r('book', self::Y), ['day' => '2027-07-10', 'seal' => $seal])->assertSessionHasErrors('words');
        $this->post($r('book', self::Y), ['day' => '2027-07-10', 'words' => 'সাধারণ সভায় সবাই', 'seal' => $seal])->assertRedirect($r('show', self::Y))->assertSessionHas('success');
        $this->get($r('show', self::Y))->assertOk()->assertSee('মুনাফা ভাগ হয়েছে')->assertSee('সাধারণ সভায় সবাই')->assertSee('সংরক্ষিত তহবিল')->assertSee('৳২০০');
        $this->get($r('keep', self::Y))->assertRedirect($r('show', self::Y));
        $this->get($r('index'))->assertOk()->assertSee('৩ জন সদস্য')->assertSee('৳৩০');
        $voucher = Voucher::query()->where('voucher_type', 'coop_profit')->first();
        $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee($r('show', self::Y), false);
        $this->post($r('undo', self::Y), ['reason' => 'সভায় বদলেছে'])->assertRedirect($r('show', self::Y))->assertSessionHas('success');
        $this->get($r('show', self::Y))->assertOk()->assertSee('কাজ চালিয়ে যান')->assertSee('বাতিল করা হয়েছে');
    }

    public function test_the_meeting_that_agreed_can_be_chosen(): void
    {
        if (! class_exists(Meeting::class) || ! Schema::hasTable('meetings')) {
            $this->markTestSkipped('Meetings (M49.06) are not there.');
        }

        $meeting = (new Meeting)->forceFill(['business_id' => $this->coop->getKey(), 'kind' => 'annual', 'number' => 3, 'day' => '2027-07-09', 'state' => Meeting::HELD]);
        $meeting->save();
        $this->earned(1000);
        $this->closeYear();
        $this->drafted();
        $id = (string) $meeting->getKey();
        $seal = $this->sealOf($this->get(route('panel.coop_profit.agree', self::Y))->assertOk()->assertSee('value="'.$id.'"', false));
        $this->post(route('panel.coop_profit.book', self::Y), ['day' => '2027-07-09', 'meeting_id' => $id, 'seal' => $seal])->assertRedirect(route('panel.coop_profit.show', self::Y))->assertSessionHasNoErrors();
        $this->assertSame($id, ProfitShares::of($this->coop, self::Y)->meeting_id);
        $this->get(route('panel.coop_profit.show', self::Y))->assertOk()->assertSee($meeting->label());
    }

    public function test_paying_from_the_page(): void
    {
        $this->booked();
        $r = fn (string $name, mixed $with = []) => route('panel.coop_profit.'.$name, $with);
        $this->get($r('pay'))->assertOk()->assertSee('আব্দুল করিম')->assertSee('রহিমা বেগম')->assertSee('৳৭২৭.৫০')->assertSee('সমবায় উন্নয়ন তহবিলে জমা')->assertDontSee('জসিম উদ্দিন');
        $this->get($r('pay', ['q' => '২']))->assertOk()->assertSee('রহিমা বেগম')->assertDontSee('আব্দুল করিম');
        $form = ['day' => '2027-07-10', 'form_key' => (string) Str::uuid()];
        $this->from($r('pay'))->post($r('pay.store'), $form + ['to' => 'savings', 'sums' => [$this->id(1) => '১০০']])->assertRedirect($r('pay'))->assertSessionHasErrors('pick');
        $this->post($r('pay.store'), $form + ['to' => (string) Str::uuid(), 'pick' => [$this->id(1)], 'sums' => [$this->id(1) => '১০০']])->assertSessionHasErrors('to');
        $this->post($r('pay.store'), $form + ['to' => 'savings', 'pick' => [$this->id(1)], 'sums' => [$this->id(1) => '৭২৮', $this->id(2) => '৫']])->assertSessionHasErrors('pick');
        $this->assertSame(970_00, array_sum(Payouts::open($this->coop)));
        // Only who is ticked; one person leads to the receipt.
        $this->post($r('pay.store'), $form + ['to' => 'savings', 'pick' => [$this->id(1)], 'sums' => [$this->id(1) => '৭০০.৫০', $this->id(2) => '৫']])->assertRedirect($r('receipt', $one = Payouts::given($this->coop)->first()))->assertSessionHas('success');
        $this->assertSame([27_00, 242_50], [Payouts::of($this->members[1]), Payouts::of($this->members[2])]);
        $this->get($r('receipt', $one))->assertOk()->assertSee('আব্দুল করিম')->assertSee('তাঁর সঞ্চয়ে জমা')->assertSee('২৭');
        $this->get($r('receipt', [$one, 'paper' => 'thermal80']))->assertOk();
        $this->get(route('panel.vouchers.show', $one))->assertOk()->assertSee($r('receipt', $one), false);
        $this->post($r('pay.store'), ['form_key' => (string) Str::uuid(), 'to' => $this->coopCash] + $form + ['pick' => [$this->id(1), $this->id(2)], 'sums' => [$this->id(1) => '27', $this->id(2) => '242.50']])->assertRedirect($r('given'));
        $this->get($r('pay'))->assertOk()->assertSee('কারও লভ্যাংশ বাকি নেই');
        $this->post($r('fund'), ['kind' => 'fund', 'sum' => '৩১', 'to' => $this->coopCash, 'day' => '2027-07-10', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('sum');
        $this->post($r('fund'), ['kind' => 'fund', 'sum' => '৩০', 'to' => $this->coopCash, 'day' => '2027-07-10', 'form_key' => (string) Str::uuid()])->assertRedirect($r('given'));
        $this->assertSame(0, Payouts::fund($this->coop));
        $this->get($r('given'))->assertOk()->assertSee('সমবায় উন্নয়ন তহবিল')->assertSee('রহিমা বেগম');
        $this->post($r('given.undo', $one), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post($r('given.undo', $one), ['reason' => 'ভুল নামে লেখা'])->assertRedirect($r('given'))->assertSessionHas('success');
        $this->assertSame(700_50, Payouts::of($this->members[1]));
        $this->get($r('pay.print'))->assertOk()->assertSee('স্বাক্ষর')->assertSee('আব্দুল করিম')->assertDontSee('01711');
        $this->get(route('panel.coop_members.show', $this->members[1]))->assertOk()->assertSee('লভ্যাংশ')->assertSee('৳৭০০.৫০');
        $this->get($r('report'))->assertOk()->assertSee('২০২৬-২৭')->assertSee('৳১,০০০');
        $this->get($r('report', ['by' => 'member']))->assertOk()->assertSee('১. আব্দুল করিম')->assertSee('৳৭২৭.৫০');
        $this->get($r('report', ['by' => 'member', 'export' => 'xlsx']))->assertOk();
        $this->get(route('panel.year_close.show', self::Y))->assertOk();
    }

    public function test_who_may_see_and_who_may_write(): void
    {
        $this->booked();
        [$voucher] = $this->paid([1 => 100]);
        $pages = array_map(fn (mixed $p) => route('panel.coop_profit.'.$p[0], $p[1] ?? []), [['index'], ['show', self::Y], ['print', self::Y], ['excel', self::Y], ['pay'], ['pay.print'], ['given'], ['receipt', $voucher], ['report']]);

        // Who collects sees neither the pages nor the box on the member's page, nor the line in the passbook.
        $this->asCoopStaff('data_entry');
        array_map(fn (string $url) => $this->get($url)->assertForbidden(), $pages);
        $this->get(route('panel.coop_members.show', $this->members[1]))->assertOk()->assertDontSee('coop_profit_title', false)->assertDontSee('৳৬২৭.৫০');
        $this->get(route('panel.coop_passbook.show', [$this->members[1], 'period' => 'custom', 'from' => '2027-07-01', 'to' => '2027-07-10']))->assertOk()->assertDontSee('বছরের মুনাফার ভাগ')->assertDontSee('লভ্যাংশ পাবেন');
        $this->get(route('panel.vouchers.show', $voucher))->assertForbidden();

        // Seeing is not writing.
        $this->asCoopStaff('viewer', with: ['community.association.profit.view']);
        $this->get($pages[0])->assertOk()->assertDontSee('লভ্যাংশ দিন');
        $this->get($pages[1])->assertOk()->assertDontSee('এই ভাগ বাতিল করুন');
        $this->get($pages[4])->assertOk()->assertDontSee('name="pick[]"', false)->assertDontSee('name="sum"', false);

        foreach ([['keep', 'get'], ['way', 'get'], ['agree', 'get'], ['keep.store', 'post'], ['way.store', 'post'], ['change', 'post'], ['book', 'post'], ['undo', 'post']] as [$name, $how]) {
            $this->{$how}(route('panel.coop_profit.'.$name, self::Y))->assertForbidden();
        }

        $this->post(route('panel.coop_profit.pay.store'))->assertForbidden();
        $this->post(route('panel.coop_profit.fund'))->assertForbidden();
        $this->post(route('panel.coop_profit.given.undo', $voucher))->assertForbidden();
    }

    public function test_another_association_and_the_module_switched_off(): void
    {
        $this->booked();
        [$voucher] = $this->paid([1 => 100]);
        ['business' => $other] = $this->signInOwner('cooperative');
        BusinessModule::query()->updateOrCreate(['business_id' => $other->id, 'module' => 'M49'], ['enabled' => true]);
        $this->freshAccess();
        $this->get(route('panel.coop_profit.index'))->assertOk()->assertDontSee('৳১,০০০');
        $this->get(route('panel.coop_profit.show', self::Y))->assertNotFound();
        $this->get(route('panel.coop_profit.receipt', $voucher))->assertNotFound();
        $this->post(route('panel.coop_profit.given.undo', $voucher), ['reason' => 'ভুল হয়েছে'])->assertNotFound();
        $this->refused('not_member', fn () => Payouts::pay($other, [$this->id(1) => 100], ['to' => 'savings', 'day' => '2027-07-10', 'key' => (string) Str::uuid()], $this->coopUserId));
        $this->asCoopOwner();
        BusinessModule::query()->updateOrCreate(['business_id' => $this->coop->id, 'module' => 'M49'], ['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.coop_profit.index'))->getStatusCode());
    }

    public function test_every_page_in_english_without_a_missing_word(): void
    {
        $this->earned(1000);
        $pages = [['index'], ['show', self::Y], ['pay'], ['pay.print'], ['given'], ['report'], ['report', ['by' => 'member']]];
        $steps = [['keep', self::Y], ['way', self::Y], ['parts', self::Y], ['parts', [self::Y, 'member' => $this->id(1)]], ['print', self::Y], ['agree', self::Y]];
        $look = function (array $routes) {
            foreach ($routes as $p) {
                foreach (['en', 'bn'] as $lang) {
                    $html = $this->withSession(['locale' => $lang])->get(route('panel.coop_profit.'.$p[0], $p[1] ?? []))->assertOk()->getContent();
                    $this->assertDoesNotMatchRegularExpression('/coop_profit\.(?!pay\b)[a-z_]+\.[a-z_]+/', (string) preg_replace('/(href|action|src)="[^"]*"/', '', $html), $p[0].' '.$lang);
                }
            }
        };
        $look($pages);
        $this->closeYear();
        $look($pages);
        $this->drafted(['way' => 'both', 'shares_bp' => 5000], ['dev' => ['how' => 'percent', 'value' => 300], 'other' => ['how' => 'sum', 'value' => 10_00]]);
        ProfitShares::change($this->coop, self::Y, $this->id(1), 0, 'Asked for it', $this->coopUserId);
        $look([...$pages, ...$steps]);
        $this->agreed();
        [$voucher] = $this->paid([2 => 10], $this->coopCash);
        $look([...$pages, ['print', self::Y], ['receipt', $voucher]]);
    }

    /** ৳1,000 with 3% for the development fund: 727.50 and 242.50 by share-months. */
    private function booked(): ProfitShare
    {
        $this->earned(1000);
        $this->closeYear();

        return $this->shared(keep: ['dev' => ['how' => 'percent', 'value' => 300]]);
    }

    private function sealOf(TestResponse $page): string
    {
        $this->assertSame(1, preg_match('/name="seal" value="([0-9a-f]{40})"/', $page->getContent(), $m));

        return $m[1];
    }
}
