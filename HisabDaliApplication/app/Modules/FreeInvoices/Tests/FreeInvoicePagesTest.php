<?php

namespace App\Modules\FreeInvoices\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Membership;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Models\FreeReceipt;
use App\Modules\FreeInvoices\Support\InvoiceList;
use App\Modules\FreeInvoices\Support\InvoiceNews;
use App\Modules\FreeInvoices\Support\InvoiceReports;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeInvoices\Support\Receipts;
use App\Modules\FreeMoney\Support\Wallets;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Milestones;
use App\Modules\FreeTime\Support\Time;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M47.02 The pages of invoices and clients' money: words, digits, rights, papers, files, the notice. Added by hand (batch 29). */
class FreeInvoicePagesTest extends TestCase
{
    use InvoiceSetup, RefreshDatabase;

    public function test_every_page_in_both_languages_without_a_missing_word_or_a_mobile(): void
    {
        $wallet = $this->freeWallet();
        $invoice = $this->freeInvoice($this->bright, 400_00, $this->website, day: '2026-11-20');
        $this->freeInvoice($this->shapla, 5_000_00, $this->schoolSite, 'BDT', null);
        $draft = $this->freeDraft($this->bright, 0, null, 'EUR', ['discount_minor' => 0, 'note' => 'Thank you', 'show_taka' => true]);
        $bank = $this->freePay($this->bright, ['minor' => 100_00, 'transfer_minor' => 5_00, 'got_paisa' => 11_000_00, 'tax_paisa' => 400_00]);
        $use = $this->freePay($this->bright, ['advance' => true, 'wallet_id' => (string) $wallet->getKey(), 'minor' => 50_00, 'fee_minor' => 5_00, 'rate' => '121']);
        $use = Receipts::use($invoice, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-21', 'minor' => 20_00], $this->freeUserId);
        $back = Receipts::refund($this->agency, $this->bright, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-21', 'currency' => 'USD', 'minor' => 10_00, 'wallet_id' => (string) $wallet->getKey()], $this->freeUserId);
        $gone = Invoices::cancel($this->freeInvoice($this->shapla, 100_00, null, 'BDT', null), 'কাজটা বাদ হয়েছে', $this->freeUserId);
        $of = ['client' => (string) $this->bright->getKey()];
        $r = fn (string $name, mixed $more = []) => route('panel.free_invoices.'.$name, $more);
        $pages = [$r('index'), $r('index', $of + ['show' => 'late', 'q' => 'shop']), $r('index', ['show' => 'paid']), $r('index', ['show' => 'draft']), $r('index', ['show' => 'cancelled']), $r('create'), $r('create', $of), $r('create', ['project' => $this->website->getKey()]), $r('edit', $draft), $r('show', $draft), $r('show', $invoice), $r('show', $gone),
            $r('print', $draft), $r('print', $invoice), $r('dues'), $r('dues', ['late' => 1]), $r('report'), $r('settings'), $r('receipts.index'), $r('receipts.index', $of + ['missing' => 1]), $r('receipts.create'), $r('receipts.create', $of), $r('receipts.create', ['invoice' => $invoice->getKey()]), $r('receipts.create', ['client' => $this->shapla->getKey()]), $r('receipts.create', $of + ['currency' => 'GBP']),
            ...array_map(fn (FreeReceipt $x) => $r('receipts.show', $x), [$bank, $use, $back]), $r('refund'), $r('refund', $of), route('panel.free_projects.show', $this->website), route('panel.free_clients.show', $this->bright), route('panel.vouchers.show', $invoice->voucher_id), route('panel.vouchers.show', $bank->voucher_id)];

        foreach (['en', 'bn'] as $locale) {
            $this->freeOwner->forceFill(['locale' => $locale])->save();

            foreach ($pages as $page) {
                $html = $this->withSession(['locale' => $locale])->get($page)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/free_(invoices|receipts)\.[a-z_.]+(?=[<"\s])/', preg_replace('#https?://[^"\s<]+#', '', $html), $page);
                $locale === 'en' && str_contains($page, 'free_invoices') && ! str_ends_with($page, '/print') && $this->assertDoesNotMatchRegularExpression('/(ইনভয়েস|ক্লায়েন্ট|অগ্রিম)/u', strip_tags(preg_replace('#<textarea.*?</textarea>#s', '', $html)), $page);
                $this->assertStringNotContainsString('1711445577', $html);
            }
        }

        foreach (['free_invoices', 'free_receipts'] as $file) {
            $flat = fn (string $l) => Arr::dot(require dirname(__DIR__).'/lang/'.$l.'/'.$file.'.php');
            $this->assertSame(array_keys($flat('bn')), array_keys($flat('en')));

            foreach ($flat('bn') as $key => $words) {
                $names = fn (string $w) => collect(preg_match_all('/:[a-z]+/', $w, $m) ? $m[0] : [])->unique()->sort()->values()->all();
                $this->assertSame($names($words), $names($flat('en')[$key]), $key);
                $this->assertStringNotContainsString('—', $words.$flat('en')[$key]);
            }
        }
    }

    public function test_an_invoice_from_the_form_with_bangla_digits_to_the_books(): void
    {
        $form = ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->shapla->getKey(), 'project_id' => (string) $this->schoolSite->getKey(), 'currency' => 'BDT', 'language' => 'bn', 'discount' => '৫০০', 'lines' => [['words' => 'ওয়েবসাইট', 'qty' => '২.৫', 'price' => '৪,০০০.৫০'], ['words' => '', 'qty' => '১', 'price' => '']]];
        $this->post(route('panel.free_invoices.store'), ['lines' => [['words' => 'কাজ', 'qty' => '১', 'price' => '']]] + $form)->assertSessionHasErrors('lines.0.price');
        $this->post(route('panel.free_invoices.store'), ['lines' => [['words' => '', 'qty' => '১', 'price' => '']]] + $form)->assertSessionHasErrors('lines');
        $this->post(route('panel.free_invoices.store'), ['discount' => '২০,০০০'] + $form)->assertSessionHasErrors('discount');
        $this->post(route('panel.free_invoices.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.free_invoices.store'), $form)->assertSessionHasNoErrors();
        $invoice = FreeInvoice::query()->sole();
        $this->assertSame([10_001_25, 500_00, 9_501_25, 1], [$invoice->subtotal_minor, $invoice->discount_minor, $invoice->total_minor, $invoice->lines()->count()]);
        $this->post(route('panel.free_invoices.more'), $form)->assertSessionHasInput('lines', fn ($rows) => count($rows) === 7);

        $this->post(route('panel.free_invoices.issue', $invoice), ['day' => '2026-12-23', 'due_on' => '2026-12-22'])->assertSessionHasErrors('due_on');
        $this->post(route('panel.free_invoices.issue', $invoice), ['day' => '2026-12-23'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-07', $invoice->refresh()->due_on->toDateString());
        $this->get(route('panel.free_invoices.show', $invoice))->assertOk()->assertSee('৳৯,৫০১.২৫')->assertSee('শাপলা স্কুল');
        $this->get(route('panel.free_invoices.edit', $invoice))->assertRedirect(route('panel.free_invoices.show', $invoice));
        $this->put(route('panel.free_invoices.update', $invoice), $form)->assertSessionHasErrors();

        $pay = ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->shapla->getKey(), 'currency' => 'BDT', 'day' => '2026-12-23', 'to' => 'a:'.$this->freeCash, 'got' => '৯,৫০০'];
        $this->post(route('panel.free_invoices.receipts.store'), ['to' => ''] + $pay)->assertSessionHasErrors('to');
        $this->post(route('panel.free_invoices.receipts.store'), ['got' => '১০,০০০'] + $pay)->assertSessionHasErrors('rest_ahead');
        $this->post(route('panel.free_invoices.receipts.store'), $pay)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.free_invoices.receipts.store'), $pay)->assertSessionHasNoErrors();
        $this->assertSame(1_25, $this->freeStand($invoice)['due_minor']);
        $this->assertSame(1, FreeReceipt::query()->count());
        $this->assertFreeBooks();
    }

    public function test_dollars_into_a_wallet_and_the_last_rate_is_shown_with_its_day(): void
    {
        $wallet = $this->freeWallet();
        $first = $this->freeInvoice($this->bright, 100_00, rate: '121.35', day: '2026-12-18');
        $draft = $this->freeDraft($this->bright, 400_00, $this->website);
        $this->get(route('panel.free_invoices.show', $draft))->assertSee('১২১.৩৫')->assertSee('১৮');
        $this->post(route('panel.free_invoices.issue', $draft), ['day' => '2026-12-20'])->assertSessionHasErrors('rate');
        $this->post(route('panel.free_invoices.issue', $draft), ['day' => '2026-12-20', 'rate' => '১২২.২৫'])->assertSessionHasNoErrors();
        $this->assertSame(48_900_00, $draft->refresh()->total_paisa);

        $form = ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->bright->getKey(), 'currency' => 'USD', 'day' => '2026-12-22', 'to' => 'w:'.$wallet->getKey(), 'minor' => '৪০০', 'fee' => '৪০', 'rate' => '১২২', 'invoice_ids' => [(string) $draft->getKey()]];
        $this->post(route('panel.free_invoices.receipts.store'), ['fee' => '400'] + $form)->assertSessionHasErrors('fee');
        $this->post(route('panel.free_invoices.receipts.store'), ['rate' => ''] + $form)->assertSessionHasErrors('rate');
        $this->post(route('panel.free_invoices.receipts.store'), ['tax' => '10'] + $form)->assertSessionHasErrors('tax');
        $this->post(route('panel.free_invoices.receipts.store'), ['currency' => 'EUR'] + $form)->assertSessionHasErrors();
        $this->post(route('panel.free_invoices.receipts.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(['minor' => 360_00, 'paisa' => 43_920_00], Wallets::balance($wallet));
        $this->assertSame([0, 100_00], [$this->freeStand($draft)['due_minor'], $this->freeStand($first)['due_minor']]);

        // Straight to the bank: the paper comes later.
        $this->post(route('panel.free_invoices.receipts.store'), ['form_key' => (string) Str::uuid(), 'to' => 'a:'.$this->freeBank, 'minor' => '100', 'fee' => '', 'rate' => '', 'got' => '১২,০০০', 'invoice_ids' => []] + $form)->assertSessionHasNoErrors();
        $receipt = FreeReceipt::query()->where('account_id', $this->freeBank)->sole();
        $this->get(route('panel.free_invoices.receipts.index', ['missing' => 1]))->assertSee(__('free_receipts.no_paper'));
        $this->post(route('panel.free_invoices.receipts.paper', $receipt), ['certificate_no' => 'FRC-৭', 'certificate_on' => '2026-12-22', 'certificate_got' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNotNull($receipt->refresh()->certificate_got_at);
        $this->get(route('panel.free_invoices.receipts.index', ['missing' => 1]))->assertDontSee(__('free_receipts.no_paper'));
        $this->post(route('panel.free_invoices.receipts.reverse', $receipt), ['why' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame(100_00, $this->freeStand($first)['due_minor']);
        $this->assertFreeBooks();
    }

    public function test_hours_and_milestones_stay_with_their_lines_and_come_on_one_invoice_only(): void
    {
        $time = $this->freeHours($this->support, 150);
        $draft = Invoices::draft($this->agency, ['party_id' => (string) $this->bright->getKey(), 'project_id' => (string) $this->support->getKey(), 'currency' => 'USD', 'lines' => Time::lines($this->support, [$time], lang: 'en')], $this->freeUserId);
        $this->assertSame([50_00, '2.50'], [$draft->total_minor, $draft->lines->first()->qty]);
        $this->assertSame((string) $draft->getKey(), (string) $time->refresh()->invoice_id);
        $this->assertFreeRefused('source_billed', fn () => Invoices::draft($this->agency, ['party_id' => (string) $this->bright->getKey(), 'project_id' => (string) $this->support->getKey(), 'currency' => 'USD', 'lines' => Time::lines($this->support, [$time])], $this->freeUserId));
        $this->assertFreeRefused('source_gone', fn () => Invoices::draft($this->agency, ['party_id' => (string) $this->bright->getKey(), 'project_id' => (string) $this->support->getKey(), 'currency' => 'USD', 'lines' => Milestones::lines([$this->design])], $this->freeUserId));
        $this->assertFreeRefused('source_currency', fn () => Invoices::draft($this->agency, ['party_id' => (string) $this->bright->getKey(), 'project_id' => (string) $this->website->getKey(), 'currency' => 'EUR', 'lines' => Milestones::lines([$this->design])], $this->freeUserId));
        $this->assertFreeRefused('project', fn () => $this->freeDraft($this->shapla, 100, $this->website));

        $form = ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->bright->getKey(), 'project_id' => (string) $this->support->getKey(), 'currency' => 'USD', 'language' => 'en'];
        $this->put(route('panel.free_invoices.update', $draft), $form + ['lines' => [['keep' => (string) $draft->lines->first()->getKey(), 'words' => 'Support in December', 'qty' => '2.5', 'price' => '22'], ['words' => 'Hosting', 'price' => '10']]])->assertSessionHasNoErrors();
        $this->assertSame([65_00, 'time'], [$draft->refresh()->total_minor, $draft->lines()->first()->source]);
        $this->assertNotNull($time->refresh()->invoice_id);
        // A line taken off sets its hours free; so does throwing the draft away.
        $this->put(route('panel.free_invoices.update', $draft), $form + ['lines' => [['words' => 'Hosting', 'price' => '10']]])->assertSessionHasNoErrors();
        $this->assertNull($time->refresh()->invoice_id);
        $this->post(route('panel.free_invoices.drop', $draft))->assertRedirect(route('panel.free_invoices.index'));
        $this->assertSame('cancelled', $draft->refresh()->state);
        $this->assertSame(0, DB::table('vouchers')->count());
    }

    public function test_the_paper_is_in_the_language_of_the_client_and_shows_only_his_money(): void
    {
        FreeSettings::save($this->agency, ['invoice_pay_en' => "Sample Bank\nA/C 00112233"]);
        $invoice = $this->freeInvoice($this->bright, 400_00, $this->website);
        $html = $this->get(route('panel.free_invoices.print', $invoice))->assertOk()->assertSee('INVOICE')->assertSee('$400 USD')->assertSee('1 Sample Street, Austin')->assertSee('A/C 00112233')->assertSee('31 Dec 2026')->getContent();
        $body = substr($html, strpos($html, 'class="page'));
        $this->assertStringNotContainsString('৳', $body);
        $this->assertStringNotContainsString('48,000', $body);
        $with = Invoices::issue($this->freeDraft($this->bright, 10_00, more: ['show_taka' => true]), ['day' => '2026-12-16', 'rate' => '120'], $this->freeUserId);
        $this->get(route('panel.free_invoices.print', $with))->assertSee('৳1,200');
        $bangla = $this->freeInvoice($this->shapla, 25_000_00, $this->schoolSite, 'BDT', null);
        $this->get(route('panel.free_invoices.print', $bangla))->assertSee('৳২৫,০০০')->assertSee('পঁচিশ হাজার');
        // The text for the mail carries the way to pay; the log only that it changed.
        $this->get(route('panel.free_invoices.show', $invoice))->assertSee('Please find invoice')->assertSee('A/C 00112233');
        $this->assertStringNotContainsString('00112233', AuditLog::query()->withoutGlobalScopes()->get()->toJson());
        $this->post(route('panel.free_invoices.sent', $invoice), ['sent' => 1])->assertSessionHasNoErrors();
        $this->assertNotNull($invoice->refresh()->sent_at);
    }

    public function test_dues_equal_the_books_and_can_be_kept_as_a_file(): void
    {
        $this->freeInvoice($this->bright, 100_00, $this->website, rate: '120', day: '2026-11-01');
        $this->freeInvoice($this->bright, 50_00, null, 'EUR', '131.5', '2026-12-20');
        $this->freeInvoice($this->shapla, 7_000_00, $this->schoolSite, 'BDT', null, '2026-12-11');
        $this->freePay($this->bright, ['minor' => 33_33, 'got_paisa' => 4_000_00]);
        $dues = InvoiceReports::dues($this->agency);
        $this->assertSame($this->freeBalance('1100'), $dues['total']);
        $this->assertSame([], $dues['less']);
        // Due on 16 November: 37 days late.
        $this->assertSame([$this->freeBalance('1100', $this->website), 'not_due'], [$dues['buckets']['31_60'], InvoiceReports::bucket(0)]);
        $this->assertSame(['USD' => 66_67, 'EUR' => 50_00], collect($dues['clients'])->firstWhere('name', 'Bright Pixel LLC')['sums']);
        $this->get(route('panel.free_invoices.dues'))->assertSee('$৬৬.৬৭')->assertSee('৩৭');
        $this->get(route('panel.free_invoices.dues', ['export' => 'xlsx']))->assertOk()->assertDownload();
        $this->get(route('panel.free_invoices.dues', ['export' => 'csv']))->assertOk()->assertDownload();
        $this->get(route('panel.free_invoices.report', ['export' => 'xlsx']))->assertOk()->assertDownload();
    }

    public function test_who_may_do_what_and_nobody_sees_another_business(): void
    {
        $invoice = $this->freeInvoice($this->bright, 100_00, $this->website);
        $this->asFreeStaff();
        $this->get(route('panel.free_invoices.index'))->assertForbidden();
        $this->asNewFreeStaff('manager');
        $this->get(route('panel.free_invoices.show', $invoice))->assertOk();
        $this->asNewFreeStaff('viewer');
        $this->get(route('panel.free_invoices.show', $invoice))->assertOk()->assertDontSee(__('free_invoices.one.cancel'));
        $this->get(route('panel.free_invoices.create'))->assertForbidden();
        $this->post(route('panel.free_invoices.cancel', $invoice), ['why' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertForbidden();
        $this->post(route('panel.free_invoices.receipts.store'), [])->assertForbidden();

        $this->asFreeOwner();
        $this->freeModule('M47', false);
        $this->get(route('panel.free_invoices.index'))->assertRedirect();
        $this->freeModule('M47');
        ['user' => $user, 'business' => $other] = $this->signInOwner('freelancer');
        $this->assertInstanceOf(Business::class, $other);
        $this->openBusinessAs($user, $other);
        $this->get(route('panel.free_invoices.show', $invoice))->assertNotFound();
        $this->get(route('panel.free_invoices.print', $invoice))->assertNotFound();
        $this->get(route('panel.free_invoices.index'))->assertOk()->assertDontSee('Bright Pixel');
    }

    public function test_a_member_sees_only_the_invoices_of_the_own_projects_when_the_rule_is_on(): void
    {
        $mine = $this->freeInvoice($this->bright, 100_00, $this->support);
        $other = $this->freeInvoice($this->bright, 200_00, $this->website);
        $both = $this->freePay($this->bright, ['minor' => 150_00, 'got_paisa' => 18_000_00]);
        $this->freeSet(['own_projects' => true]);
        // The viewer role with the own project.
        $viewer = $this->asNewFreeStaff('viewer');
        $member = Membership::withoutGlobalScope('business')->where('user_id', $viewer->getKey())->sole();
        DB::table('free_project_people')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->agency->getKey(), 'project_id' => $this->support->getKey(), 'membership_id' => $member->getKey(), 'created_at' => now(), 'updated_at' => now()]);
        $this->get(route('panel.free_invoices.index'))->assertOk()->assertSee('Support')->assertDontSee('Shop website');
        $this->get(route('panel.free_invoices.show', $mine))->assertOk();
        $this->get(route('panel.free_invoices.show', $other))->assertNotFound();
        $this->get(route('panel.free_invoices.receipts.show', $both))->assertNotFound();
        // Money without a tick goes only on invoices the member may see.
        $this->assertFreeRefused('nothing_due', fn () => $this->freePay($this->bright, ['minor' => 10_00, 'got_paisa' => 1_200_00, 'among' => [(string) $mine->getKey()]]));
    }

    public function test_dues_and_advances_of_other_projects_stay_hidden_when_the_rule_is_on(): void
    {
        $mine = $this->freeInvoice($this->bright, 100_00, $this->support);
        $this->freeInvoice($this->bright, 277_00, $this->website);
        $theirs = $this->freePay($this->bright, ['advance' => true, 'day' => '2026-12-10', 'minor' => 33_00, 'got_paisa' => 3_960_00, 'project_id' => (string) $this->website->getKey()]);
        $own = $this->freePay($this->bright, ['advance' => true, 'day' => '2026-12-18', 'minor' => 44_00, 'got_paisa' => 5_280_00, 'project_id' => (string) $this->support->getKey()]);
        $this->freeSet(['own_projects' => true]);
        $viewer = $this->asNewFreeStaff('viewer');
        $member = Membership::withoutGlobalScope('business')->where('user_id', $viewer->getKey())->sole();
        DB::table('free_project_people')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->agency->getKey(), 'project_id' => $this->support->getKey(), 'membership_id' => $member->getKey(), 'created_at' => now(), 'updated_at' => now()]);

        // The list and the page of the client: $100 of the own project, not $377 of both.
        foreach ([route('panel.free_clients.index'), route('panel.free_clients.show', $this->bright)] as $page) {
            $this->get($page)->assertOk()->assertSee('$১০০')->assertDontSee('৩৭৭');
        }

        // Only the advance the member sees is used, although the other one is older.
        $among = InvoiceList::lots($this->agency, (string) $this->bright->getKey())->map(fn ($r) => (string) $r->getKey())->all();
        $this->assertSame([(string) $own->getKey()], $among);
        $use = fn (array $more) => Receipts::use($mine, $more + ['form_key' => (string) Str::uuid(), 'day' => '2026-12-20', 'among' => $among], $this->freeUserId);
        $this->assertFreeRefused('more_than_advance', fn () => $use(['minor' => 45_00]));
        $use(['minor' => 40_00]);
        $this->assertFreeRefused('more_than_advance', fn () => Receipts::refund($this->agency, $this->bright, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-20', 'currency' => 'USD', 'minor' => 5_00, 'account_id' => $this->freeBank, 'paid_paisa' => 600_00, 'among' => $among], $this->freeUserId));
        $this->assertSame([(string) $theirs->getKey() => 33_00, (string) $own->getKey() => 4_00], Receipts::lots($this->agency)->mapWithKeys(fn ($r) => [(string) $r->getKey() => $r->left_minor])->all());
        $this->assertFreeBooks();
    }

    public function test_a_sum_that_is_far_too_big_is_refused_in_words(): void
    {
        $count = DB::table('vouchers')->count();
        // Crores of taka for one cent: no such rate.
        $this->post(route('panel.free_invoices.receipts.store'), ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->bright->getKey(), 'currency' => 'USD', 'day' => '2026-12-20', 'to' => 'a:'.$this->freeBank, 'advance' => '1', 'minor' => '০.০১', 'got' => '৯৯৯৯৯৯৯৯৯'])->assertSessionHasErrors(['minor' => __('free_invoices.errors.too_big')]);
        // More than a whole number can hold.
        $draft = $this->freeDraft($this->bright, 99_999_999_999, $this->website);
        $this->post(route('panel.free_invoices.issue', $draft), ['day' => '2026-12-20', 'rate' => '999999'])->assertSessionHasErrors(['amount' => __('free_invoices.errors.too_big')]);
        $this->assertTrue($draft->refresh()->isDraft());
        $this->assertSame($count, DB::table('vouchers')->count());
    }

    public function test_the_discount_of_a_role_is_limited(): void
    {
        $this->asNewFreeStaff('manager');
        $form = ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->bright->getKey(), 'currency' => 'USD', 'language' => 'en', 'lines' => [['words' => 'Work', 'qty' => '1', 'price' => '100']]];
        $this->post(route('panel.free_invoices.store'), $form + ['discount' => '99'])->assertSessionHasErrors('discount');
        $this->assertSame(0, FreeInvoice::query()->withoutGlobalScopes()->count());
    }

    public function test_one_notice_the_day_after_the_due_day_without_a_name_or_a_sum(): void
    {
        $invoice = $this->freeInvoice($this->bright, 123_00, $this->website, day: '2026-12-07');
        $paid = $this->freeInvoice($this->shapla, 100_00, null, 'BDT', null, '2026-12-07');
        $this->freePay($this->shapla, ['got_paisa' => 100_00], 'BDT');
        $this->freeClock('2026-12-22 10:00');
        $this->assertSame(0, InvoiceNews::run());
        $this->freeClock('2026-12-23 10:00');
        $this->assertSame(1, InvoiceNews::run());
        $this->assertSame(0, InvoiceNews::run());
        $told = Notification::query()->withoutGlobalScopes()->where('type', 'freelance.invoice_late')->get();
        $this->assertNotEmpty($told);
        $this->assertStringNotContainsString('Bright', $told->toJson());
        $this->assertStringNotContainsString('123', json_encode($told->map(fn ($n) => [$n->title, $n->body, $n->data])));

        $this->freeSet(['invoice_late_notice' => false]);
        $this->freeInvoice($this->bright, 10_00, day: '2026-12-07');
        $this->assertSame(0, InvoiceNews::run());
        $this->assertNotNull($paid);
        $this->assertNotNull($invoice);
    }

    public function test_rules_are_kept_and_cancelling_asks_about_the_money(): void
    {
        $this->put(route('panel.free_invoices.settings.save'), ['due_days' => '৩০', 'pay_en' => 'Payoneer: me@example.com', 'late_notice' => 0])->assertSessionHasNoErrors();
        $this->assertSame([30, 'Payoneer: me@example.com', false], array_values(array_intersect_key(FreeSettings::of($this->agency->refresh()), ['invoice_due_days' => 1, 'invoice_pay_en' => 1, 'invoice_late_notice' => 1])));
        $invoice = $this->freeInvoice($this->bright, 100_00, $this->website);
        $this->assertSame('2027-01-15', $invoice->due_on->toDateString());
        $this->freePay($this->bright, ['minor' => 40_00, 'got_paisa' => 4_800_00]);
        $this->post(route('panel.free_invoices.cancel', $invoice), ['why' => 'কাজটা আর হবে না'])->assertSessionHasErrors('keep_money');
        $this->post(route('panel.free_invoices.cancel', $invoice), ['why' => 'কাজটা আর হবে না', 'keep_money' => 1])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $invoice->refresh()->state);
        $this->post(route('panel.free_invoices.copy', $invoice), ['form_key' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertRedirect();
        $copy = FreeInvoice::query()->where('state', 'draft')->sole();
        Invoices::issue($copy, ['day' => '2026-12-23', 'rate' => '120'], $this->freeUserId);
        $this->get(route('panel.free_invoices.show', $copy))->assertSee(__('free_invoices.one.advance_use'));
        $this->post(route('panel.free_invoices.use', $copy), ['form_key' => (string) Str::uuid(), 'day' => '2026-12-23', 'minor' => '৩০'])->assertSessionHasNoErrors();
        $this->assertSame(70_00, $this->freeStand($copy)['due_minor']);
        $this->post(route('panel.free_invoices.refund.store'), ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->bright->getKey(), 'currency' => 'USD', 'day' => '2026-12-23', 'to' => 'a:'.$this->freeBank, 'minor' => '১০', 'paid' => '১,২৫০'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(0, $this->freeBalance('2190'));
        $this->assertFreeBooks();
    }
}
