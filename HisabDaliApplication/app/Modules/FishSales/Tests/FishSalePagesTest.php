<?php

namespace App\Modules\FishSales\Tests;

use App\Models\Membership;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\FishSales\Database\Seeders\FishSalesDemo;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\Livestock\Support\Heads;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M85.04 The pages of harvests and sales, as a farmer types them. Added by hand (batch 47). */
class FishSalePagesTest extends TestCase
{
    use FishSaleSetup;
    use PageWalk;
    use RefreshDatabase;

    public function test_from_the_pond_to_the_slip_in_bangla_digits(): void
    {
        $this->get(route('panel.fish_sales.index'))->assertOk()->assertSee(__('fish_sales.none'));
        $this->get(route('panel.fish_sales.create'))->assertOk()->assertSee('এখন কোনো পুকুরে মাছ লেখা নেই');
        $a = $this->cycle();
        $rui = $a->id.'|'.$a->kinds()->where('name', 'রুই')->value('id');
        $this->get(route('panel.fish_sales.create', ['of' => (string) $a->id]))->assertOk()->assertSee('বড় পুকুর: রুই (আনুমানিক ৩০০টি)')->assertSee('মিশ্র মাছ');

        $this->send(['kind' => 'arot', 'rows' => [['of' => $rui], ['of' => $rui, 'pieces' => '৫']]])->assertSessionHasErrors('rows.1.kg');
        $this->send(['kind' => 'arot', 'rows' => [['of' => 'x', 'kg' => '5'], ['of' => $a->id.'|other', 'kg' => '5']]])->assertSessionHasErrors('rows.0.of');
        $this->send(['kind' => 'arot', 'rows' => [['of' => $a->id.'|other', 'kg' => '5']]])->assertSessionHasErrors('rows.0.other_name');
        $this->send(['kind' => 'arot', 'party_name' => 'হারুন', 'rows' => [['of' => $rui, 'kg' => '5', 'pieces' => '৩০১']]])->assertSessionHasErrors('more_ok');
        $this->followingRedirects()->from(route('panel.fish_sales.create'))->post(route('panel.fish_sales.store'), ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-21', 'kind' => 'arot', 'party_name' => 'হারুন', 'rows' => [['of' => $rui, 'kg' => '5', 'pieces' => '৩০১']]])->assertOk()->assertSee('হিসাবের চেয়ে বেশি উঠেছে')->assertSee('হারুন');
        $this->assertSame(0, FishSale::query()->count());

        $response = $this->send(['kind' => 'arot', 'party_name' => 'হারুন আড়তদার', 'then' => 'slip', 'crates' => '৫', 'carried_by' => 'কালামের পিকআপ', 'done_on' => '২০২৬-১২-১৫', 'costs' => ['labour' => '১,২০০'], 'cost_account_id' => $this->account('1010'),
            'rows' => [['of' => $rui, 'grade' => 'বড়', 'maund' => '২', 'kg' => '৫.৫', 'per_kg' => '২']]])->assertSessionHasNoErrors();
        $sale = FishSale::query()->sole();
        $response->assertRedirect(route('panel.fish_sales.slips.create', $sale));
        $row = $sale->rows()->sole();
        $this->assertSame([85.5, 171, 129, 120000], [$row->kg, $row->pieces, Heads::of($a)->kinds[$row->livestock_batch_kind_id], $this->balance('5140')]);

        // Seven days without a slip: on top, also when another month is looked at.
        $this->get(route('panel.fish_sales.index', ['period' => 'last_month']))->assertOk()->assertSee('স্লিপ এখনো লেখা হয়নি')->assertSee('রুই (বড়) ৮৫.৫ কেজি');
        $this->get(route('panel.fish_sales.receipt', $sale))->assertOk()->assertSee('মাছের চালান')->assertSee('২ মণ ৫.৫ কেজি')->assertSee('কালামের পিকআপ')->assertDontSee('৳');

        $this->get(route('panel.fish_sales.slips.create', $sale))->assertOk()->assertSee('রুই (বড়)')->assertSee('৮৫.৫');
        $this->sendSlip($sale, ['rows' => [(string) $row->id => ['kg' => '৮৪', 'rate' => '৯,৬০০', 'rate_by' => 'maund']], 'commission' => '১২০', 'commission_by' => 'pct'])->assertSessionHasErrors('commission');
        $this->sendSlip($sale, ['rows' => ['x' => ['kg' => '1', 'rate' => '5']]])->assertSessionHasErrors('rows');
        $this->sendSlip($sale, ['rows' => [(string) $row->id => ['kg' => '৮৪', 'rate' => '৯,৬০০', 'rate_by' => 'maund']], 'commission' => '৫', 'commission_by' => 'pct', 'kept' => ['ice' => '১৫০', 'labour' => '৫০'], 'pay' => 'part', 'paid' => '১০,০০০', 'slip_no' => '৭৭'])->assertSessionHasNoErrors()->assertRedirect(route('panel.fish_sales.show', $sale));
        // 84 kg at ৳9,600 a maund: 20,160; 5% is 1,008; 200 more; 10,000 paid.
        $this->assertSame([-2016000, 895200], [$this->balance('4985'), $this->balance('1100')]);
        $this->get(route('panel.fish_sales.show', $sale))->assertOk()->assertSee('৳২০,১৬০.০০')->assertSee('কমিশন (৫%)')->assertSee('৳১,০০৮.০০')->assertSee('৳৮,৯৫২.০০')->assertSee('ওজন কমেছে ১.৫ কেজি')->assertSee('আড়তদারের হিসাব');
        $this->get(route('panel.fish_sales.slips.create', $sale))->assertRedirect(route('panel.fish_sales.show', $sale));
        $trade = LivestockTrade::query()->sole();
        $this->get(route('panel.livestock_books.trades.show', $trade))->assertOk()->assertSee('বরফ, লেবার, খাজনা, ভাড়া কেটেছেন')->assertSee('৳২০০.০০')->assertSee('৳১০,০০০.০০');

        // One more cost, then all of it back.
        $this->post(route('panel.fish_sales.cost', $sale), ['form_key' => (string) Str::uuid(), 'cost_day' => '2026-12-16', 'costs' => ['carriage' => '৭০০'], 'cost_account_id' => $this->account('1010')])->assertSessionHasNoErrors();
        $this->get(route('panel.fish_sales.show', $sale))->assertOk()->assertSee('৳১,৯০০.০০');
        $this->post(route('panel.fish_sales.undo', $sale), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post(route('panel.fish_sales.undo', $sale), ['reason' => 'মাছ আসলে যায়নি'])->assertSessionHasNoErrors();
        $this->assertSame([400, 0, 0], [Heads::of($a)->alive, $this->balance('1010'), $this->balance('1100')]);
        $this->get(route('panel.fish_sales.show', $sale))->assertOk()->assertSee('মাছ আসলে যায়নি')->assertDontSee(route('panel.fish_sales.undo', $sale), false);
    }

    public function test_a_sale_by_hand_its_receipt_and_the_report(): void
    {
        $a = $this->cycle();
        $rui = $a->id.'|'.$a->kinds()->where('name', 'রুই')->value('id');
        $this->send(['kind' => 'wholesale', 'rows' => [['of' => $rui, 'kg' => '10', 'pieces' => '10', 'rate' => '300']], 'pay' => 'part', 'paid' => '1000'])->assertSessionHasErrors('party_id');
        $this->send(['kind' => 'wholesale', 'party_name' => 'মতিন পাইকার', 'rows' => [['of' => $rui, 'kg' => '10', 'pieces' => '10', 'rate' => '3000', 'rate_by' => 'all']], 'pay' => 'part', 'paid' => '১০০০'])->assertSessionHasNoErrors();
        $sale = FishSale::query()->sole();
        $this->assertSame([-300000, 200000], [$this->balance('4985'), $this->balance('1100')]);
        $this->send(['kind' => 'retail', 'rows' => [['of' => $a->id.'|mixed', 'kg' => '2', 'pieces' => '4']], 'total' => '৫০০'])->assertSessionHasNoErrors();
        $this->send(['kind' => 'home', 'rows' => [['of' => $rui, 'kg' => '1', 'pieces' => '1']]])->assertSessionHasNoErrors();
        $this->send(['kind' => 'given', 'rows' => [['of' => $rui, 'kg' => '1', 'pieces' => '1']], 'note' => 'মসজিদে'])->assertSessionHasNoErrors();

        foreach (['thermal58', 'thermal80', 'a5', 'nothing'] as $paper) {
            $this->get(route('panel.fish_sales.receipt', [$sale, 'paper' => $paper]))->assertOk()->assertSee('মতিন পাইকার')->assertSee('২,০০০');
        }

        $this->get(route('panel.fish_sales.index'))->assertOk()->assertSee('বাকিতে ৳২,০০০.০০')->assertSee('৳৩,৫০০.০০')->assertSee('মিশ্র মাছ ২ কেজি');

        foreach (['kind', 'buyer', 'pond', 'month', 'x'] as $by) {
            $this->get(route('panel.fish_sales.report', ['by' => $by]))->assertOk()->assertSee('৳৩,৫০০.০০')->assertSee('ঘরে খাওয়া ও উপহার ২ কেজি');
        }

        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.fish_sales.report', ['by' => 'buyer', 'export' => $format]))->assertOk();
        }
    }

    public function test_every_page_in_both_languages_with_the_demo(): void
    {
        $a = $this->cycle($this->pond('Big pond'), ['title' => 'Winter', 'rows' => [['name' => 'Rui', 'heads' => 900, 'kg' => 9], ['name' => 'Katla', 'heads' => 500, 'kg' => 9]]]);
        FishSalesDemo::fill($this->business, (string) $this->user->id);
        FishSalesDemo::fill($this->business, (string) $this->user->id);
        $this->assertSame([3, 2, 1], [FishSale::query()->count(), \App\Modules\FishSales\Models\FishSaleSlip::query()->count(), \App\Modules\FishArots\Models\FishArot::query()->count()]);
        $this->assertSame(900 - 200 - 150 - 100, Heads::of($a)->kinds[(string) $a->kinds()->where('name', 'Rui')->value('id')]);
        $this->record($a, 'treatment', ['name' => 'Test', 'wait' => ['fish' => 5], 'done_on' => '2026-12-21']);
        $this->harvest('retail', [$this->fish($a, 'Rui', '1', ['pieces' => 1, 'rate_paisa' => 100])], ['done_on' => '2026-12-22', 'wait_ok' => true, 'wait_reason' => 'Test reason', 'grade' => 'big']);
        $starts = [route('panel.fish_sales.index'), route('panel.fish_arots.index'), route('panel.fish_sales.report', ['by' => 'month']), ...array_map(fn (string $k) => route('panel.fish_sales.create', ['kind' => $k]), FishSale::KINDS), ...FishSale::query()->get()->flatMap(fn (FishSale $s) => [route('panel.fish_sales.show', $s), route('panel.fish_sales.receipt', $s)])->all()];
        $names = ['নমুনা', 'হারুন আড়তদার', 'মতিন পাইকার', 'মৎস্য আড়ত', 'বাজার', 'বড়', 'মাঝারি', '১১২', 'Rui', 'Katla', 'Big pond', 'Winter', 'Test', $this->business->name, $this->user->name];

        // A paper is printed in the language of the papers of the business, so it is only opened here.
        foreach (['bn', 'en'] as $locale) {
            $this->user->forceFill(['locale' => $locale])->save();
            $walk = $this->walkPages($starts, '#^/panel/fish_(sales|arots)(?!.*receipt)#', $locale, $names, 70);
            $this->assertSame([], $walk['faults']);
            $this->assertGreaterThan(9, $walk['pages']);
        }

        $this->assertSame([], $this->sendOddForms(array_map(fn (string $k) => route('panel.fish_sales.create', ['kind' => $k]), FishSale::KINDS)));
    }

    public function test_who_may_see_write_and_take_back(): void
    {
        $a = $this->cycle();
        $sale = $this->harvest('arot', [$this->fish($a, 'রুই', '10', ['pieces' => 10])]);
        $slip = $this->slip($sale, [['kg' => '10', 'rate_paisa' => 10000]]);
        $other = $this->harvest('retail', [$this->fish($a, 'রুই', '1', ['pieces' => 1, 'rate_paisa' => 10000])]);
        $this->post(route('panel.fish_sales.slips.undo', [$other, $slip]), ['reason' => 'ভুল লেখা হয়েছে'])->assertNotFound();
        $this->get(route('panel.fish_sales.slips.create', $other))->assertNotFound();

        $this->signInStaff($this->business, 'data_entry');
        $role = Membership::withoutGlobalScope('business')->where('user_id', auth()->id())->first()->role;
        $role->syncPermissions(['agri.livestock.unit.view', 'agri.livestock.money.create']);
        $this->freshAccess();
        $this->get(route('panel.fish_sales.show', $sale))->assertOk()->assertDontSee('আড়তদারের হিসাব')->assertDontSee(__('fish_sales.undo'));
        $this->get(route('panel.fish_sales.report'))->assertForbidden();
        $this->post(route('panel.fish_sales.undo', $sale), ['reason' => 'ভুল লেখা হয়েছে'])->assertForbidden();
        $this->post(route('panel.fish_sales.slips.undo', [$sale, $slip]), ['reason' => 'ভুল লেখা হয়েছে'])->assertForbidden();
        // A new name needs the key of parties.
        $this->send(['kind' => 'arot', 'party_name' => 'নতুন লোক', 'rows' => [['of' => $a->id.'|mixed', 'kg' => '1']]])->assertSessionHasErrors('party_id');

        $role->syncPermissions(['agri.livestock.unit.view']);
        $this->freshAccess();
        $this->get(route('panel.fish_sales.index'))->assertForbidden();
        $this->send(['kind' => 'retail', 'rows' => []])->assertForbidden();

        [, $stranger] = $this->owner('fish');
        $this->livestockOn($stranger);
        $this->freshAccess();
        $this->get(route('panel.fish_sales.show', $sale))->assertNotFound();
        $this->get(route('panel.fish_sales.receipt', $sale))->assertNotFound();
        $this->post(route('panel.fish_sales.undo', $sale), ['reason' => 'ভুল লেখা হয়েছে'])->assertNotFound();
        $this->send(['kind' => 'retail', 'rows' => [['of' => $a->id.'|mixed', 'kg' => '1', 'rate' => '5']]])->assertSessionHasErrors('rows.0.of');
        $this->assertSame(2, FishSale::withoutGlobalScope('business')->count());
    }

    /** @param array<string, mixed> $data */
    private function send(array $data): TestResponse
    {
        return $this->post(route('panel.fish_sales.store'), $data + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-21', 'pay' => 'now', 'payment_account_id' => $this->accountOrNone()]);
    }

    /** @param array<string, mixed> $data */
    private function sendSlip(FishSale $sale, array $data): TestResponse
    {
        return $this->post(route('panel.fish_sales.slips.store', $sale), $data + ['form_key' => (string) Str::uuid(), 'sold_on' => '2026-12-16', 'commission_by' => 'sum', 'pay' => 'now', 'payment_account_id' => $this->accountOrNone()]);
    }

    private function accountOrNone(): string
    {
        return (string) \Illuminate\Support\Facades\DB::table('accounts')->where('business_id', \App\Support\Access\CurrentBusiness::id() ?? $this->business->id)->where('code', '1010')->value('id');
    }
}
