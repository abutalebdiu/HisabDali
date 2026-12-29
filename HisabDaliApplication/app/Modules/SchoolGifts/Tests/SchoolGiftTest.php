<?php

namespace App\Modules\SchoolGifts\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\Home\Tests\Ids;
use App\Modules\MosqueDonations\Models\MosqueThing;
use App\Modules\Parties\Models\Party;
use App\Modules\SchoolGifts\Models\SchoolGift;
use App\Modules\SchoolGifts\Support\GiftFigures;
use App\Modules\SchoolGifts\Support\GiftReport;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M73.05 Donations, zakat and grants to a school or madrasa, and things that are given. Added by hand (batch 43). */
class SchoolGiftTest extends TestCase
{
    use RefreshDatabase;
    use SchoolSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchool();
    }

    /** @param array<string, mixed> $form */
    private function send(array $form): TestResponse
    {
        return $this->from(route('panel.school_gifts.create'))->post(route('panel.school_gifts.store'), $form + ['kind' => 'gift', 'who' => 'new', 'name' => 'হাজী আব্দুল মালেক', 'amount' => '৫,০০০', 'account_id' => $this->cash, 'fund_id' => 'auto', 'day' => '2026-12-28', 'form_key' => (string) Str::uuid()]);
    }

    public function test_a_donation_with_a_new_donor_is_written_once_and_has_a_receipt(): void
    {
        $fund = $this->fund();
        $this->complete($this->get(route('panel.school_gifts.index')))->assertSee('এখনো কোনো দান লেখা হয়নি');
        $this->complete($this->get(route('panel.school_gifts.create', ['fund' => $fund->getKey()])))->assertSee('লিল্লাহ বোর্ডিং')->assertSee('এনজিও বিষয়ক ব্যুরো')->assertDontSee('ফান্ড');
        $form = ['mobile' => '০১৭১১০০০৪৬১', 'fund_id' => (string) $fund->getKey(), 'words' => 'বোর্ডিংয়ের চাল', 'form_key' => (string) Str::uuid()];
        $this->send($form)->assertSessionHasNoErrors();
        $this->send($form)->assertSessionHasNoErrors();
        $gift = SchoolGift::query()->sole();
        $v = $gift->voucher;
        $this->assertSame(['school_gift', 500000, (string) $fund->getKey()], [$v->voucher_type, (int) $v->total_paisa, (string) $v->fund_id]);
        $this->assertStringStartsWith('EN', (string) $v->number);
        $this->assertSame([-5000, 5000_00], [$this->books('4971', (string) $v->party_id), Funds::money((string) $this->school->getKey(), (string) $fund->getKey())]);
        $this->assertSame(['donor'], $v->party->roleKeys());

        $this->complete($this->get(route('panel.school_gifts.show', $gift)))->assertSee('হাজী আব্দুল মালেক')->assertSee('৳৫,০০০.০০')->assertSee('আপনাকে ধন্যবাদ');
        $this->complete($this->get(route('panel.school_gifts.receipt', $gift)))->assertSee('হাজী আব্দুল মালেক')->assertSee('লিল্লাহ বোর্ডিং');
        $this->complete($this->get(route('panel.school_gifts.receipt', [$gift, 'paper' => 'thermal80'])));
        $this->complete($this->get(route('panel.school_gifts.statement', $v->party_id)))->assertSee('হাজী আব্দুল মালেক');
        $this->complete($this->get(route('panel.vouchers.show', $v)))->assertSee(route('panel.school_gifts.show', $gift));
        $this->complete($this->get(route('panel.school_gifts.index', ['q' => 'মালেক'])))->assertSee('হাজী আব্দুল মালেক');
    }

    public function test_the_software_asks_back_and_refuses(): void
    {
        $this->send(['amount' => '০'])->assertSessionHasErrors('amount');
        $this->send(['amount' => '10', 'kind' => 'foreign'])->assertSessionHasErrors('kind');
        $this->send(['who' => 'known', 'party_id' => (string) Str::uuid()])->assertSessionHasErrors('party_id');
        $this->send(['fund_id' => (string) Str::uuid()])->assertSessionHasErrors('fund_id');
        // Who gives a grant has a name.
        $this->send(['kind' => 'grant', 'who' => 'nameless'])->assertSessionHasErrors('who');
        // Zakat without a fund for it waits for a yes; with one it goes there by itself.
        $this->send(['kind' => 'zakat', 'who' => 'nameless'])->assertSessionHasErrors(['zakat_yes' => __('school_gifts.errors.zakat_fund', ['fund' => 'সাধারণ তহবিল'])]);
        $this->complete($this->get(route('panel.school_gifts.create')))->assertSee('name="zakat_yes"', false);
        $this->assertSame(0, SchoolGift::query()->count());
        $this->send(['kind' => 'zakat', 'who' => 'nameless', 'zakat_yes' => '1'])->assertSessionHasNoErrors();
        $fund = $this->fund(Fund::ZAKAT);
        $this->send(['kind' => 'zakat', 'who' => 'nameless', 'amount' => '700'])->assertSessionHasNoErrors();
        $this->assertSame([-5700, 700_00], [$this->books('4974'), Funds::money((string) $this->school->getKey(), (string) $fund->getKey())]);
        // Who is written down as giving from abroad.
        $party = People::add($this->school, People::DONOR, ['name' => 'Care Org', 'donor_from' => 'organisation', 'donor_country' => 'UK'], $this->by);
        $this->send(['who' => 'known', 'party_id' => (string) $party->getKey()])->assertSessionHasErrors('party_id');
    }

    public function test_an_entry_is_taken_back_unless_the_fund_has_spent_it(): void
    {
        $fund = $this->fund();
        $gift = $this->gift(1000, ['fund_id' => (string) $fund->getKey()]);
        $cost = $this->cost('food', 600, ['fund_id' => (string) $fund->getKey()]);
        $this->post(route('panel.school_gifts.reverse', $gift), ['reason' => 'ভুল লেখা হয়েছে'])->assertSessionHasErrors('reason');
        Vouchers::reverse($cost, 'ভুল লেখা হয়েছে', $this->by);
        $this->post(route('panel.school_gifts.reverse', $gift), ['reason' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [$this->books('4971'), GiftFigures::between($this->school, '2026-01-01', '2026-12-31')]);
        $this->complete($this->get(route('panel.school_gifts.show', $gift)))->assertSee('এই লেখাটি বাতিল করা হয়েছে');
        $this->complete($this->get(route('panel.school_gifts.index')))->assertSee('বাতিল');
    }

    public function test_reports_agree_with_the_books(): void
    {
        $fund = $this->fund();
        $donor = People::add($this->school, People::DONOR, ['name' => 'সালেহা খাতুন'], $this->by);
        $this->gift(1000);
        $this->gift(2000, ['who' => 'known', 'party_id' => (string) $donor->getKey(), 'fund_id' => (string) $fund->getKey(), 'day' => '2026-11-05']);
        $this->gift(3000, ['who' => 'known', 'party_id' => (string) $donor->getKey(), 'kind' => 'grant']);
        $this->gift(400, ['kind' => 'zakat', 'zakat_yes' => true]);
        $all = GiftFigures::between($this->school, '2026-01-01', '2026-12-31');
        $this->assertSame([6400_00, 4400_00], [$all, GiftFigures::between($this->school, '2026-12-01', '2026-12-31')]);
        $this->assertSame(-6400, $this->books('4971') + $this->books('4974') + $this->books('4983'));

        foreach (GiftReport::BY as $by) {
            $this->assertSame($all, GiftReport::table($this->school, '2026-01-01', '2026-12-31', $by)['total'], $by);
            $this->complete($this->get(route('panel.school_gifts.reports', ['by' => $by])))->assertSee('৬,৪০০');
        }

        $rows = GiftReport::donors($this->school, '2026-01-01', '2026-12-31');
        $this->assertSame([['সালেহা খাতুন', 500000], [null, 140000]], array_map(fn (array $r) => [$r['party']?->name, $r['total']], $rows));
        $this->complete($this->get(route('panel.school_gifts.reports.donors')))->assertSee('সালেহা খাতুন')->assertSee('নাম ছাড়া দান');
        $this->get(route('panel.school_gifts.reports', ['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.school_gifts.reports.donors', ['export' => 'xlsx']))->assertOk();
    }

    public function test_who_gave_is_private(): void
    {
        $donor = People::add($this->school, People::DONOR, ['name' => 'সালেহা খাতুন', 'mobile' => '+8801711000462'], $this->by);
        $gift = $this->gift(7350, ['who' => 'known', 'party_id' => (string) $donor->getKey(), 'hide_name' => true]);
        $this->complete($this->get(route('panel.school_gifts.receipt', $gift)))->assertDontSee('সালেহা')->assertSee('একজন দাতা');
        $log = Ids::without(AuditLog::query()->withoutGlobalScopes()->get()->toJson(JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('7350', $log);
        $this->assertStringNotContainsString('735000', $log);
        $this->assertStringNotContainsString('1711000462', $log);
        $this->assertStringContainsString('education.school.donor.created', $log);
        $this->assertStringNotContainsString('community.', $log);
        $this->assertSame(0, DB::table('notifications')->count());

        // The office takes gifts, but takes nothing back.
        $this->asStaff('data_entry');
        $this->get(route('panel.school_gifts.show', $gift))->assertOk()->assertDontSee(route('panel.school_gifts.reverse', $gift));
        $this->post(route('panel.school_gifts.reverse', $gift), ['reason' => 'ভুল লেখা হয়েছে'])->assertForbidden();
        // Without the key nothing: not the list, not the donor on the list of people, not the sum on the voucher.
        $this->asStaff('viewer');

        foreach (['index', 'create', 'reports', 'reports.donors', 'things.index'] as $page) {
            $this->get(route('panel.school_gifts.'.$page))->assertForbidden();
        }

        $this->get(route('panel.school_gifts.receipt', $gift))->assertForbidden();
        $this->get(route('panel.parties.index'))->assertDontSee('সালেহা');
        // Another school does not know the gift.
        ['business' => $other] = $this->signInOwner('school');
        $this->assertNotSame((string) $other->getKey(), (string) $this->school->getKey());
        $this->get(route('panel.school_gifts.show', $gift))->assertNotFound();
        $this->get(route('panel.school_gifts.statement', $donor))->assertNotFound();
    }

    public function test_things_that_are_given_stand_in_no_account(): void
    {
        $before = Voucher::query()->count();
        $this->complete($this->get(route('panel.school_gifts.things.create')));
        $this->post(route('panel.school_gifts.things.store'), ['who' => 'new', 'name' => 'করিম মিয়া', 'what' => 'চাল', 'how_much' => '২ বস্তা', 'got_on' => '2026-12-28', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $thing = MosqueThing::query()->sole();
        $this->assertSame([$before, 'করিম মিয়া'], [Voucher::query()->count(), $thing->party->name]);
        $this->complete($this->get(route('panel.school_gifts.things.index', ['q' => 'চাল'])))->assertSee('২ বস্তা');
        $this->complete($this->get(route('panel.school_gifts.things.show', $thing)));
        $this->complete($this->get(route('panel.school_gifts.things.receipt', $thing)))->assertSee('করিম মিয়া');
        $this->post(route('panel.school_gifts.things.cancel', $thing), ['reason' => 'ভুল'])->assertSessionHasNoErrors();
        $this->complete($this->get(route('panel.school_gifts.things.show', $thing)))->assertSee('কেটে দেওয়া হয়েছে');
        $this->assertSame(['education.school.thing.cancelled', 'education.school.thing.created'], AuditLog::query()->withoutGlobalScopes()->where('event', 'like', '%.thing.%')->orderBy('event')->pluck('event')->all());
        $this->get(route('panel.mosque_donations.things.index'))->assertRedirect();
    }

    public function test_every_page_in_english(): void
    {
        $donor = People::add($this->school, People::DONOR, ['name' => 'Saleha'], $this->by);
        $gift = $this->gift(100, ['who' => 'known', 'party_id' => (string) $donor->getKey()]);
        $this->withSession(['locale' => 'en']);
        $this->head->forceFill(['locale' => 'en'])->save();
        app()->setLocale('en');

        foreach ([['index'], ['create'], ['show', $gift], ['receipt', $gift], ['reports'], ['reports.donors'], ['statement', $donor], ['things.index'], ['things.create']] as $page) {
            $this->complete($this->get(route('panel.school_gifts.'.$page[0], $page[1] ?? [])));
        }

        $this->get(route('panel.school_gifts.index'))->assertSee('Donations and donors');
        $this->assertSame(array_keys(\Illuminate\Support\Arr::dot((array) __('school_gifts', [], 'bn'))), array_keys(\Illuminate\Support\Arr::dot((array) __('school_gifts', [], 'en'))));
        $this->assertSame(1, Party::query()->withoutGlobalScope('business')->where('name', 'Saleha')->count());
    }
}
