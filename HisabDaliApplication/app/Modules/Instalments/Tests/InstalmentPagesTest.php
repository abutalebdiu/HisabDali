<?php

namespace App\Modules\Instalments\Tests;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Instalments\Models\InstalmentPlan;
use App\Modules\Instalments\Support\InstalmentBook;
use App\Modules\Instalments\Support\InstalmentMoney;
use App\Modules\Instalments\Support\Instalments;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\Loans;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Parties\Support\PartyRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M13.10 The pages: buying with the sums shown first, paying, the list of everything, rights, other businesses, English. Added by hand (batch 21). */
class InstalmentPagesTest extends TestCase
{
    use InstalmentTestSetup;
    use RefreshDatabase;

    private function send(array $data): TestResponse
    {
        return $this->from(route('panel.instalments.create'))->post(route('panel.instalments.store'), $data + [
            'asset_mode' => 'new', 'asset_type' => 'vehicle', 'asset_name' => 'সবুজ সিএনজি', 'party_id' => $data['party_id'] ?? $this->party()->id, 'bought_on' => '2026-12-20',
            'price' => '৫,০০,০০০', 'down' => '১০০০০০', 'pay_account_id' => $this->account('1010'), 'instalment' => '৪৬০০০', 'count' => '১০',
            'freq' => 'monthly', 'every' => '১', 'first_due_on' => '2027-01-20', 'remind_before_days' => '৫', 'step' => 'look', 'key' => (string) Str::uuid7(),
        ]);
    }

    private function loan(string $kind, string $name, array $plan = ['freq' => 'monthly', 'instalment_paisa' => 300000, 'first_due_on' => '2026-12-15', 'count' => 5], array $more = []): Loan
    {
        return Loans::create($this->business, $more + ['loan_kind' => $kind, 'party_id' => $this->party($name)->id, 'started_on' => '2026-11-20', 'amount_paisa' => 1200000, 'account_id' => $this->account('1010'), 'plan' => $plan], $this->owner['user']->id);
    }

    public function test_the_sums_are_shown_before_it_is_saved(): void
    {
        $this->get(route('panel.instalments.create'))->assertOk()->assertSee('হিসাব দেখুন')->assertDontSee('ঠিক আছে, সেভ করুন');
        $party = $this->party()->id;
        $key = (string) Str::uuid7();
        $seen = $this->send(['party_id' => $party, 'key' => $key])->assertSessionHasNoErrors()->assertRedirect(route('panel.instalments.create'))->getSession()->get('quote');
        $this->assertSame([6000000, 56000000, 12.0], [$seen['charge'], $seen['whole'], (float) $seen['percent']]);
        $this->assertSame(0, InstalmentPlan::query()->count());
        $this->get(route('panel.instalments.create'))->assertOk()->assertSee('৳৬০,০০০.০০ বেশি পড়বে')->assertSee('৳৫,৬০,০০০.০০')->assertSee('ঠিক আছে, সেভ করুন');

        // Other sums than the ones seen are shown again, not saved.
        $this->send(['party_id' => $party, 'key' => $key, 'step' => 'save', 'seen' => $seen['sign'], 'instalment' => '৫০০০০'])->assertSessionHas('quote');
        $this->assertSame(0, InstalmentPlan::query()->count());

        $this->send(['party_id' => $party, 'key' => $key, 'step' => 'save', 'seen' => $seen['sign']])->assertSessionHasNoErrors();
        $this->send(['party_id' => $party, 'key' => $key, 'step' => 'save', 'seen' => $seen['sign']])->assertSessionHasNoErrors();
        $plan = InstalmentPlan::query()->sole();
        $this->assertSame([6000000, 5, 'সবুজ সিএনজি'], [$plan->charge_paisa, $plan->remind_before_days, $plan->asset->name]);
        $this->get(route('panel.instalments.show', $plan))->assertOk()->assertSee('সবুজ সিএনজি')->assertSee('৳৪,৬০,০০০.০০')->assertSee('পুরো কেনাটাই বাতিল');
    }

    public function test_wrong_forms_are_refused(): void
    {
        $this->send(['price' => 'abc', 'party_id' => (string) Str::uuid7(), 'asset_name' => ''])->assertSessionHasErrors(['price', 'party_id', 'asset_name']);
        $this->send(['down' => '500000'])->assertSessionHasErrors('down');
        $this->send(['charge' => '100'])->assertSessionHasErrors('charge');
        $this->send(['first_due_on' => '2026-12-19'])->assertSessionHasErrors('first_due_on');
        $this->send(['bought_on' => '2026-12-23'])->assertSessionHasErrors('bought_on');
        $this->send(['every' => '13'])->assertSessionHasErrors('every');
        $this->send(['freq' => 'weekly', 'every' => '5'])->assertSessionHasErrors('every');
        $this->send(['asset_type' => 'land'])->assertSessionHasErrors('asset_type');
        $this->send(['asset_mode' => 'have'])->assertSessionHasErrors('asset_id');
        $this->send(['pay_account_id' => $this->account('1400')])->assertSessionHasErrors('pay_account_id');
        $this->assertSame(0, InstalmentPlan::query()->count());
    }

