<?php

namespace App\Modules\SackAdvances\Tests;

use App\Models\AuditLog;
use App\Modules\Ledger\Support\Money;
use App\Modules\SackAdvances\Models\SackAdvance;
use App\Modules\SackAdvances\Models\SackAdvancePermit;
use App\Modules\SackAdvances\Support\AdvanceGate;
use App\Modules\SackAdvances\Support\Holds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M61.04 The pages of advances against sacks, of the storage and of the admin. Added by hand (batch 37). */
class SackAdvancePagesTest extends TestCase
{
    use RefreshDatabase;
    use SackSetup;

    public function test_the_shut_page_says_why_and_has_no_form(): void
    {
        $page = $this->clean($this->get(route('panel.sack_advances.index')))->assertSee(__('sack_advances.shut.title'))->assertSee('ধারা ১৫(১)')->assertSee(__('sack_advances.not_ours'));
        $page->assertDontSee(route('panel.sack_advances.create'), false);
        $this->get(route('panel.sack_advances.create'))->assertRedirect(route('panel.sack_advances.index'));
        $lot = $this->lot();
        $this->post(route('panel.sack_advances.store'), $this->form($this->newPerson('ব্যাংক'), $lot->id))->assertSessionHasErrors('lender_party_id');
        $this->assertSame(0, SackAdvance::query()->count());
        $this->english(route('panel.sack_advances.index'));
    }

    /** @return array<string, mixed> */
    private function form(string $lender, string $lot, array $with = []): array
    {
        return $with + ['form_key' => (string) Str::uuid(), 'party_id' => $this->farmer, 'lender_party_id' => $lender, 'amount' => '২০,০০০', 'given_on' => '2026-12-20', 'due_on' => '2027-05-20', 'way' => 'direct', 'sacks' => [$lot => '৬০'], 'agreed' => '1', 'agreed_on' => '2026-12-19', 'lender_ref' => 'LN-7'];
    }

