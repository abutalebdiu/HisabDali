<?php

namespace App\Modules\CoopSavings\Tests;

use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Groups;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopSavings\Database\Seeders\CoopSavingDemo;
use App\Modules\CoopSavings\Models\CoopSavingBack;
use App\Modules\CoopSavings\Models\CoopSavingReminder;
use App\Modules\CoopSavings\Models\CoopSavingRow;
use App\Modules\CoopSavings\Models\CoopSavingSheet;
use App\Modules\CoopSavings\Support\DuesSms;
use App\Modules\CoopSavings\Support\PayBacks;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\Loans\Support\Loans;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M49.02 The pages of savings: a sheet in Bangla digits, receipts, dues and SMS, who may do what, another society, English. Added by hand (batch 30). */
class SavingPagesTest extends TestCase
{
    use RefreshDatabase;
    use SavingSetup;

    private function id(int $n): string
    {
        return (string) $this->members[$n]->getKey();
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'day' => '2026-12-23', 'account_id' => $this->coopCash];
    }

    public function test_pages_open_with_nothing_there(): void
    {
        foreach (['index', 'print', 'sheets', 'dues', 'backs', 'report', 'rates', 'holiday', 'old', 'settings'] as $page) {
            $this->get(route('panel.coop_savings.'.$page))->assertOk();
        }

        $this->get(route('panel.coop_savings.index'))->assertSee('হার এখনো ঠিক করা হয়নি')->assertSee('হিসাবডালি শুধু হিসাব রাখে')->assertSee('লাভের হার নেই');
    }

    public function test_from_the_rate_to_the_receipt_in_bangla_digits(): void
    {
        $this->post(route('panel.coop_savings.rates.store'), ['pick' => [$this->id(1), $this->id(2), $this->id(3)], 'sum' => '২০০', 'freq' => 'weekly', 'from' => '2026-12-09', 'usual' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([200_00, 'weekly'], [CoopSettings::of($this->coop->refresh())['saving_usual_paisa'], CoopSettings::of($this->coop)['saving_freq']]);
        // The two who have none are ticked and get the usual one proposed.
        $this->get(route('panel.coop_savings.rates'))->assertOk()->assertSee('value="২০০"', false)->assertSee('id="pick_'.$this->id(4).'" class="h-6 w-6 rounded border-gray-300 text-emerald-600" checked', false)->assertDontSee('id="pick_'.$this->id(1).'" class="h-6 w-6 rounded border-gray-300 text-emerald-600" checked', false);
        $this->get(route('panel.coop_savings.index'))->assertOk()->assertSee('৳৬০০')->assertSee('৳৬০০ এখনো আসেনি, ০৯-১২-২০২৬ থেকে')->assertDontSee('1711000501');

        $rows = [$this->id(1) => ['full' => '1', 'ask' => '60000', 'main' => ''], $this->id(2) => ['ask' => '60000', 'main' => '১,২৫০.৫০'], $this->id(3) => ['ask' => '60000', 'main' => '']];
        $this->followingRedirects()->from(route('panel.coop_savings.index'))->post(route('panel.coop_savings.store'), $form = $this->form(['rows' => $rows, 'counted' => '১৮০০']))->assertOk()->assertSee('৳৫০.৫০ কম আছে', false)->assertSee('name="counted_yes"', false)->assertSee('১,২৫০.৫০');
        $this->post(route('panel.coop_savings.store'), ['counted' => '১৮৫০.৫'] + $form)->assertSessionHasNoErrors();
        $sheet = CoopSavingSheet::query()->sole();
        $this->assertSame([600_00, 1250_50, 0], [Savings::balance($this->members[1]), Savings::balance($this->members[2]), Savings::balance($this->members[3])]);
        $this->get(route('panel.coop_savings.sheet', $sheet))->assertOk()->assertSee('৳১,৮৫০.৫০')->assertSee('মিলে গেছে')->assertSee('রহিমা বেগম')->assertDontSee('জসিম উদ্দিন');
        $this->get(route('panel.coop_savings.sheets'))->assertOk()->assertSee('২ জন');
        $row = CoopSavingRow::query()->where('party_id', $this->id(2))->sole();
        $this->get(route('panel.coop_savings.receipt', $row))->assertOk()->assertSee('নমুনা সঞ্চয় সমিতি')->assertSee('১,২৫০.৫০')->assertSee('রহিমা বেগম')->assertDontSee('1711000502');
        $this->get(route('panel.coop_savings.receipt', [$row, 'paper' => 'a5']))->assertOk();
        $this->get(route('panel.vouchers.show', $row->voucher_id))->assertOk()->assertSee(route('panel.coop_savings.member', $this->id(2)), false);
        $this->get(route('panel.coop_savings.member', $this->id(2)))->assertOk()->assertSee('পর্যন্ত দেওয়া আছে')->assertSee('৳১,২৫০.৫০');
        $this->get(route('panel.coop_savings.index'))->assertSee('আগেই জমা লেখা হয়েছে');

        $this->post(route('panel.coop_savings.row.undo', $row), ['reason' => 'ভুল মানুষের নামে'])->assertSessionHasNoErrors();
        $this->assertSame(0, Savings::balance($this->members[2]));
        $this->get(route('panel.coop_savings.receipt', $row))->assertOk()->assertSee('class="stamp"', false);
        // A single member, with only a fine.
        $this->post(route('panel.coop_savings.store'), $this->form(['one' => $this->id(3), 'rows' => [$this->id(3) => ['main' => '০', 'fine' => '২০']]]))->assertSessionHasNoErrors()->assertSessionHas('one');
        $this->assertSame(-20_00, $this->coopBooks('4978', $this->members[3]));
        $this->post(route('panel.coop_savings.store'), $this->form(['rows' => [$this->id(3) => ['main' => '-5', 'fine' => 'abc']], 'day' => '2026-12-24']))->assertSessionHasErrors(['rows.'.$this->id(3).'.main', 'rows.'.$this->id(3).'.fine', 'day']);
    }

    public function test_the_sheet_of_a_group_and_search(): void
    {
        $this->weekly();
        $group = Groups::save($this->coop, null, 'উত্তর পাড়া', 3);
        Members::update($this->coop, $this->members[1], ['group_id' => (string) $group->getKey()], $this->coopUserId);
        $this->get(route('panel.coop_savings.index', ['group' => $group->getKey()]))->assertOk()->assertSee('আব্দুল করিম')->assertDontSee('রহিমা বেগম');
        $this->get(route('panel.coop_savings.index', ['group' => 'none']))->assertOk()->assertDontSee('আব্দুল করিম')->assertSee('রহিমা বেগম');
        $this->get(route('panel.coop_savings.index', ['q' => '২']))->assertOk()->assertSee('রহিমা বেগম')->assertDontSee('সালমা খাতুন');
        $this->get(route('panel.coop_savings.print', ['group' => $group->getKey()]))->assertOk()->assertSee('উত্তর পাড়া')->assertSee('আব্দুল করিম')->assertDontSee('রহিমা বেগম');
        $this->post(route('panel.coop_savings.store'), $this->form(['group' => (string) $group->getKey(), 'rows' => [$this->id(1) => ['main' => '২০০']]]))->assertSessionHasNoErrors();
        $this->assertSame('উত্তর পাড়া', CoopSavingSheet::query()->sole()->group_words);
        $this->get(route('panel.coop_savings.report', ['by' => 'group']))->assertOk()->assertSee('উত্তর পাড়া')->assertSee('৳২০০');
    }

    public function test_a_fine_on_the_sheet_and_a_reason(): void
    {
        $this->weekly();
        $this->put(route('panel.coop_savings.settings.update'), ['fine_kind' => 'day', 'fine_paisa' => '১০', 'fine_after' => '৩', 'fine_reason' => '1', 'back_approve_paisa' => ''])->assertSessionHasNoErrors();
        $this->put(route('panel.coop_savings.settings.update'), ['fine_kind' => 'day'])->assertSessionHasErrors('fine_paisa');
        $this->get(route('panel.coop_savings.index'))->assertOk()->assertSee('জরিমানা (নিয়মে ৳৩০)');
        // The fine is filled in, but who did not come pays nothing.
        $all = array_fill_keys([$this->id(1), $this->id(2)], ['fine' => '৩০', 'main' => '']);
        $this->post(route('panel.coop_savings.store'), $this->form(['rows' => $all]))->assertSessionHasErrors('rows');
        $all[$this->id(1)] = ['main' => '৮০০', 'fine' => ''];
        $this->post(route('panel.coop_savings.store'), $this->form(['rows' => $all]))->assertSessionHasErrors('rows.'.$this->id(1).'.why');
        $all[$this->id(1)]['why'] = 'হাসপাতালে ছিলেন';
        $this->post(route('panel.coop_savings.store'), $this->form(['rows' => $all]))->assertSessionHasNoErrors();
        $this->get(route('panel.coop_savings.sheet', CoopSavingSheet::query()->sole()))->assertSee('হাসপাতালে ছিলেন');
        $this->assertSame(0, $this->coopBooks('4978'));
        $this->put(route('panel.coop_savings.settings.update'), ['fine_kind' => '', 'fine_paisa' => '10'])->assertSessionHasNoErrors();
        $this->assertNull(CoopSettings::of($this->coop->refresh())['fine_paisa']);
    }

    public function test_dues_words_to_copy_and_sms_only_when_switched_on_and_agreed(): void
    {
        $this->weekly();
        $this->took([1 => 800]);
        $page = $this->get(route('panel.coop_savings.dues'))->assertOk()->assertSee('৪ জনের মোট ৳৩,২০০')->assertDontSee('আব্দুল করিম')->assertSee('সুবিধামতো')->assertDontSee('name="pick[]"', false);
        $page->assertDontSee('বকেয়া');
        $this->post(route('panel.coop_savings.dues.sms'), ['pick' => [$this->id(2)], 'yes' => 1])->assertSessionHasErrors('pick');
        $this->rules(['remind_sms' => true]);
        Members::update($this->coop, $this->members[2], ['sms_ok' => true], $this->coopUserId);
        $this->get(route('panel.coop_savings.dues'))->assertOk()->assertSee('SMS পেতে রাজি বলে লেখা নেই');
        // No SMS bought: nothing goes.
        $this->post(route('panel.coop_savings.dues.sms'), ['pick' => [$this->id(2), $this->id(3)], 'yes' => 1])->assertSessionHasErrors('pick');
        SmsWallet::credit($this->coop, 10, 'adjust');
        // First what it takes; only the one who agreed is on it.
        $this->post(route('panel.coop_savings.dues.sms'), ['pick' => [$this->id(2), $this->id(3)]])->assertOk()->assertSee('১ জনের কাছে যাবে')->assertSee('রহিমা বেগম')->assertDontSee('জসিম উদ্দিন');
        $this->assertSame(0, SmsMessage::query()->withoutGlobalScopes()->count());
        $this->post(route('panel.coop_savings.dues.sms'), ['pick' => [$this->id(2), $this->id(3)], 'yes' => 1])->assertSessionHasNoErrors();
        $this->post(route('panel.coop_savings.dues.sms'), ['pick' => [$this->id(2)], 'yes' => 1])->assertSessionHasErrors('pick');
        $this->assertSame([1, 1], [SmsMessage::query()->withoutGlobalScopes()->count(), CoopSavingReminder::query()->count()]);
        $this->assertStringContainsString('৮০০', SmsMessage::query()->withoutGlobalScopes()->sole()->body);
        $this->coopClock('2026-12-24 21:30');
        $this->post(route('panel.coop_savings.dues.sms'), ['pick' => [$this->id(2)], 'yes' => 1])->assertSessionHasErrors('pick');
    }

    public function test_a_reminder_among_the_sms_is_read_only_by_who_may_see_savings(): void
    {
        $this->weekly();
        $this->rules(['remind_sms' => true]);
        Members::update($this->coop, $this->members[2], ['sms_ok' => true], $this->coopUserId);
        SmsWallet::credit($this->coop, 10, 'adjust');
        $this->post(route('panel.coop_savings.dues.sms'), ['pick' => [$this->id(2)], 'yes' => 1])->assertSessionHasNoErrors();
        $sms = SmsMessage::query()->withoutGlobalScopes()->sole();
        $this->get(route('panel.sms.show', $sms))->assertOk()->assertSee('৮০০');
        $this->asCoopStaff('data_entry', ['community.association.saving.view'], ['core.notification.sms.view']);
        $this->get(route('panel.sms.show', $sms))->assertOk()->assertDontSee('৮০০')->assertSee(__('coop_passbook.hidden'));
        $this->get(route('panel.sms.index'))->assertOk()->assertDontSee('৮০০');
        $this->get(route('panel.sms.index', ['q' => '৮০০']))->assertOk()->assertDontSee(route('panel.sms.show', $sms), false);
        $this->asCoopStaff('data_entry', [], ['community.association.saving.view']);
        $this->get(route('panel.sms.index', ['q' => '৮০০']))->assertOk()->assertSee(route('panel.sms.show', $sms), false);
    }

    public function test_one_member_rate_holiday_earlier_savings_and_paying_back(): void
    {
        $member = $this->members[1];
        $this->post(route('panel.coop_savings.member.rate', $member), ['series' => 'main', 'sum' => '৫০০', 'freq' => 'monthly', 'from' => '2026-12-05', 'opening' => '১৫০'])->assertSessionHasNoErrors();
        $this->post(route('panel.coop_savings.member.rate', $member), ['series' => 'second', 'sum' => '100', 'freq' => 'monthly', 'from' => '2026-12-05'])->assertSessionHasErrors('name');
        $this->post(route('panel.coop_savings.member.rate', $member), ['series' => 'second', 'sum' => '100', 'freq' => 'monthly', 'from' => '2026-12-05', 'name' => 'ঈদের সঞ্চয়'])->assertSessionHasNoErrors();
        $this->get(route('panel.coop_savings.member', $member))->assertOk()->assertSee('৳৬৫০ এখনো আসেনি')->assertSee('ঈদের সঞ্চয়');
        // What had not come before was typed wrong; without the field it stays.
        $this->post(route('panel.coop_savings.member.rate', $member), ['series' => 'main', 'sum' => '৫০০', 'freq' => 'monthly', 'from' => '2026-12-05', 'opening' => '৫০'])->assertSessionHasNoErrors();
        $this->assertSame(550_00, Savings::state($member)['owed']);
        $this->post(route('panel.coop_savings.member.rate', $member), ['series' => 'main', 'sum' => '500', 'freq' => 'monthly', 'from' => '2026-12-05'])->assertSessionHasNoErrors();
        $this->assertSame(550_00, Savings::state($member)['owed']);
        $this->post(route('panel.coop_savings.member.rate', $member), ['series' => 'main', 'sum' => '500', 'freq' => 'monthly', 'from' => '2026-12-05', 'opening' => '150'])->assertSessionHasNoErrors();
        $this->post(route('panel.coop_savings.member.let_off', $member), ['series' => 'main', 'day' => '2026-12-05'])->assertSessionHasErrors('why');
        $this->post(route('panel.coop_savings.member.let_off', $member), ['series' => 'main', 'day' => '2026-12-05', 'why' => 'অসুস্থ ছিলেন'])->assertSessionHasNoErrors();
        $this->get(route('panel.coop_savings.member', $member))->assertSee('৳১৫০ এখনো আসেনি')->assertSee('অসুস্থ ছিলেন');
        $this->post(route('panel.coop_savings.member.let_off', $member), ['series' => 'main', 'day' => '2026-12-05', 'back' => 1])->assertSessionHasNoErrors();
        $this->post(route('panel.coop_savings.holiday.store'), ['from' => '2026-12-01', 'until' => '2026-12-07', 'why' => 'ছুটি'])->assertSessionHasNoErrors();
        $this->assertSame(150_00, Savings::state($member)['owed']);
        $this->post(route('panel.coop_savings.member.stop', $member), ['series' => 'second', 'last_day' => '2026-12-23'])->assertSessionHasNoErrors();
        $this->assertNull(Savings::states($this->coop, [$this->id(1)], '2026-12-24')[$this->id(1)]['second']['now']);

        $this->get(route('panel.coop_savings.old'))->assertOk()->assertSee('আব্দুল করিম');
        $this->post(route('panel.coop_savings.old.store'), ['form_key' => (string) Str::uuid(), 'day' => '2026-11-30', 'rows' => [$this->id(1) => ['main' => '৫০০০'], $this->id(2) => ['main' => '']]])->assertSessionHasNoErrors();
        $this->get(route('panel.coop_savings.old'))->assertOk()->assertDontSee('আব্দুল করিম')->assertSee('রহিমা বেগম');

        $this->get(route('panel.coop_savings.back', $member))->assertOk()->assertSee('৳৫,০০০');
        $pay = $this->form(['series' => 'main', 'sum' => '৫০০০']);
        $this->followingRedirects()->from(route('panel.coop_savings.back', $member))->post(route('panel.coop_savings.back.store', $member), $pay)->assertOk()->assertSee('name="yes"', false)->assertSee('পুরো সঞ্চয়');
        $this->post(route('panel.coop_savings.back.store', $member), $pay + ['yes' => 1])->assertSessionHasNoErrors();
        $back = CoopSavingBack::query()->sole();
        $this->get(route('panel.coop_savings.backs'))->assertOk()->assertSee('৳৫,০০০');
        $this->get(route('panel.coop_savings.backs.slip', $back))->assertOk()->assertSee('৫,০০০');
        $this->get(route('panel.vouchers.show', $back->voucher_id))->assertOk()->assertSee(route('panel.coop_savings.member', $member), false);
        $this->get(route('panel.coop_savings.member.print', $member))->assertOk()->assertSee('সঞ্চয় ফেরত');
        $this->post(route('panel.coop_savings.backs.undo', $back), ['reason' => 'টাকা দেওয়া হয়নি'])->assertSessionHasNoErrors();
        $this->assertSame(5000_00, Savings::balance($member));
        $html = view('coop_savings::partials.member', ['party' => $member])->render();
        $this->assertStringContainsString('৳৫,০০০', $html);
    }

    public function test_the_yes_of_another_login(): void
    {
        $this->weekly();
        $this->took([1 => 800]);
        $this->rules(['back_approve_paisa' => 0]);
        $this->post(route('panel.coop_savings.back.store', $this->members[1]), $this->form(['series' => 'main', 'sum' => '300']))->assertRedirect(route('panel.coop_savings.backs'));
        $back = CoopSavingBack::query()->sole();
        $this->get(route('panel.coop_savings.backs'))->assertSee('অনুমোদনের অপেক্ষায়')->assertDontSee(route('panel.coop_savings.backs.approve', $back), false);
        $this->post(route('panel.coop_savings.backs.approve', $back))->assertSessionHasErrors('form');
        $this->asCoopStaff('manager');
        $this->get(route('panel.coop_savings.backs'))->assertSee(route('panel.coop_savings.backs.approve', $back), false);
        $this->post(route('panel.coop_savings.backs.approve', $back))->assertSessionHasNoErrors();
        $this->assertSame(500_00, Savings::balance($this->members[1]));
    }

    public function test_the_loan_beside_money_asked_back_only_for_who_may_see_loans(): void
    {
        $this->took([1 => 800]);
        // A loan from before he was a member (M13.05).
        $role = $this->members[1]->allRoles()->where('role_key', 'member');
        $role->update(['role_key' => 'customer']);
        Loans::create($this->coop, ['loan_kind' => 'lending', 'party_id' => $this->members[1]->getKey(), 'started_on' => '2026-12-23', 'amount_paisa' => 777_00, 'account_id' => $this->coopCash], $this->coopUserId);
        $this->members[1]->allRoles()->where('role_key', 'customer')->update(['role_key' => 'member']);
        $this->rules(['back_approve_paisa' => 0]);
        PayBacks::ask($this->coop, $this->members[1]->refresh(), ['series' => 'main', 'sum' => 300_00, 'day' => '2026-12-23', 'account_id' => $this->coopCash, 'yes' => true, 'key' => (string) Str::uuid()], $this->coopUserId);
        $this->get(route('panel.coop_savings.backs'))->assertOk()->assertSee('৳৭৭৭');
        $this->asCoopStaff('data_entry');
        $this->get(route('panel.coop_savings.backs'))->assertOk()->assertSee('আব্দুল করিম')->assertDontSee('৳৭৭৭');
    }

    public function test_who_may_do_what(): void
    {
        $this->weekly();
        $sheet = $this->took([1 => 200]);
        $row = $sheet->rows()->sole();
        // Somebody who collects: takes money and gives receipts, sets and undoes nothing.
        $this->asCoopStaff('data_entry');
        $this->get(route('panel.coop_savings.index'))->assertOk()->assertSee('name="form_key"', false)->assertDontSee(route('panel.coop_savings.rates'), false);
        $this->post(route('panel.coop_savings.store'), $this->form(['rows' => [$this->id(2) => ['main' => '200']]]))->assertSessionHasNoErrors();
        $this->get(route('panel.coop_savings.member', $this->id(1)))->assertOk()->assertDontSee(route('panel.coop_savings.back', $this->id(1)), false);

        foreach (['rates', 'holiday', 'old', 'settings'] as $page) {
            $this->get(route('panel.coop_savings.'.$page))->assertForbidden();
        }

        foreach ([route('panel.coop_savings.row.undo', $row), route('panel.coop_savings.sheet.undo', $sheet), route('panel.coop_savings.member.rate', $this->id(1)), route('panel.coop_savings.back.store', $this->id(1)), route('panel.coop_savings.dues.sms'), route('panel.coop_savings.rates.store')] as $url) {
            $this->post($url, ['reason' => 'not allowed at all'])->assertForbidden();
        }

        // Without the permission nobody sees what somebody saved, on no page.
        $this->asCoopStaff('viewer');
        foreach ([route('panel.coop_savings.index'), route('panel.coop_savings.member', $this->id(1)), route('panel.coop_savings.dues'), route('panel.coop_savings.report'), route('panel.coop_savings.receipt', $row), route('panel.vouchers.show', $row->voucher_id)] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('panel.coop_savings.store'), $this->form(['rows' => [$this->id(2) => ['main' => '200']]]))->assertForbidden();
        $this->assertStringNotContainsString('৳', view('coop_savings::partials.member', ['party' => $this->members[1]])->render());
    }

    public function test_another_society_and_a_module_that_is_off(): void
    {
        $this->weekly();
        $sheet = $this->took([1 => 200]);
        $back = $this->gaveBack(1, 100);
        $other = BusinessSetup::create(User::factory()->create(), ['name' => 'আরেক সমিতি', 'type' => 'cooperative', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $theirs = Members::add($other, ['name' => 'অন্য সমিতির জন'], $this->coopUserId);
        $this->get(route('panel.coop_savings.member', $theirs))->assertNotFound();
        $this->post(route('panel.coop_savings.member.rate', $theirs), ['series' => 'main', 'sum' => '1', 'freq' => 'weekly', 'from' => '2026-12-23'])->assertNotFound();
        $this->post(route('panel.coop_savings.store'), $this->form(['rows' => [(string) $theirs->getKey() => ['main' => '200']]]))->assertSessionHasErrors('rows');
        $this->post(route('panel.coop_savings.rates.store'), ['pick' => [(string) $theirs->getKey()], 'sum' => '200', 'freq' => 'weekly', 'from' => '2026-12-23'])->assertSessionHasErrors('pick');
        // A person of M10 who is no member is not found here either.
        $customer = new Party(['name' => 'একজন ক্রেতা']);
        $customer->forceFill(['business_id' => $this->coop->getKey()])->save();
        $customer->roles()->create(['role_key' => 'customer']);
        $this->get(route('panel.coop_savings.member', $customer))->assertNotFound();

        $stranger = $this->signInOwner('cooperative');
        foreach ([route('panel.coop_savings.sheet', $sheet), route('panel.coop_savings.receipt', $sheet->rows()->first()), route('panel.coop_savings.backs.slip', $back), route('panel.coop_savings.member', $this->id(1))] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post(route('panel.coop_savings.sheet.undo', $sheet), ['reason' => 'not mine at all'])->assertNotFound();
        $this->assertNotNull($stranger);

        $this->asCoopOwner();
        BusinessModule::query()->updateOrCreate(['business_id' => $this->coop->getKey(), 'module' => 'M49'], ['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.coop_savings.index'))->getStatusCode());
    }

    public function test_an_account_that_is_deleted_takes_its_notes_along(): void
    {
        $this->weekly();
        $this->rules(['fine_kind' => 'day', 'fine_paisa' => 10_00]);
        $this->took([1 => ['main' => 200, 'why' => 'অসুস্থ']], more: ['note' => 'একটা নোট', 'group' => 'উত্তর পাড়া']);
        DuesSms::forget($this->coopUserId);
        $this->assertSame('একটা নোট', CoopSavingSheet::query()->sole()->note);
        $this->coop->forceFill(['status' => 'closed'])->save();
        DuesSms::forget($this->coopUserId);
        $this->assertSame([null, null, null, 200_00], [CoopSavingSheet::query()->sole()->note, CoopSavingSheet::query()->sole()->group_words, CoopSavingRow::query()->sole()->fine_why, Savings::balance($this->members[1])]);
    }

    public function test_the_demo_and_a_page_with_few_queries(): void
    {
        CoopSavingDemo::fill($this->coop, $this->coopUserId);
        $count = CoopSavingRow::query()->count();
        CoopSavingDemo::fill($this->coop, $this->coopUserId);
        $this->assertSame($count, CoopSavingRow::query()->count());
        $this->assertGreaterThan(15, $count);
        $this->assertSame(Savings::total($this->coop), array_sum(Savings::balances($this->coop)));
        $this->assertLessThan(0, $this->coopBooks('4978'));
        $this->get(route('panel.coop_savings.index'))->assertOk();
        $queries = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();

            return count(DB::getQueryLog());
        };

        foreach (['index', 'dues', 'rates', 'sheets'] as $page) {
            $before[$page] = $queries(route('panel.coop_savings.'.$page));
        }

        for ($i = 0; $i < 6; $i++) {
            $new[] = (string) Members::add($this->coop, ['name' => 'নতুন সদস্য'.str_repeat('ক', $i)], $this->coopUserId)->getKey();
        }

        $this->post(route('panel.coop_savings.rates.store'), ['pick' => $new, 'sum' => '200', 'freq' => 'weekly', 'from' => '2026-12-09'])->assertSessionHasNoErrors();

        foreach ($before as $page => $n) {
            $this->assertLessThanOrEqual($n + 2, $queries(route('panel.coop_savings.'.$page)), $page);
        }

        $this->assertCount(11, DuePlans::of($this->coop, DuePlans::SAVING));
    }

    public function test_every_page_in_english_and_the_exports(): void
    {
        $this->weekly();
        $this->rules(['fine_kind' => 'month', 'fine_paisa' => 10_00, 'fine_reason' => true, 'remind_sms' => true, 'back_approve_paisa' => 300_00]);
        $sheet = $this->took([1 => ['main' => 800, 'fine' => 10], 2 => ['main' => 100, 'why' => 'Ill']], more: ['counted' => 900_00, 'counted_yes' => true, 'note' => 'Rain']);
        $back = $this->gaveBack(1, 100);
        $this->gaveBack(1, 400);
        $this->withSession(['locale' => 'en']);
        $to = fn (string $page, mixed $with = []) => route('panel.coop_savings.'.$page, $with);

        foreach ([$to('index'), $to('print'), $to('sheets'), $to('sheet', $sheet), $to('receipt', $sheet->rows()->first()), $to('member', $this->id(1)), $to('member', $this->id(2)), $to('member.print', $this->id(1)), $to('dues'), $to('backs'), $to('backs.slip', $back), $to('back', $this->id(1)),
            $to('rates'), $to('holiday'), $to('old'), $to('settings'), $to('report'), $to('report', ['by' => 'group']), $to('report', ['by' => 'member'])] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(coop_savings|regular_dues|coop_members)\.[a-z_]+/', preg_replace('/(?:href|action|src|name|id|for)="[^"]*"/', '', $html), $url);
        }

        foreach (['csv', 'xlsx'] as $format) {
            $this->get($to('report', ['export' => $format]))->assertOk();
        }

        foreach (['bn', 'en'] as $lang) {
            $keys[$lang] = array_keys(Arr::dot(require app_path('Modules/CoopSavings/lang/'.$lang.'/coop_savings.php')));
        }

        $this->assertSame($keys['bn'], $keys['en']);
    }
}
