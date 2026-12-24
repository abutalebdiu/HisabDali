<?php

namespace App\Modules\MosquePublic\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\MosquePublic\Models\MosquePublicAccount;
use App\Modules\MosquePublic\Support\DonorList;
use App\Modules\MosquePublic\Support\PublicAccounts;
use App\Modules\QrCodes\Support\QrCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M48.06 What strangers see behind the QR code of a mosque, and what they never see. Added by hand (batch 30). */
class PublicPageTest extends TestCase
{
    use MosquePublicSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPublic();
    }

    /** Nothing in the page that leads to a person. */
    private function assertPrivate(string $html): void
    {
        foreach ([$this->agreed, $this->silent] as $party) {
            $this->assertStringNotContainsString((string) $party->id, $html);
            $this->assertStringNotContainsString(substr((string) $party->mobile, -9), $html);
            $this->assertStringNotContainsString(strtr(substr((string) $party->mobile, -9), ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']), $html);
        }

        foreach (['সালাম', 'গোপন', 'মালেক', 'নুরুল', (string) $this->mosque->id, (string) MosquePublicAccount::query()->withoutGlobalScope('business')->value('id'), (string) $this->mosqueUserId, 'show_name'] as $never) {
            $this->assertStringNotContainsString($never, $html);
        }
    }

    public function test_the_page_says_the_sums_and_names_only_who_agreed(): void
    {
        $this->publish($this->draft(['show_donors' => true, 'show_sums' => true, 'words' => 'সবাইকে ধন্যবাদ।']));
        $code = $this->code();
        $page = $this->asStranger(route('qr.accounts', $code->token))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $page->assertSee('noindex', false)->assertSee('নভেম্বর ২০২৬')->assertSeeInOrder(['মাসে এসেছে', '৳১১,০০০', 'মাসে খরচ', '৳৪,০০০', 'মাস শেষে আছে', '৳৭,০০০'])
            ->assertSee('সভাপতি, কোষাধ্যক্ষ')->assertSee('০৪-১২-২০২৬')->assertSee('সবাইকে ধন্যবাদ।')
            ->assertSeeInOrder(['রফিক মিয়া', '৳৫,০০০', 'বেনামী', '৳৩,৭০০'])->assertDontSee('<script', false);
        $this->assertPrivate($page->getContent());
        // The one who did not agree is not told by a sum either.
        $this->assertStringNotContainsString('৳৩,০০০', $page->getContent());
    }

    public function test_sums_beside_names_only_on_wish_and_no_names_without_the_list(): void
    {
        $this->publish($this->draft(['show_donors' => true]));
        $code = $this->code();
        $page = $this->asStranger(route('qr.accounts', $code->token))->assertOk()->assertSee('রফিক মিয়া')->assertDontSee('৳৫,০০০')->assertDontSee('৳৩,৭০০');
        $this->assertPrivate($page->getContent());
        // Not even kept.
        $this->assertSame([null], array_values(array_unique(array_column(MosquePublicAccount::query()->withoutGlobalScope('business')->sole()->donors, 'paisa'))));

        $this->asMosqueOwner();
        $this->publish($this->draft(['show_sums' => true]));
        $row = MosquePublicAccount::query()->where('state', 'published')->sole();
        $this->assertNull($row->donors);
        $this->assertFalse($row->show_sums);
        $this->asStranger(route('qr.accounts', $code->token))->assertOk()->assertDontSee('রফিক মিয়া')->assertDontSee('যাঁরা দান করেছেন')->assertSee('আগে প্রকাশ করা হিসাবের বদলে');
    }

    public function test_consent_is_asked_again_each_time_the_page_opens(): void
    {
        $this->publish($this->draft(['show_donors' => true, 'show_sums' => true]));
        $code = $this->code();
        $url = route('qr.accounts', $code->token);
        $this->asStranger($url)->assertSee('রফিক মিয়া');

        People::update($this->mosque, People::DONOR, $this->agreed, ['show_name' => false], $this->mosqueUserId);
        $this->asStranger($url)->assertOk()->assertDontSee('রফিক')->assertDontSee('৳৫,০০০')->assertSeeInOrder(['বেনামী', '৳৮,৭০০']);

        // Who agrees later is named from then on, also in a month of before.
        People::update($this->mosque, People::DONOR, $this->silent, ['show_name' => true], $this->mosqueUserId);
        $this->asStranger($url)->assertSee('সালাম শেখ')->assertDontSee('রফিক');
    }

    public function test_a_number_typed_into_a_name_stays_away(): void
    {
        People::update($this->mosque, People::DONOR, $this->agreed, ['name' => 'রফিক মিয়া (০১৭১১-২২৩৩৪৪)'], $this->mosqueUserId);
        $this->publish($this->draft(['show_donors' => true]));
        $page = $this->asStranger(route('qr.accounts', $this->code()->token))->assertOk()->assertSee('রফিক মিয়া')->assertDontSee('২২৩৩৪৪');
        $this->assertPrivate($page->getContent());
        $this->assertSame('করিম ৩য়', DonorList::clean('করিম ৩য় 01711 223344'));
        $this->assertSame('', DonorList::clean('+880 1711-223344'));
    }

    public function test_a_gift_that_should_stay_unnamed_is_unnamed_although_the_giver_agreed(): void
    {
        $this->give(90000, ['who' => 'known', 'party_id' => (string) $this->agreed->id, 'hide_name' => true]);
        $list = DonorList::show($this->draft(['show_donors' => true, 'show_sums' => true]));
        $this->assertSame([['name' => 'রফিক মিয়া', 'paisa' => 500000]], $list['named']);
        $this->assertSame(460000, $list['others_paisa']);
    }

    public function test_only_published_months_open(): void
    {
        $draft = $this->draft();
        $code = $this->code();
        $this->asStranger(route('qr.accounts', $code->token))->assertNotFound()->assertSee('এখানে এখন কোনো হিসাব নেই')->assertDontSee($this->mosque->name);
        $this->asStranger(route('qr.accounts.month', [$code->token, '2026-11']))->assertNotFound()->assertDontSee('৳১১,০০০');
        $this->asMosqueOwner();
        $row = $this->publish($draft);
        $this->asStranger(route('qr.accounts.month', [$code->token, '2026-11']))->assertOk();
        $this->asStranger(route('qr.accounts.month', [$code->token, '2026-10']))->assertNotFound()->assertSee(route('qr.accounts', $code->token));
        $this->get('/q/'.$code->token.'/accounts/2026-13')->assertNotFound();
        $this->asStranger(route('qr.accounts', 'abcdefghjkmn2345'))->assertNotFound();

        PublicAccounts::withdraw($row, 'ভুল ছিল', $this->mosqueUserId);
        $this->asStranger(route('qr.accounts', $code->token))->assertNotFound()->assertDontSee('ভুল ছিল');
    }

    public function test_the_page_closes_with_the_switch_the_code_the_module_and_the_business(): void
    {
        $this->publish($this->draft());
        $code = $this->code(false);
        $url = route('qr.accounts', $code->token);
        $this->asStranger($url)->assertNotFound();
        // Off until somebody switches it on, and not told on the page of the code.
        $this->get(route('qr.show', $code->token))->assertOk()->assertDontSee('মাসের হিসাব');

        $this->code();
        $this->asStranger($url)->assertOk();
        $this->get(route('qr.show', $code->token))->assertOk()->assertSee('মাসের হিসাব')->assertSee($url)->assertSee('নভেম্বর ২০২৬');

        QrCodes::off($code);
        $this->asStranger($url)->assertStatus(410);
        QrCodes::on($code);

        foreach (['M35' => 410, 'M48' => 404] as $module => $status) {
            BusinessModule::query()->withoutGlobalScope('business')->where('business_id', $this->mosque->id)->where('module', $module)->update(['enabled' => false]);
            $this->asStranger($url)->assertStatus($status);
            BusinessModule::query()->withoutGlobalScope('business')->where('business_id', $this->mosque->id)->where('module', $module)->update(['enabled' => true]);
        }

        $this->asStranger($url)->assertOk();
        Business::query()->whereKey($this->mosque->id)->update(['status' => 'closed']);
        $this->asStranger($url)->assertStatus(410);
    }

    public function test_the_page_in_english_and_earlier_months(): void
    {
        $this->give(100000, ['who' => 'nameless'], '2026-10-09');
        $this->publish($this->draft(['show_donors' => true], '2026-10'), ['decided_on' => '2026-11-02']);
        $this->publish($this->draft(['show_donors' => true]));
        $code = $this->code();
        $this->asStranger(route('qr.accounts', $code->token))->assertSee('নভেম্বর ২০২৬')->assertSee(route('qr.accounts.month', [$code->token, '2026-10']))->assertSeeInOrder(['মাসের শুরুতে ছিল', '৳১,০০০']);
        $page = $this->withSession(['locale' => 'en'])->get(route('qr.accounts.month', [$code->token, '2026-10']))->assertOk()->assertSee('October 2026')->assertSee('President, Treasurer')->assertSee('৳1,000')->assertSee('Name not given');
        $this->assertDoesNotMatchRegularExpression('/mosque_public\.|qr_codes\.|funds\./', $page->getContent());
        $this->assertDoesNotMatchRegularExpression('/[ঀ-৿]/u', (string) preg_replace(['~<style>.*?</style>~s', '~<title>.*?</title>~s', '~lang="bn">[^<]*<~', '~<h1>.*?</h1>~s', '~৳~u'], '', $page->getContent()));
    }

    public function test_a_shop_has_no_such_switch(): void
    {
        ['user' => $user, 'business' => $shop] = $this->signInOwner('retail');
        BusinessModule::query()->updateOrCreate(['business_id' => $shop->id, 'module' => 'M35'], ['enabled' => true]);
        $code = QrCodes::make($shop, $shop, (string) $user->getKey());
        $this->get(route('panel.qr_codes.show', $code))->assertOk()->assertDontSee('value="mosque_accounts"', false);
        QrCodes::show($code, ['mosque_accounts' => true]);
        $this->asStranger(route('qr.accounts', $code->token))->assertNotFound();
    }
}