    public function test_paying_changing_and_taking_back_from_the_page(): void
    {
        $plan = $this->buy();
        $url = route('panel.instalments.show', $plan);
        $this->get($url)->assertOk()->assertSee('দেরি হওয়া কিস্তিতে মোট বাকি ৳১,৩৮,০০০.০০');
        $pay = fn (array $data) => $this->from($url)->post(route('panel.instalments.pay', $plan), $data + ['amount' => '৪৬,০০০', 'account_id' => $this->account('1010'), 'voucher_date' => '2026-12-22', 'key' => (string) Str::uuid7()]);
        $pay(['amount' => '0'])->assertSessionHasErrors('amount');
        $pay(['amount' => '৪৬০০০১'])->assertSessionHasErrors('amount');
        $pay(['voucher_date' => '2026-09-01'])->assertSessionHasErrors('voucher_date');
        $pay(['key' => $key = (string) Str::uuid7()])->assertSessionHasNoErrors()->assertRedirect($url);
        $pay(['key' => $key])->assertSessionHasNoErrors();
        $this->assertSame(41400000, InstalmentMoney::of($plan->refresh())['left']);

        $this->get(route('panel.instalments.change', $plan))->assertOk()->assertSee('৳৩,৬০,০০০.০০');
        $change = ['count' => '১২', 'first_due_on' => '2027-01-01', 'freq' => 'monthly', 'every' => '1', 'charge_left' => '৫৪০০০', 'remind_before_days' => '2', 'version' => $plan->version];
        $this->post(route('panel.instalments.change.save', $plan), $change + ['reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->post(route('panel.instalments.change.save', $plan), $change + ['reason' => 'আয় কমে গেছে তাই'])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('আয় কমে গেছে তাই')->assertSee('৳৩৪,৫০০.০০');

        $this->from($url)->post(route('panel.instalments.settle', $plan), ['settle_amount' => '100', 'settle_account_id' => $this->account('1010'), 'settle_voucher_date' => '2026-12-22'])->assertSessionHasErrors('settle_amount');
        $this->from($url)->post(route('panel.instalments.settle', $plan), ['settle_amount' => '৩,৭০,০০০', 'settle_account_id' => $this->account('1010'), 'settle_voucher_date' => '2026-12-22'])->assertSessionHasNoErrors();
        $this->assertTrue($plan->refresh()->isSettled());
        $this->get($url)->assertOk()->assertSee('সুদ মাফ')->assertSee('৳৪৪,০০০.০০');

        $voucher = Voucher::query()->find($plan->settle_voucher_id);
        $this->from($url)->post(route('panel.instalments.reverse', $plan), ['voucher_id' => $voucher->id, 'reason' => 'বিক্রেতা রাজি হননি'])->assertSessionHasNoErrors();
        $this->assertTrue($plan->refresh()->isActive());

        // From the page of the voucher the plan follows as well.
        $one = Voucher::query()->where('voucher_type', 'asset_instalment')->where('status', 'posted')->sole();
        $this->post(route('panel.vouchers.reverse', $one), ['reason' => 'কিস্তিটা দেওয়া হয়নি'])->assertSessionHasNoErrors();
        $this->assertSame(0, InstalmentMoney::of($plan->refresh())['paid']);
        $this->post(route('panel.instalments.cancel', $plan), ['cancel_reason' => 'গাড়ি ফেরত দিয়েছি'])->assertSessionHasNoErrors();
        $this->assertTrue($plan->refresh()->isCancelled());
        $this->get($url)->assertOk()->assertSee('বাতিল')->assertDontSee('id="pay"', false);
        $this->get(route('panel.instalments.change', $plan))->assertRedirect($url);
        $this->get(route('panel.instalments.index', ['tab' => 'done']))->assertOk()->assertSee('লাল সিএনজি');
    }

    public function test_one_list_holds_things_bought_and_loans(): void
    {
        $plan = $this->buy();
        $this->give($plan, 4600000);
        $taken = $this->loan('borrowing', 'গ্রাম সমিতি');
        Loans::record($taken, 'back', ['voucher_date' => '2026-12-16', 'account_id' => $this->account('1010'), 'principal_paisa' => 250000, 'interest_paisa' => 100000], $this->owner['user']->id);
        $given = $this->loan('lending', 'মতিন মিয়া', ['freq' => 'weekly', 'instalment_paisa' => 100000, 'first_due_on' => '2026-12-25', 'count' => 12]);
        $this->loan('lending', 'শেষ দিনের ঋণ', [], ['due_on' => '2026-12-28']);
        $this->loan('borrowing', 'অনেক পরের ঋণ', ['freq' => 'monthly', 'instalment_paisa' => 100000, 'first_due_on' => '2027-06-01', 'count' => 12]);

        // The bulk sum is the same as the one the loan's own page counts.
        $loans = InstalmentBook::openLoans();
        $this->assertSame([350000, 0, 0, 0], $loans->sortBy('code')->sortBy(fn ($l) => $l->isTaken() ? 0 : 1)->map(fn ($l) => InstalmentBook::paidOnLoans($loans)[(string) $l->operation_id] ?? 0)->sortDesc()->values()->all());
        $this->assertSame(Loans::paidTowardPlan($taken), InstalmentBook::paidOnLoans($loans)[(string) $taken->operation_id]);

        $items = InstalmentBook::open();
        $this->assertSame(['2026-11-10', '2026-12-10', '2026-12-25', '2026-12-28'], array_slice(array_column($items, 'due_on'), 0, 4));
        $second = collect($items)->first(fn ($i) => $i['kind'] === 'taken');
        $this->assertSame([2, 250000, 'part', '2027-01-15'], [$second['no'], $second['left'], $second['state'], $second['due_on']]);

        $sums = InstalmentBook::sums($items);
        $this->assertSame(['pay' => 9200000, 'get' => 0, 'n' => 2], $sums['late']);
        $this->assertSame(['pay' => 0, 'get' => 1300000], $sums['months']['2026-12']);
        $this->assertSame(4850000, $sums['months']['2027-01']['pay']);
        $this->assertSame(6, count($sums['months']));

        $page = $this->get(route('panel.instalments.index'))->assertOk()->assertSee('মতিন মিয়া')->assertSee('রহমান মোটরস')->assertSee('শেষ দিনের ঋণ')->assertDontSee('অনেক পরের ঋণ')->assertSee(route('panel.loans.money', [$given, 'action' => 'back']));
        $this->assertLessThan(strpos($page->getContent(), 'id="soon-title"'), strpos($page->getContent(), 'id="late-title"'));
        $this->get(route('panel.instalments.index', ['q' => 'মতিন']))->assertOk()->assertDontSee('রহমান মোটরস');
        $this->get(route('panel.instalments.index', ['kind' => 'taken']))->assertOk()->assertSee('গ্রাম সমিতি')->assertDontSee('মতিন মিয়া');
        $this->get(route('panel.instalments.index', ['tab' => 'taken']))->assertOk()->assertSee('অনেক পরের ঋণ')->assertDontSee('মতিন মিয়া');
        $this->get(route('panel.instalments.index', ['tab' => 'given']))->assertOk()->assertSee('মতিন মিয়া');
        $this->get(route('panel.instalments.index', ['tab' => 'bought']))->assertOk()->assertSee('৳৪,১৪,০০০.০০');
        $this->get(route('panel.instalments.print'))->assertOk()->assertSee('গ্রাম সমিতি');
        $this->get(route('panel.instalments.print_plan', $plan))->assertOk()->assertSee($plan->code);

        // As many queries for ten plans as for one.
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            InstalmentBook::open();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $few = $count();
        for ($i = 0; $i < 4; $i++) {
            $this->buy(['asset_id' => $this->vehicle('গাড়ি '.$i)->id]);
            $this->loan('borrowing', 'ঋণদাতা '.$i);
        }
        $this->assertSame($few, $count());
    }

    public function test_the_asset_the_seller_and_the_dues_show_the_debt(): void
    {
        $asset = $this->vehicle();
        $this->get(route('panel.assets.show', $asset))->assertOk()->assertSee(route('panel.instalments.create', ['asset' => $asset->id]));
        $plan = $this->buy(['asset_id' => $asset->id]);
        $this->get(route('panel.assets.show', $asset))->assertOk()->assertSee('বাকি ৳৪,৬০,০০০.০০')->assertSee(route('panel.instalments.show', $plan));
        $this->get(route('panel.parties.show', $plan->party_id))->assertOk()->assertSee('তার কাছ থেকে কিস্তিতে কেনা')->assertSee('লাল সিএনজি');
        $this->get(route('panel.dues.index'))->assertOk()->assertSee('রহমান মোটরস');
        $this->get(route('panel.vouchers.show', $plan->first_voucher_id))->assertOk()->assertSee('কিস্তিতে সম্পদ কেনা');
        $this->get(route('panel.vouchers.print', $plan->first_voucher_id))->assertOk();

        // The seller keeps his role while the debt stands; the thing may be sold all the same.
        $this->assertNotNull(PartyRoles::closeRefusal(tap($plan->party, fn ($p) => $p->allRoles()->create(['role_key' => 'customer'])), 'supplier'));
        AssetRegister::changeStatus($asset->refresh(), 'sold', 'বিক্রি করেছি');
        $this->get(route('panel.instalments.show', $plan))->assertOk();
        $this->give($plan, 4600000);
        $this->assertSame(4600000, InstalmentMoney::of($plan->refresh())['paid']);
    }

    public function test_the_morning_job_tells_and_opens_the_plan(): void
    {
        $plan = $this->buy(['first_due_on' => '2026-12-24']);
        ReminderJob::run('2026-12-22');
        $note = DB::table('notifications')->where('type', 'instalment.due')->where('channel', 'in_app')->first();
        $this->assertNotNull($note);
        $this->assertStringContainsString((string) $plan->id, (string) json_encode($note, JSON_UNESCAPED_SLASHES));
    }

    public function test_rights_and_other_businesses(): void
    {
        $plan = $this->buy();
        $voucher = $this->give($plan, 4600000);
        $loan = $this->loan('borrowing', 'গ্রাম সমিতি');
        $this->assertNotNull($loan->id);

        // Entry staff sees and pays, but does not buy, change or take back.
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.instalments.show', $plan))->assertOk()->assertDontSee('একটি লেনদেন বাতিল')->assertDontSee(route('panel.instalments.change', $plan));
        $this->post(route('panel.instalments.pay', $plan), ['amount' => '1000', 'account_id' => $this->account('1010'), 'voucher_date' => '2026-12-22'])->assertSessionHasNoErrors();
        $this->get(route('panel.instalments.create'))->assertForbidden();
        $this->post(route('panel.instalments.store'), [])->assertForbidden();
        $this->get(route('panel.instalments.change', $plan))->assertForbidden();
        $this->post(route('panel.instalments.reverse', $plan), ['voucher_id' => $voucher->id, 'reason' => 'কিস্তিটা দেওয়া হয়নি'])->assertForbidden();
        $this->post(route('panel.instalments.cancel', $plan), ['cancel_reason' => 'কিস্তিটা দেওয়া হয়নি'])->assertForbidden();

        // Another business sees nothing of it, and cannot use its party, asset or account.
        $asset = $this->vehicle('পরের গাড়ি')->id;
        $party = $this->party('পরের বিক্রেতা')->id;
        $account = $this->account('1010');
        $mine = $this->business;
        $this->owner = $this->signInOwner('transport');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
        $this->get(route('panel.instalments.index'))->assertOk()->assertDontSee('লাল সিএনজি')->assertDontSee('গ্রাম সমিতি');
        foreach (['show', 'print_plan', 'change'] as $page) {
            $this->get(route('panel.instalments.'.$page, $plan))->assertNotFound();
        }
        $this->post(route('panel.instalments.pay', $plan), ['amount' => '1000', 'account_id' => $this->account('1010'), 'voucher_date' => '2026-12-22'])->assertNotFound();
        $this->send(['party_id' => $party, 'asset_mode' => 'have', 'asset_id' => $asset, 'pay_account_id' => $account])->assertSessionHasErrors(['party_id', 'asset_id', 'pay_account_id']);

        // A voucher of the own business that is not of this plan is not reversed here.
        $own = $this->buy();
        $other = $this->give($this->buy(['asset_id' => $this->vehicle('দ্বিতীয়')->id]), 4600000);
        $this->from(route('panel.instalments.show', $own))->post(route('panel.instalments.reverse', $own), ['voucher_id' => $other->id, 'reason' => 'কিস্তিটা দেওয়া হয়নি'])->assertSessionHasErrors('reason');
        $this->post(route('panel.instalments.reverse', $own), ['voucher_id' => $voucher->id, 'reason' => 'কিস্তিটা দেওয়া হয়নি'])->assertNotFound();
        $this->assertTrue($voucher->fresh() === null || Voucher::withoutGlobalScope('business')->find($voucher->id)->isPosted());
        $this->assertNotSame($mine->id, $this->business->id);
    }

    public function test_every_page_in_english(): void
    {
        $this->business->forceFill(['name' => 'Test Transport'])->save();
        $plan = $this->buy(['party_id' => $this->party('Rahman Motors')->id, 'asset_id' => $this->vehicle('Red CNG')->id, 'notes' => 'Papers with the bank']);
        $one = $this->give($plan, 5000000);
        Instalments::change($plan, ['first_due_on' => '2027-02-01', 'freq' => 'monthly', 'every' => 2, 'count' => 6, 'reason' => 'Less income this winter', 'version' => 1], $this->owner['user']->id);
        $open = $this->buy(['party_id' => $this->party('City Bank')->id, 'asset_id' => $this->vehicle('Truck')->id, 'is_opening' => true, 'opening_on' => '2026-12-01']);
        $done = $this->buy(['party_id' => $this->party('Shop')->id, 'asset_id' => $this->vehicle('Van')->id, 'price_paisa' => 100000, 'down_paisa' => 0, 'charge_paisa' => 0, 'count' => 1]);
        $this->give($done, 100000);
        $gone = $this->buy(['party_id' => $this->party('Dealer')->id, 'asset_id' => $this->vehicle('Boat')->id]);
        Instalments::cancel($gone, 'It was never delivered');
        $this->loan('borrowing', 'Village Samity', more: ['name' => 'Loan one']);
        $this->loan('lending', 'Matin', [], ['due_on' => '2026-12-28', 'name' => 'Loan two']);
        $this->withSession(['locale' => 'en']);
        $this->owner['user']->forceFill(['locale' => 'en'])->save();
        app()->setLocale('en');
        $this->send(['asset_name' => 'Green CNG', 'party_id' => $plan->party_id])->assertSessionHas('quote');

        $urls = [route('panel.instalments.create'), route('panel.instalments.print'), route('panel.instalments.show', $plan), route('panel.instalments.change', $plan), route('panel.instalments.print_plan', $plan), route('panel.instalments.show', $open), route('panel.instalments.show', $done), route('panel.instalments.show', $gone),
            ...array_map(fn (string $tab) => route('panel.instalments.index', ['tab' => $tab]), ['due', 'bought', 'taken', 'given', 'done']), route('panel.assets.show', $plan->asset_id), route('panel.parties.show', $plan->party_id)];

        foreach ($urls as $i => $url) {
            $page = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('lang="en"', $page, $url);
            $this->assertDoesNotMatchRegularExpression('/(>|title="|label="|placeholder="|\s)(instalments|vouchers|loans|ui|assets|parties|dues)\.[a-z_]+/', $page, $url);
            preg_match('/<main\b.*?<\/main>/s', $page, $m);
            if ($i < count($urls) - 2) {
                $this->assertDoesNotMatchRegularExpression('/[\x{0985}-\x{09B9}]{3,}/u', $text = strip_tags(preg_replace('/<script.*?<\/script>/s', '', $m[0] ?? 'missing')), $url.' '.(preg_match('/.{0,40}[\x{0985}-\x{09B9}]{3,}.{0,40}/u', $text, $bn) ? $bn[0] : ''));
            }
        }

        $this->assertNotNull($one->id);
        // Both languages have the same words.
        $this->assertSame(array_keys(Arr::dot(require app_path('Modules/Instalments/lang/bn/instalments.php'))), array_keys(Arr::dot(require app_path('Modules/Instalments/lang/en/instalments.php'))));
    }

    public function test_the_copy_of_a_business_holds_its_plans(): void
    {
        $this->buy();
        $sets = collect(ExportSets::business($this->business)['sets'])->keyBy('key');
        foreach (['instalment_plans' => 1, 'instalment_rows' => 10, 'instalment_changes' => 0] as $table => $n) {
            $this->assertSame($n, $sets[$table]['query']->count());
        }
        $this->assertInstanceOf(Business::class, $this->business);
    }

    /** Batch 26: a security deposit (1420, chart of a shop) is not a thing bought in instalments. */
    public function test_a_security_deposit_is_not_offered(): void
    {
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        \App\Modules\Ledger\Support\BusinessBooks::setUp($this->business);
        $deposit = $this->account('1420');
        $this->assertNotSame('', $deposit);
        $this->get(route('panel.instalments.create'))->assertOk()->assertDontSee('value="'.$deposit.'"', false);
        $this->post(route('panel.instalments.store'), ['account_id' => $deposit])->assertSessionHasErrors('account_id');
        $this->assertNotContains('1420', \App\Modules\Ledger\Support\AssetAccounts::query((string) $this->business->id)->pluck('code')->all());
    }
}
