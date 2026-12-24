<?php

namespace App\Modules\MosqueDonations\Tests;

use App\Models\BusinessModule;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Funds\Models\Fund;
use App\Modules\MosqueCosts\Support\Projects;
use App\Modules\MosqueDonations\Models\MosqueDonation;
use App\Modules\MosqueDonations\Models\MosqueThing;
use App\Modules\MosqueDonations\Support\Donations;
use App\Modules\MosqueDonations\Support\DonationSettings;
use App\Modules\MosqueDonations\Support\Subscriptions;
use App\Modules\MosqueDonations\Support\Things;
use App\Modules\Parties\Models\Party;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M48.02 The pages: forms in Bangla digits, a yes that is asked for, receipts, the sheet, who sees what, English. Added by hand (batch 30). */
class DonationPagesTest extends TestCase
{
    use DonationSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDonations();
    }

    private function to(string $page, mixed $with = []): string
    {
        return route('panel.mosque_donations.'.$page, $with);
    }

    private function agree(Party $who, int $taka = 200): void
    {
        Subscriptions::start($this->mosque, ['who' => 'known', 'party_id' => (string) $who->getKey(), 'paisa' => $taka * 100, 'freq' => 'monthly', 'from' => '2026-10-01'], $this->mosqueUserId);
    }

    public function test_a_gift_from_the_form_to_the_receipt(): void
    {
        $this->get($this->to('create'))->assertOk()->assertSee('শফিকুর রহমান')->assertSee('আব্দুল করিম')->assertDontSee('1711000921');
        $form = $this->form(['amount' => '১,২৫০.৫০', 'words' => 'মিলাদের জন্য']);
        $this->post($this->to('store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post($this->to('store'), $form)->assertRedirect();
        $d = MosqueDonation::query()->sole();
        $this->assertSame(125050, (int) $d->voucher->total_paisa);
        $this->get($this->to('show', $d))->assertOk()->assertSee('৳১,২৫০.৫০')->assertSee('জাযাকাল্লাহু খাইরান')->assertSee('মিলাদের জন্য');

        foreach (['thermal80', 'a5'] as $paper) {
            $this->get($this->to('receipt', [$d, 'paper' => $paper]))->assertOk()->assertSee('paper-'.$paper, false)->assertSee('শফিকুর রহমান')->assertSee('এক হাজার দুইশত পঞ্চাশ টাকা পঞ্চাশ পয়সা মাত্র')->assertDontSee('1711000921')->assertDontSee('সাধারণ ফান্ড');
        }

        $this->get($this->to('index', ['q' => 'শফিকুর']))->assertOk()->assertSee('৳১,২৫০.৫০');
        $number = strtr((string) $d->voucher->number, ['0' => '০', '1' => '১', '2' => '২', '6' => '৬']);
        $this->get($this->to('index', ['q' => $number]))->assertOk()->assertSee('শফিকুর রহমান');
        $this->get($this->to('index', ['kind' => 'zakat']))->assertOk()->assertDontSee('শফিকুর রহমান');
        $this->get(route('panel.vouchers.show', $d->voucher))->assertOk()->assertSee($this->to('show', $d), false);
    }

    public function test_the_receipt_of_a_hidden_name_does_not_tell_it(): void
    {
        $this->post($this->to('store'), $this->form(['hide_name' => '1']))->assertSessionHasNoErrors();
        $d = MosqueDonation::query()->sole();
        $this->get($this->to('receipt', $d))->assertOk()->assertSee('একজন দাতা')->assertDontSee('শফিকুর রহমান');
        $this->post($this->to('store'), $this->form(['who' => 'nameless', 'party_id' => '']))->assertSessionHasNoErrors();
        $this->get($this->to('receipt', MosqueDonation::query()->latest('id')->whereKeyNot($d->getKey())->first()))->assertOk()->assertSee('একজন দাতা');
    }

    public function test_a_yes_is_asked_for_and_taken(): void
    {
        $form = $this->form(['kind' => 'zakat', 'amount' => '৫০০০']);
        $this->from($this->to('create'))->post($this->to('store'), $form)->assertRedirect($this->to('create'))->assertSessionHasErrors('zakat_yes');
        $this->get($this->to('create'))->assertOk()->assertSee('name="zakat_yes"', false)->assertSee('আলেমের কাছে');
        $this->post($this->to('store'), $form + ['zakat_yes' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, MosqueDonation::query()->count());

        // Somebody new with the name of a donor who is there: another yes, both boxes stay.
        $new = ['who' => 'new', 'name' => 'শফিকুর রহমান', 'party_id' => '', 'kind' => 'zakat', 'zakat_yes' => '1'];
        $this->from($this->to('create'))->post($this->to('store'), $this->form($new))->assertSessionHasErrors('name');
        $this->get($this->to('create'))->assertSee('name="again"', false)->assertSee('name="zakat_yes"', false);
        $this->post($this->to('store'), $this->form($new + ['again' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(2, MosqueDonation::query()->count());
    }

    public function test_what_is_missing_is_said_at_its_box(): void
    {
        $this->post($this->to('store'), $this->form(['party_id' => '', 'amount' => '০', 'day' => '2026-12-24', 'kind' => 'other']))->assertSessionHasErrors(['party_id', 'amount', 'day', 'kind_words']);
        $this->post($this->to('store'), $this->form(['who' => 'new', 'name' => '']))->assertSessionHasErrors('name');
        $this->post($this->to('store'), $this->form(['account_id' => (string) Str::uuid()]))->assertSessionHasErrors();
        $this->post($this->to('store'), $this->form(['operation_id' => (string) Str::uuid()]))->assertSessionHasErrors('operation_id');
        $this->assertSame(0, MosqueDonation::query()->count());
    }

    public function test_the_fund_and_the_project_of_the_form(): void
    {
        $fund = $this->fundOf(Fund::BUILDING, 'দোতলার ফান্ড');
        $project = Projects::save($this->mosque, null, ['name' => 'দোতলা নির্মাণ', 'fund_id' => (string) $fund->getKey(), 'starts_on' => '2026-12-01', 'started' => true], $this->mosqueUserId);
        $this->get($this->to('create'))->assertOk()->assertSee('দোতলা নির্মাণ')->assertSee('value="auto"', false);
        $this->post($this->to('store'), $this->form(['fund_id' => 'auto', 'operation_id' => (string) $project->getKey()]))->assertSessionHasNoErrors();
        $d = MosqueDonation::query()->sole();
        $this->assertSame([(string) $fund->getKey(), (string) $project->getKey()], [$d->voucher->fund_id, $d->voucher->operation_id]);
        $this->get($this->to('receipt', $d))->assertOk()->assertSee('দোতলার ফান্ড')->assertSee('দোতলা নির্মাণ');
        // Zakat for a building: a yes.
        $this->post($this->to('store'), $this->form(['kind' => 'zakat', 'fund_id' => 'auto', 'operation_id' => (string) $project->getKey()]))->assertSessionHasErrors('zakat_yes');
    }

    public function test_a_box_with_its_notes(): void
    {
        $this->get($this->to('box'))->assertOk()->assertSee('2026-12-18')->assertSee('জুমার দানবাক্স');
        $form = ['box' => 'জুমার দানবাক্স', 'counted_by' => ['নুরুল হক', 'মো: আবুল কাশেম', '', ''], 'notes' => ['1000' => '২', '500' => '১', '10' => '৫', '5' => ''], 'amount' => '', 'account_id' => $this->cash, 'day' => '2026-12-18', 'form_key' => (string) Str::uuid()];
        // Without javascript: "হিসাব করো" fills the sum in and keeps the rest.
        $this->post($this->to('box.count'), $form)->assertRedirect($this->to('box'));
        $this->get($this->to('box'))->assertSee('value="২৫৫০"', false)->assertSee('value="নুরুল হক"', false);
        $this->post($this->to('box.store'), ['amount' => '২৫০০'] + $form)->assertSessionHasErrors('amount');
        $this->post($this->to('box.store'), $form)->assertSessionHasNoErrors();
        $d = MosqueDonation::query()->sole();
        $this->assertSame([255000, [1000 => 2, 500 => 1, 10 => 5]], [(int) $d->voucher->total_paisa, collect($d->notes)->sortKeysDesc()->all()]);
        $this->get($this->to('show', $d))->assertOk()->assertSee('নুরুল হক, মোঃ আবুল কাশেম')->assertDontSee('ধন্যবাদের লেখা');
        $this->get($this->to('receipt', $d))->assertOk()->assertSee('১০০০ × ২');

        $one = ['counted_by' => ['নুরুল হক'], 'notes' => [], 'amount' => '৩০০', 'day' => '2026-12-11', 'form_key' => (string) Str::uuid()] + $form;
        $this->from($this->to('box'))->post($this->to('box.store'), $one)->assertSessionHasErrors('one_yes');
        $this->get($this->to('box'))->assertSee('name="one_yes"', false);
        $this->post($this->to('box.store'), $one + ['one_yes' => '1'])->assertSessionHasNoErrors();
        $this->post($this->to('box.store'), ['counted_by' => []] + $one)->assertSessionHasErrors('counted_by');
    }

    public function test_the_names_of_the_boxes(): void
    {
        $this->put($this->to('settings.update'), ['boxes' => "জুমার বাক্স\r\n\r\n  গেটের বাক্স \r\nজুমার বাক্স"])->assertRedirect($this->to('box'));
        $this->assertSame(['জুমার বাক্স', 'গেটের বাক্স'], DonationSettings::boxes($this->mosque->fresh()));
        $this->get($this->to('box'))->assertOk()->assertSee('গেটের বাক্স');
        $this->put($this->to('settings.update'), ['boxes' => implode("\n", range(1, 21))])->assertSessionHasErrors('boxes');
    }

    public function test_the_collecting_sheet(): void
    {
        $this->agree($this->member);
        $this->agree($this->donor, 500);
        [$m, $d] = [(string) $this->member->getKey(), (string) $this->donor->getKey()];
        $this->get($this->to('subscriptions.sheet'))->assertOk()->assertSee('name="full['.$m.']" value="60000"', false)->assertSee('name="amount['.$d.']" value=""', false);
        $form = ['account_id' => $this->cash, 'day' => '2026-12-23', 'seen' => [$m => '0', $d => '0']];
        $this->post($this->to('subscriptions.collect'), $form + ['form_key' => (string) Str::uuid(), 'amount' => [$m => '', $d => '']])->assertSessionHasErrors('form');
        $key = (string) Str::uuid();
        $this->post($this->to('subscriptions.collect'), $form + ['form_key' => $key, 'full' => [$m => '60000'], 'amount' => [$m => '', $d => '৭৫০']])->assertSessionHasNoErrors()->assertRedirect($this->to('subscriptions.sheet'));
        $this->assertSame([60000, 75000], MosqueDonation::query()->with('voucher')->get()->map(fn ($x) => (int) $x->voucher->total_paisa)->sort()->values()->all());
        $this->get($this->to('subscriptions.sheet'))->assertSee($this->to('subscriptions.receipts', $key), false)->assertSee('২ জনের');
        $this->get($this->to('subscriptions.receipts', $key))->assertOk()->assertSee('আব্দুল করিম')->assertSee('শফিকুর রহমান');
        $this->get($this->to('subscriptions.receipts', (string) Str::uuid()))->assertNotFound();

        // An old page of another collector: that row is not written and says why, the other one is.
        $this->post($this->to('subscriptions.collect'), $form + ['form_key' => (string) Str::uuid(), 'amount' => [$m => '২০০']])->assertSessionHasErrors('amount.'.$m);
        $this->get($this->to('subscriptions.sheet'))->assertSee('value="২০০.০০"', false);
        $this->assertSame(2, MosqueDonation::query()->count());
    }

    public function test_the_page_of_a_subscription(): void
    {
        $this->post($this->to('subscriptions.store'), ['who' => 'known', 'party_id' => (string) $this->member->getKey(), 'amount' => '২০০', 'freq' => 'monthly', 'from' => '2026-10-01', 'opening' => '১০০'])->assertRedirect($this->to('subscriptions.show', $this->member));
        $page = $this->to('subscriptions.show', $this->member);
        $this->get($page)->assertOk()->assertSee('৳৭০০.০০')->assertDontSee('বকেয়া');
        $this->post($this->to('subscriptions.change', $this->member), ['amount' => '৩০০', 'freq' => 'monthly', 'from' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->post($this->to('subscriptions.let_off', $this->member), ['due_day' => '2026-11-01', 'why' => 'অসুস্থ ছিলেন'])->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertSee('অসুস্থ ছিলেন')->assertSee('৳৬০০.০০');
        $this->post($this->to('subscriptions.let_off', $this->member), ['due_day' => '2026-11-01', 'back' => '1'])->assertSessionHasNoErrors();
        $this->post($this->to('subscriptions.stop', $this->member), ['last_day' => '2026-12-22'])->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertSee('২২-১২-২০২৬');
        $this->get($this->to('subscriptions.show', $this->donor))->assertNotFound();
        $this->get($this->to('subscriptions.index', ['show' => 'ended']))->assertOk()->assertSee('আব্দুল করিম');
        $this->get($this->to('subscriptions.index', ['show' => 'missing', 'q' => 'করিম']))->assertOk()->assertSee('আব্দুল করিম');
        $this->get($this->to('subscriptions.paper'))->assertOk()->assertSee('আব্দুল করিম')->assertDontSee('1711000901');
        $this->post($this->to('subscriptions.store'), ['who' => 'nameless', 'amount' => '২০০', 'freq' => 'monthly', 'from' => '2026-10-01'])->assertSessionHasErrors('who');
    }

    public function test_a_gift_in_kind_on_its_pages(): void
    {
        $this->post($this->to('things.store'), ['who' => 'new', 'name' => 'রওশন আরা', 'what' => 'চাল', 'how_much' => '২ বস্তা', 'worth_words' => 'প্রায় ৬ হাজার', 'got_on' => '2026-12-20', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $t = MosqueThing::query()->sole();
        $this->get($this->to('things.index', ['q' => '১']))->assertOk()->assertSee('রওশন আরা');
        $this->get($this->to('things.receipt', $t))->assertOk()->assertSee('২ বস্তা')->assertDontSee('৬ হাজার')->assertDontSee('৳');
        $this->post($this->to('things.cancel', $t), ['reason' => 'ভুল'])->assertSessionHasNoErrors();
        $this->get($this->to('things.show', $t))->assertOk()->assertSee('কেটে দেওয়া হয়েছে');
    }

    public function test_reports_and_the_statement(): void
    {
        $d = $this->gift(500);
        $this->gift(300, 'gift', $this->member, ['day' => '2026-11-05']);

        foreach (['month', 'kind', 'fund', 'account'] as $by) {
            $this->get($this->to('reports', ['by' => $by]))->assertOk()->assertSee('৳৮০০.০০');
        }

        $this->get($this->to('reports', ['export' => 'xlsx']))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get($this->to('reports.donors'))->assertOk()->assertSee('শফিকুর রহমান')->assertSee('আব্দুল করিম');
        $this->get($this->to('reports.donors', ['export' => 'xlsx']))->assertOk();
        $this->get($this->to('statement', [$this->donor, 'year' => 2026]))->assertOk()->assertSee('পাঁচশত টাকা মাত্র')->assertDontSee('আব্দুল করিম');
        $this->get($this->to('statement', $this->person('দোকানদার')))->assertNotFound();
        $this->get(route('panel.mosque_donors.show', $this->donor))->assertOk()->assertSee($this->to('show', $d), false);
    }

    public function test_taking_back_needs_a_reason(): void
    {
        $d = $this->gift(500);
        $this->post($this->to('reverse', $d), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post($this->to('reverse', $d), ['reason' => 'ভুল মানুষের নামে লেখা'])->assertSessionHasNoErrors();
        $this->get($this->to('show', $d))->assertOk()->assertSee('বাতিল করা হয়েছে')->assertDontSee('জাযাকাল্লাহু');
        $this->get($this->to('receipt', $d))->assertOk()->assertSee('class="stamp"', false);
        $this->get($this->to('index'))->assertOk()->assertSee('line-through', false);
    }

    public function test_who_may_see_write_and_take_back(): void
    {
        $this->agree($this->member);
        $d = $this->gift(500);
        $this->asMosqueStaff('viewer');

        foreach (['index', 'create', 'box', 'things.index', 'subscriptions.index', 'subscriptions.sheet', 'reports', 'reports.donors'] as $page) {
            $this->get($this->to($page))->assertForbidden();
        }

        $this->get($this->to('show', $d))->assertForbidden();
        $this->get($this->to('statement', $this->donor))->assertForbidden();

        $this->asMosqueStaff('data_entry');
        $this->get($this->to('show', $d))->assertOk()->assertDontSee('name="reason"', false);
        $this->post($this->to('store'), $this->form())->assertSessionHasNoErrors();
        $this->post($this->to('reverse', $d), ['reason' => 'ভুল মানুষের নামে লেখা'])->assertForbidden();
        $this->post($this->to('subscriptions.stop', $this->member), ['last_day' => '2026-12-23'])->assertForbidden();
        $this->get($this->to('subscriptions.create'))->assertForbidden();
        $this->get($this->to('settings'))->assertForbidden();

        $this->asMosqueStaff('data_entry', ['community.mosque.donation.view']);
        $this->get(route('panel.mosque_donors.show', $this->donor))->assertOk()->assertDontSee('৳৫০০');
    }

    public function test_the_books_do_not_tell_who_gave(): void
    {
        $d = $this->gift(777, 'gift', null, ['words' => 'গোপন কথা']);
        $this->asMosqueStaff('viewer');
        $this->get(route('panel.vouchers.show', $d->voucher))->assertForbidden();

        foreach ([route('panel.journal.index'), route('panel.journal.show', $d->voucher->journal_entry_id), route('panel.cashbook.index'), route('panel.vouchers.index'), route('panel.money_accounts.show', $this->cash), route('panel.accounts.show', DB::table('accounts')->where('business_id', $this->mosque->getKey())->where('code', '4971')->value('id'))] as $url) {
            $this->get($url)->assertOk()->assertDontSee('শফিকুর')->assertDontSee('গোপন কথা');
        }
    }

    public function test_another_mosque_and_a_module_that_is_off(): void
    {
        $mine = $this->gift(500);
        $thing = Things::take($this->mosque, ['who' => 'nameless', 'got_on' => '2026-12-21', 'what' => 'কার্পেট'], $this->mosqueUserId);
        $this->agree($this->member);
        $theirs = BusinessSetup::create($this->mosqueOwner, ['name' => 'অন্য মসজিদ', 'type' => 'mosque', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $stranger = People::add($theirs, People::DONOR, ['name' => 'অন্য মসজিদের দাতা'], $this->mosqueUserId);
        $this->post($this->to('store'), $this->form(['party_id' => (string) $stranger->getKey()]))->assertSessionHasErrors('party_id');
        $this->assertSame([], Donations::names($theirs, '2026-01-01', '2026-12-31'));

        [$home, $this->mosque] = [$this->mosque, $theirs];
        $this->asMosqueOwner();

        foreach ([$this->to('show', $mine), $this->to('receipt', $mine), $this->to('things.show', $thing), $this->to('subscriptions.show', $this->member), $this->to('statement', $this->donor)] as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->get($this->to('index'))->assertOk()->assertDontSee('শফিকুর রহমান');
        $this->mosque = $home;
        $this->asMosqueOwner();
        BusinessModule::query()->updateOrCreate(['business_id' => $home->getKey(), 'module' => 'M48'], ['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get($this->to('index'))->getStatusCode());
    }

    public function test_lists_do_not_ask_the_books_for_every_row(): void
    {
        $count = function (string $url): int {
            $n = 0;
            DB::listen(function () use (&$n) {
                $n++;
            });
            $this->get($url)->assertOk();

            return $n;
        };
        $this->agree($this->member);
        $this->gift(100);
        $few = [$count($this->to('index')), $count($this->to('subscriptions.index')), $count($this->to('subscriptions.sheet'))];

        foreach (range(1, 6) as $i) {
            $who = People::add($this->mosque, People::DONOR, ['name' => 'দাতা '.['ক', 'খ', 'গ', 'ঘ', 'ঙ', 'চ'][$i - 1]], $this->mosqueUserId);
            $this->agree($who);
            $this->gift(100, 'subscription', $who);
        }

        // Every listener still counts, so a page is measured by the last one alone.
        $many = [$count($this->to('index')), $count($this->to('subscriptions.index')), $count($this->to('subscriptions.sheet'))];

        foreach ($few as $i => $n) {
            $this->assertLessThanOrEqual($n + 2, $many[$i]);
        }
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        $this->fundOf(Fund::ZAKAT, 'Zakat fund');
        $this->agree($this->member);
        $gift = $this->gift(500, 'zakat');
        $box = Donations::box($this->mosque, ['box' => 'Friday box', 'paisa' => 1000, 'counted_by' => ['Nurul Haque'], 'one_yes' => true, 'notes' => [10 => 1], 'account_id' => $this->cash, 'day' => '2026-12-18'], $this->mosqueUserId);
        $thing = Things::take($this->mosque, ['who' => 'nameless', 'got_on' => '2026-12-21', 'what' => 'Carpet'], $this->mosqueUserId);
        Subscriptions::letOff($this->mosque, $this->member, '2026-11-01', 'Ill');
        $this->withSession(['locale' => 'en']);
        $t = fn (string $page, mixed $with = []) => $this->to($page, $with);

        foreach ([$t('index'), $t('index', ['q' => 'zzz']), $t('create'), $t('create', ['q' => 'zzz']), $t('box'), $t('settings'), $t('show', $gift), $t('show', $box), $t('receipt', $gift), $t('receipt', $box), $t('things.index'), $t('things.create'), $t('things.show', $thing), $t('things.receipt', $thing), $t('subscriptions.index'),
            $t('subscriptions.create'), $t('subscriptions.show', $this->member), $t('subscriptions.sheet'), $t('subscriptions.paper'), $t('reports'), $t('reports.donors'), $t('statement', $this->donor), route('panel.mosque_members.show', $this->member), route('panel.mosque_donors.index')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(mosque_donations|funds|regular_dues|free_invoices|community_people)\.[a-z]/', (string) preg_replace('/(name|href|action|formaction)="[^"]*"/', '', $html), $url);
            $this->assertDoesNotMatchRegularExpression('/@(if|else|end|allowed|foreach|include|unless|php|error|class|js)/', $html, $url);
        }
    }

    public function test_both_languages_have_the_same_words(): void
    {
        $keys = fn (string $lang) => array_keys(Arr::dot(require base_path('app/Modules/MosqueDonations/lang/'.$lang.'/mosque_donations.php')));
        $this->assertSame($keys('bn'), $keys('en'));
    }
}
