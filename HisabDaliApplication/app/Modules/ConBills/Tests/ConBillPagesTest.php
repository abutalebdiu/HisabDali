<?php

namespace App\Modules\ConBills\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\ConBills\Models\ConBill;
use App\Modules\ConBills\Models\ConDeduction;
use App\Modules\ConBills\Models\ConMoneyEntry;
use App\Modules\ConBills\Models\ConSecurity;
use App\Modules\ConBills\Support\Bills;
use App\Modules\ConProjects\Database\Seeders\ContractorDemoSeeder;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\ProjectSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.05 The pages of running bills: from the form to the paper, Bangla digits, who may do what, and words in English. Added by hand (batch 28). */
class ConBillPagesTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    /** @return list<string> every page that opens by itself, with something in it */
    private function pages(): array
    {
        $bill = $this->pass($this->bill($this->school, 1000000, ['lines' => []]));
        $draft = $this->bill($this->school, 200000);
        $money = $this->take($this->school, ['cash' => 100000, 'vat' => 7500, 'tax' => 5000, 'papers' => ['vat' => ['no' => '6.6/77', 'on' => '2026-12-20', 'got' => true]]]);
        $security = $this->security($this->school, 50000, ['ends_on' => '2026-12-20']);
        $paper = $this->security($this->school, 70000, ['form' => 'guarantee', 'ends_on' => '2027-02-01', 'bank' => 'Bank']);
        $of = ['project' => $this->school->id];

        return [
            route('panel.con_bills.index'), route('panel.con_bills.index', $of + ['state' => 'due']), route('panel.con_bills.project', $this->school), route('panel.con_bills.create'), route('panel.con_bills.create', $of), route('panel.con_bills.show', $bill), route('panel.con_bills.show', $draft), route('panel.con_bills.edit', $draft),
            route('panel.con_bills.print', $bill), route('panel.con_bills.print', $draft), route('panel.con_bills.money.create'), ...array_map(fn (string $k) => route('panel.con_bills.money.create', $of + ['kind' => $k]), ['bill', 'advance', 'retention', 'security']), route('panel.con_bills.money.show', $money),
            route('panel.con_bills.securities'), route('panel.con_bills.securities', ['all' => 1]), route('panel.con_bills.securities.create', $of), route('panel.con_bills.securities.show', $security), route('panel.con_bills.securities.show', $paper), route('panel.con_bills.dues'), route('panel.con_bills.deductions'), route('panel.con_bills.deductions', ['kind' => 'tax', 'missing' => 1]),
            route('panel.con_bills.deductions.settle_form', ['kind' => 'vat']), route('panel.con_bills.deductions.settle_form', ['kind' => 'tax']), route('panel.con_bills.report'), route('panel.con_projects.show', $this->school), route('panel.con_projects.settings'), route('panel.vouchers.show', $bill->voucher_id), route('panel.vouchers.show', $money->voucher_id), route('panel.vouchers.show', $security->voucher_id),
        ];
    }

    public function test_every_page_in_both_languages_without_a_missing_word_or_a_mobile(): void
    {
        $pages = $this->pages();
        $this->take($this->house = tap($this->house, fn ($h) => $this->pass($this->bill($h, 1000))), ['cash' => 500]);
        $pages[] = route('panel.con_bills.project', $this->house);

        foreach (['en', 'bn'] as $locale) {
            $this->conOwner->forceFill(['locale' => $locale])->save();

            foreach ($pages as $page) {
                $html = $this->withSession(['locale' => $locale])->get($page)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/con_bills\.[a-z_.]+(?=[<"\s])/', preg_replace('#https?://[^"\s<]+#', '', $html), $page);
                // A paper is in the language of the business's papers.
                $locale === 'en' && str_contains($page, 'con_bills') && ! str_ends_with($page, '/print') && $this->assertDoesNotMatchRegularExpression('/(চলতি বিল|আটকে রাখা|জামানত)/u', strip_tags($html), $page);
                str_contains($page, 'con_bills') && $this->assertStringNotContainsString('1711445566', $html);
            }
        }

        $flat = fn (string $l) => Arr::dot(require dirname(__DIR__).'/lang/'.$l.'/con_bills.php');
        $this->assertSame(array_keys($flat('bn')), array_keys($flat('en')));

        foreach ($flat('bn') as $key => $words) {
            $names = fn (string $w) => collect(preg_match_all('/:[a-z]+/', $w, $m) ? $m[0] : [])->unique()->sort()->values()->all();
            $this->assertSame($names($words), $names($flat('en')[$key]), $key);
            $this->assertStringNotContainsString('—', $words.$flat('en')[$key]);
        }
    }

    public function test_a_bill_is_written_passed_and_paid_with_bangla_digits(): void
    {
        $form = ['project_id' => $this->school->id, 'form_key' => (string) Str::uuid(), 'billed_on' => '2026-12-10', 'lines' => [['what' => 'ইটের গাঁথুনি', 'quantity' => '১২০.৫', 'unit' => 'ঘনফুট', 'rate' => '১,০০০'], ['what' => '', 'quantity' => '', 'rate' => '']]];
        $this->post(route('panel.con_bills.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.con_bills.store'), $form)->assertSessionHasNoErrors();
        $bill = ConBill::query()->sole();
        $this->assertSame([12050000, 1], [$bill->claim_paisa, $bill->lines()->count()]);
        $this->get(route('panel.con_bills.show', $bill))->assertOk()->assertSee('৳১,২০,৫০০')->assertSee('চলতি বিল ১');

        $this->post(route('panel.con_bills.more'), $form + ['this' => '৫'])->assertSessionHasInput('lines', fn ($rows) => count($rows) === 7)->assertSessionHasInput('this', '৫');
        $this->put(route('panel.con_bills.update', $bill), ['form_key' => $form['form_key'], 'billed_on' => '2026-12-10', 'upto' => '২,০০,০০০'])->assertSessionHasNoErrors();
        $this->assertSame([20000000, 'upto', 0], [$bill->refresh()->claim_paisa, $bill->basis, $bill->lines()->count()]);
        $this->post(route('panel.con_bills.send', $bill), ['sent_on' => '2026-12-09'])->assertSessionHasErrors('sent_on');
        $this->post(route('panel.con_bills.send', $bill), ['sent_on' => '2026-12-11'])->assertSessionHasNoErrors();
        $this->post(route('panel.con_bills.certify', $bill), ['day' => '2026-12-15', 'retention' => '০', 'this' => '১,৯০,০০০'])->assertSessionHasNoErrors();
        $this->assertSame(['certified', 19000000, 0], [$bill->refresh()->state, $bill->certified_paisa, $bill->retention_paisa]);

        $this->get(route('panel.con_bills.money.create', ['project' => $this->school->id]))->assertOk()->assertSee('৳১,৯০,০০০')->assertSee(__('con_bills.deduction.undecided'));
        $money = ['project_id' => $this->school->id, 'form_key' => (string) Str::uuid(), 'kind' => 'bill', 'day' => '2026-12-20', 'account_id' => $this->conCash, 'cash' => '১,৭৫,০০০', 'vat' => '১৪,২৫০', 'vat_no' => 'মূসক-৭', 'tax' => '৭৫০'];
        $this->post(route('panel.con_bills.money.store'), ['cash' => '২,০০,০০০', 'form_key' => (string) Str::uuid()] + $money)->assertSessionHasErrors('cash');
        $this->post(route('panel.con_bills.money.store'), $money)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFigures(['due' => 0, 'received' => 175000, 'vat' => 14250, 'tax' => 750], $this->school);
        $this->get(route('panel.con_bills.show', $bill))->assertSee(__('con_bills.paid_off'));

        $cut = ConDeduction::query()->where('kind', 'tax')->sole();
        $this->post(route('panel.con_bills.deductions.paper', $cut), ['no' => 'CH-১', 'on' => '2026-12-21', 'got' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($cut->refresh()->hasPaper());
        $this->post(route('panel.con_bills.deductions.settle'), ['kind' => 'tax', 'ids' => [$cut->id], 'to' => 'cost', 'day' => '2026-12-23', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame(75000, $this->contractorBalance('5996', $this->school));
        $this->get(route('panel.con_bills.money.show', $cut->refresh()->settled_entry_id))->assertOk()->assertSee('৳৭৫০');
    }

    public function test_taking_back_on_the_own_page_and_on_the_page_of_vouchers(): void
    {
        $bill = $this->pass($this->bill($this->school, 1000));
        $entry = $this->take($this->school, ['cash' => 100]);
        $this->post(route('panel.con_bills.reverse', $bill), ['why' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasErrors();
        $this->assertTrue($bill->refresh()->isCertified());
        $this->post(route('panel.vouchers.reverse', $entry->voucher_id), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertFalse($entry->fresh()->stands());
        $this->post(route('panel.vouchers.reverse', $bill->voucher_id), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame('sent', $bill->refresh()->state);
        $this->post(route('panel.con_bills.cancel', $bill), ['why' => 'ভুল করে লেখা হয়েছিল'])->assertRedirect(route('panel.con_bills.project', $this->school->id));
        $this->assertSame('cancelled', $bill->refresh()->state);
        $this->get(route('panel.con_bills.show', $bill))->assertOk();

        // "Only the owner takes back" is asked here too.
        $again = $this->pass($this->bill($this->school, 1000));
        config(['hisabdali.vouchers.owner_only_reverse' => true]);
        $this->asContractorManager();
        $this->post(route('panel.con_bills.reverse', $again), ['why' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHas('error', __('vouchers.owner_must_reverse'));
        $this->assertTrue($again->refresh()->isCertified());
    }

    public function test_securities_by_the_pages(): void
    {
        $this->post(route('panel.con_bills.securities.store'), ['form_key' => (string) Str::uuid(), 'project_id' => $this->school->id, 'kind' => 'performance', 'form' => 'money', 'amount' => '২,৫০,০০০', 'given_on' => '2026-12-01', 'account_id' => $this->conCash])->assertSessionHasNoErrors();
        $row = ConSecurity::query()->sole();
        $this->assertSame(25000000, $this->contractorBalance('1175', $this->school));
        $this->put(route('panel.con_bills.securities.update', $row), ['ends_on' => '2027-12-31', 'number' => 'PO-৫'])->assertSessionHasNoErrors();
        $this->assertSame('2027-12-31', $row->refresh()->ends_on->toDateString());
        $this->post(route('panel.con_bills.money.store'), ['project_id' => $this->school->id, 'form_key' => (string) Str::uuid(), 'kind' => 'security', 'security_id' => $row->id, 'day' => '2026-12-20', 'account_id' => $this->conCash, 'cash' => '২০০০০০'])->assertSessionHasNoErrors();
        $this->post(route('panel.con_bills.lose', $this->school), ['kind' => 'security', 'security_id' => $row->id, 'amount' => '৫০০০০', 'day' => '2026-12-21', 'why' => 'কাজে দেরির জরিমানা', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame([0, 5000000], [$this->contractorBalance('1175', $this->school), $this->contractorBalance('5995', $this->school)]);
        $this->post(route('panel.con_bills.securities.store'), ['form_key' => (string) Str::uuid(), 'project_id' => $this->school->id, 'kind' => 'performance', 'form' => 'guarantee', 'amount' => '১০০০', 'given_on' => '2026-12-01'])->assertSessionHasErrors('ends_on');
    }

    public function test_who_may_see_and_do(): void
    {
        $bill = $this->pass($this->bill($this->school, 1000));
        $entry = $this->take($this->school, ['cash' => 100, 'vat' => 5]);
        $this->asSiteStaff();
        foreach ([route('panel.con_bills.index'), route('panel.con_bills.show', $bill), route('panel.con_bills.dues'), route('panel.con_bills.money.show', $entry)] as $page) {
            $this->get($page)->assertForbidden();
        }
        $this->get(route('panel.con_projects.show', $this->school))->assertOk()->assertDontSee('id="con-bills-title"', false);
        $this->asContractorStaff('viewer');
        $this->get(route('panel.con_bills.show', $bill))->assertOk()->assertDontSee(route('panel.con_bills.reverse', $bill));
        $this->get(route('panel.con_bills.create'))->assertForbidden();
        $this->post(route('panel.con_bills.money.store'), [])->assertForbidden();
        $this->post(route('panel.con_bills.certify', $bill), [])->assertForbidden();
        $this->post(route('panel.con_bills.reverse', $bill), [])->assertForbidden();
        $this->put(route('panel.con_bills.settings.save'), [])->assertForbidden();
        $this->asContractorManager();
        $this->get(route('panel.con_bills.index'))->assertOk();
        // Tax on the owner's own account is the owner's step.
        $this->get(route('panel.con_bills.deductions.settle_form', ['kind' => 'tax']))->assertOk()->assertDontSee('value="owner"', false);
        $this->take($this->school, ['cash' => 1, 'tax' => 5]);
        $this->post(route('panel.con_bills.deductions.settle'), ['kind' => 'tax', 'ids' => ConDeduction::query()->where('kind', 'tax')->pluck('id')->all(), 'to' => 'owner', 'day' => '2026-12-23', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('to');
    }

    public function test_a_member_with_own_sites_and_another_business_see_nothing_of_it(): void
    {
        $bill = $this->pass($this->bill($this->house, 1000));
        $entry = $this->take($this->house, ['cash' => 100, 'vat' => 5]);
        $security = $this->security($this->house, 10);
        ProjectSettings::save($this->contractor, ['own_sites' => true]);
        $this->asContractorManager();
        $pages = [route('panel.con_bills.show', $bill), route('panel.con_bills.print', $bill), route('panel.con_bills.project', $this->house), route('panel.con_bills.money.show', $entry), route('panel.con_bills.securities.show', $security)];

        foreach ($pages as $page) {
            $this->get($page)->assertNotFound();
        }
        $this->get(route('panel.con_bills.index'))->assertOk()->assertDontSee('আনিস ভাইয়ের বাড়ি');
        $this->get(route('panel.con_bills.dues'))->assertOk()->assertDontSee('আনিস ভাইয়ের বাড়ি');
        $this->get(route('panel.con_bills.deductions'))->assertOk()->assertDontSee('আনিস ভাইয়ের বাড়ি');
        $this->post(route('panel.con_bills.deductions.paper', ConDeduction::query()->firstOrFail()), ['got' => 1])->assertNotFound();
        $this->post(route('panel.con_bills.money.store'), ['project_id' => $this->house->id, 'form_key' => (string) Str::uuid(), 'kind' => 'bill', 'day' => '2026-12-20', 'cash' => '1', 'account_id' => $this->conCash])->assertNotFound();
        $this->post(route('panel.con_bills.reverse', $bill), ['why' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertNotFound();

        ['user' => $user, 'business' => $business] = $this->signInOwner('construction');
        assert($user instanceof User && $business instanceof Business);
        $this->freshAccess();

        foreach ($pages as $page) {
            $this->get($page)->assertNotFound();
        }
        $this->get(route('panel.con_bills.index'))->assertOk();
        $this->post(route('panel.con_bills.store'), ['project_id' => $this->house->id, 'form_key' => (string) Str::uuid(), 'billed_on' => '2026-12-10', 'this' => '5'])->assertNotFound();
        $this->assertSame([1, 1], [ConBill::query()->withoutGlobalScopes()->count(), ConMoneyEntry::query()->withoutGlobalScopes()->count()]);
    }

    public function test_lists_and_files_equal_the_books(): void
    {
        $first = $this->pass($this->bill($this->school, 1000));
        $this->pass($this->bill($this->house, 2000), ['day' => '2026-12-22']);
        $this->take($this->school, ['cash' => 100, 'vat' => 20, 'tax' => 10]);
        $this->contractorClock('2027-01-20 11:00');
        $this->get(route('panel.con_bills.dues'))->assertOk()->assertViewHas('total', $this->contractorBalance('1100'))->assertViewHas('buckets', ['0_30' => 200000, '31_90' => 82000, '91_plus' => 0])->assertViewHas('less', []);
        $this->get(route('panel.con_bills.report'))->assertOk()->assertSee('৳৩,০০০');
        $this->get(route('panel.con_bills.index', ['state' => 'due']))->assertViewHas('bills', fn ($bills) => $bills->total() === 2);
        $this->assertSame(-$this->contractorBalance('4961'), collect(Bills::figuresMany(ConProject::query()->get()))->sum('billed'));
        $csv = $this->get(route('panel.con_bills.deductions', ['export' => 'csv']))->assertOk()->getContent();
        $this->assertStringContainsString('স্কুল ভবন', $csv);

        foreach (['panel.con_bills.report', 'panel.con_bills.dues', 'panel.con_bills.securities', 'panel.con_bills.deductions'] as $route) {
            $this->get(route($route, ['export' => 'xlsx']))->assertOk();
            $this->get(route($route, ['export' => 'pdf']))->assertOk();
        }

        $this->assertSame(82000, Bills::dues([$first])[(string) $first->id]);
    }

    public function test_the_demo_fills_once(): void
    {
        $this->conOwner->forceFill(['mobile' => '+8801711000001'])->save();
        $seeder = ContractorDemoSeeder::class;
        $this->seed($seeder);
        $this->seed($seeder);
        $business = $seeder::business();
        $this->assertSame([3, 3, 2], [ConBill::query()->withoutGlobalScopes()->where('business_id', $business->id)->count(), ConMoneyEntry::query()->withoutGlobalScopes()->where('business_id', $business->id)->count(), ConSecurity::query()->withoutGlobalScopes()->where('business_id', $business->id)->count()]);
        $this->assertSame(6000000, Bills::figures($seeder::project($business, $seeder::HOUSE))['due']);
    }

    public function test_the_rules_of_the_accountant(): void
    {
        $this->put(route('panel.con_bills.settings.save'), ['bill_vat_as' => 'apart', 'bill_tax_as' => 'cost', 'guarantee_days' => '৪৫', 'security_notice' => 1])->assertSessionHasNoErrors();
        $this->contractor->refresh();
        $set = ProjectSettings::of($this->contractor);
        $this->assertSame(['apart', 'cost', 45, true], [$set['bill_vat_as'], $set['bill_tax_as'], $set['guarantee_days'], $set['security_notice']]);
        $this->get(route('panel.con_bills.deductions'))->assertOk()->assertDontSee(__('con_bills.deduction.undecided'));
        $this->put(route('panel.con_bills.settings.save'), ['bill_vat_as' => '', 'guarantee_days' => '0'])->assertSessionHasErrors('guarantee_days');
    }
}