    public function test_an_advance_from_the_form_to_the_last_sack(): void
    {
        $bank = $this->openGate();
        $this->clean($this->get(route('panel.sack_advances.create')))->assertSee(__('sack_advances.no_farmers'));
        $lot = $this->lot();
        $this->clean($this->get(route('panel.sack_advances.create')))->assertSee('করিম মিয়া');
        $this->clean($this->get(route('panel.sack_advances.create', ['party' => $this->farmer])))->assertSee('name="sacks['.$lot->id.']"', false)->assertSee('নমুনা কৃষি ব্যাংক');
        $this->post(route('panel.sack_advances.store'), $this->form($bank, $lot->id, ['agreed' => '']))->assertSessionHasErrors('agreed');
        $this->post(route('panel.sack_advances.store'), $this->form($bank, $lot->id, ['way' => 'through', 'account_id' => '']))->assertSessionHasErrors('account_id');
        $this->post(route('panel.sack_advances.store'), $this->form($bank, $lot->id, ['amount' => ['x'], 'sacks' => 'x']))->assertSessionHasErrors(['amount', 'sacks']);
        $this->post(route('panel.sack_advances.store'), $this->form($bank, $lot->id))->assertSessionHasNoErrors()->assertRedirect();
        $a = SackAdvance::query()->sole();
        $this->assertSame([2000000, 60], [$a->paisa, Holds::on($lot)]);

        $show = route('panel.sack_advances.show', $a);
        $this->clean($this->get($show))->assertSee('৳২০,০০০')->assertSee(__('sack_advances.steps.do.paid_direct'))->assertDontSee(__('sack_advances.steps.do.given'));
        $this->clean($this->get(route('panel.sack_advances.index')))->assertSee('করিম মিয়া')->assertSee('৳২০,০০০');
        $step = fn (array $with) => $this->from($show)->post(route('panel.sack_advances.steps.store', $a), $with + ['form_key' => (string) Str::uuid(), 'on_day' => '2026-12-25']);
        $step(['kind' => 'paid_in', 'amount' => '২১০০০', 'account_id' => $this->cash()])->assertSessionHasNoErrors()->assertRedirect($show);
        $this->clean($this->get($show))->assertSee(__('sack_advances.here', ['sum' => Money::show(2100000)]))->assertSee('KL-');
        $this->clean($this->get(route('panel.sack_advances.index')))->assertSee(__('sack_advances.here', ['sum' => Money::show(2100000)]));
        $step(['kind' => 'passed', 'amount' => '২১০০১', 'account_id' => $this->cash()])->assertSessionHasErrors('amount');
        $this->clean($this->get($show))->assertSee('২১০০১');
        $step(['kind' => 'passed', 'amount' => '২১০০০', 'account_id' => $this->cash()])->assertSessionHasNoErrors();
        $step(['kind' => 'said', 'amount' => '০', 'who' => ''])->assertSessionHasErrors('who');
        $step(['kind' => 'said', 'amount' => '০', 'who' => 'শাখা ম্যানেজার'])->assertSessionHasNoErrors();
        $step(['kind' => 'freed', 'sacks' => [$lot->id => '১০'], 'who' => 'শাখা ম্যানেজার'])->assertSessionHasNoErrors();
        $this->assertSame(50, Holds::on($lot));
        $step(['kind' => 'freed', 'all' => '1', 'who' => 'শাখা ম্যানেজার'])->assertSessionHasNoErrors();
        $this->assertSame(0, Holds::on($lot));
        $freed = $a->steps()->where('kind', 'freed')->where('sacks', 50)->value('id');
        $this->post(route('panel.sack_advances.steps.undo', [$a, $freed]), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post(route('panel.sack_advances.steps.undo', [$a, $freed]), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame(50, Holds::on($lot));
        $this->post(route('panel.sack_advances.undo', $a), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHas('error');

        foreach (['csv', 'xlsx', 'pdf'] as $format) {
            $this->get(route('panel.sack_advances.index', ['export' => $format]))->assertOk();
        }
        $this->clean($this->get(route('panel.cold_lots.farmer', $this->farmer)))->assertSee(__('sack_advances.title'))->assertSee('নমুনা কৃষি ব্যাংক');
    }

    public function test_who_may_see_and_write_it(): void
    {
        $lot = $this->lot();
        $a = $this->advance($this->openGate(), [$lot->id => 60]);
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.sack_advances.index'))->assertForbidden();
        $this->get(route('panel.sack_advances.show', $a))->assertForbidden();
        // Who sees the sacks of a farmer but not the advances is not told of them.
        $this->get(route('panel.cold_lots.farmer', $this->farmer))->assertOk()->assertDontSee('নমুনা কৃষি ব্যাংক');

        [, $other] = $this->owner('ricemill');
        $this->storageOn($other);
        $this->freshAccess();
        $this->get(route('panel.sack_advances.show', $a))->assertNotFound();
        $this->post(route('panel.sack_advances.undo', $a), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertNotFound();
        $this->get(route('panel.sack_advances.index'))->assertOk()->assertDontSee('করিম মিয়া');
    }

    public function test_an_admin_opens_and_shuts_it(): void
    {
        $this->signInAdmin();
        $paper = array_diff_key($this->paper(), array_flip(['lender_name', 'kind', 'valid_until']));
        $this->clean($this->get(route('admin.sack_advances.index')))->assertSee($this->business->name)->assertSee(__('sack_advance_permits.platform.none'));
        $this->post(route('admin.sack_advances.platform'), ['words' => ''] + $paper)->assertSessionHasErrors('words');
        $this->post(route('admin.sack_advances.platform'), $paper)->assertSessionHasNoErrors();
        $this->clean($this->get(route('admin.sack_advances.show', $this->business)))->assertSee(__('sack_advance_permits.business.cannot'));
        $this->post(route('admin.sack_advances.open', $this->business), $this->paper(['valid_until' => '']))->assertSessionHasErrors('valid_until');
        $this->post(route('admin.sack_advances.open', $this->business), $this->paper())->assertSessionHasNoErrors();
        $this->post(route('admin.sack_advances.open', $this->business), $this->paper(['lender_name' => 'নমুনা ক্ষুদ্রঋণ', 'kind' => 'mfi']))->assertSessionHasNoErrors();
        // A new paper of the first one takes the place of the old.
        $this->post(route('admin.sack_advances.open', $this->business), $this->paper(['number' => 'নতুন-৮']))->assertSessionHasNoErrors();
        $this->assertSame(['নমুনা কৃষি ব্যাংক', 'নমুনা ক্ষুদ্রঋণ'], array_values(AdvanceGate::lenders($this->business)));
        $this->clean($this->get(route('admin.sack_advances.show', $this->business)))->assertSee('নতুন-৮')->assertSee(__('sack_advance_permits.business.history'));
        $this->clean($this->get(route('admin.sack_advances.index', ['show' => 'open'])))->assertSee('নমুনা ক্ষুদ্রঋণ');
        $permit = SackAdvancePermit::query()->notShut()->where('kind', 'mfi')->firstOrFail();
        $this->post(route('admin.sack_advances.shut', $permit), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.sack_advances.shut', $permit), ['reason' => 'লাইসেন্স বাতিল হয়েছে'])->assertSessionHasNoErrors();
        $this->assertCount(1, AdvanceGate::lenders($this->business));
        $this->assertSame(1, AuditLog::query()->where('event', 'admin.sack_advance.shut')->count());
        $this->assertSame(2, DB::table('party_roles')->where('role_key', 'lender')->count());

        // Support looks, only super writes.
        $this->signInAdmin(['support']);
        $this->clean($this->get(route('admin.sack_advances.index')));
        $this->post(route('admin.sack_advances.platform'), $paper)->assertForbidden();
    }

    public function test_every_page_in_english(): void
    {
        $this->farmer = $this->newPerson('Karim Mia');
        $lot = $this->lot();
        $lot->forceFill(['goods' => 'Potato'])->save();
        $bank = $this->openGate(['lender_name' => 'Sample Bank']);
        $a = $this->advance($bank, [$lot->id => 60], ['way' => 'through', 'account_id' => $this->cash(), 'passed_on' => false]);
        $a->steps()->update(['created_by' => null]);

        $this->english(route('panel.sack_advances.index'));
        $this->english(route('panel.sack_advances.create'));
        $this->english(route('panel.sack_advances.create', ['party' => $this->farmer]));
        $this->english(route('panel.sack_advances.show', $a));
        $this->signInAdmin();
        SackAdvancePermit::query()->update(['given_by' => 'Sample', 'number' => 'S-1', 'checked_by' => 'Sample', 'words' => 'Seen.', 'opened_by' => null]);
        $this->english(route('admin.sack_advances.index'));
        $this->english(route('admin.sack_advances.show', $this->business));
    }

    /** From whom a farmer borrowed is for who may see advances, not for everybody who carries sacks. */
    public function test_who_carries_sacks_hears_that_they_are_held_and_not_for_whom(): void
    {
        $lot = $this->lot(100);
        $this->advance($this->openGate(), [$lot->id => 60]);
        $pages = [route('panel.cold_lots.show', $lot), route('panel.cold_outs.create', ['party' => $this->farmer]), route('panel.cold_lots.farmer', $this->farmer)];
        $this->clean($this->get($pages[0]))->assertSee('নমুনা কৃষি ব্যাংক');

        $this->signInStaff($this->business, 'data_entry');

        foreach ($pages as $i => $page) {
            $page = $this->clean($this->get($page))->assertDontSee('নমুনা কৃষি ব্যাংক');
            $i < 2 && $page->assertSee('৬০ বস্তা আটকে রাখা আছে');
        }

        $this->post(route('panel.cold_outs.store'), ['form_key' => (string) Str::uuid(), 'party_id' => $this->farmer, 'sacks' => [(string) $lot->id => '41'], 'out_on' => '2026-12-26'])->assertSessionHas('error', fn (string $words) => ! str_contains($words, 'নমুনা কৃষি ব্যাংক'));
    }

    public function test_the_words_go_with_the_account_of_the_owner(): void
    {
        $lot = $this->lot(100);
        $lot->forceFill(['mark' => 'করিমের ছাপ', 'note' => 'ভেজা বস্তা'])->save();
        $a = $this->advance($this->openGate(), [$lot->id => 60], ['note' => 'বীজের জন্য', 'lender_ref' => 'হিসাব ৭৭']);
        \App\Modules\SackAdvances\Support\SackAdvances::step($this->business, $a, 'said', $this->event(['paisa' => 100]), (string) $this->user->id);
        $words = fn () => (string) json_encode([DB::table('cold_lots')->get(), DB::table('sack_advances')->get(), DB::table('sack_advance_steps')->get()], JSON_UNESCAPED_UNICODE);
        $this->business->forceFill(['status' => 'closed'])->save();
        \App\Modules\ColdLots\Support\LotDesk::forget((string) $this->business->owner_id);
        \App\Modules\SackAdvances\Support\SackAdvances::forget((string) $this->business->owner_id);
        $this->assertDoesNotMatchRegularExpression('/করিমের|ভেজা|বীজের|হিসাব ৭৭|ম্যানেজার/u', $words());
        $this->assertSame(1, DB::table('sack_advances')->where('paisa', 20000_00)->count());
    }
}
