<?php

namespace App\Modules\Zakat\Tests;

use App\Models\AuditLog;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Zakat\Models\ZakatSheet;
use App\Modules\Zakat\Support\Givings;
use App\Modules\Zakat\Support\Sheets;
use App\Modules\Zakat\Support\Weights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M13.19 A person's own sheet: weights, the own business in it, and that nobody else sees it. Added by hand (batch 26). */
class PersonalSheetTest extends TestCase
{
    use RefreshDatabase;
    use ZakatSetup;

    public function test_weights_in_bhori_ana_rati_and_gram(): void
    {
        $this->assertSame(Weights::of(['bhori' => '1']), Weights::of(['ana' => '16']));
        $this->assertSame(Weights::of(['bhori' => '1']), Weights::of(['rati' => '96']));
        $this->assertSame(Weights::of(['bhori' => '1']), Weights::of(['gram' => '11.664']));
        // 2 bhori 8 ana at ৳200,000 = ৳500,000; 18 carat against a price for 24 is three quarters of it.
        $this->assertSame(50000000, Weights::worth(['bhori' => '2', 'ana' => '৮'], 20000000));
        $this->assertSame(37500000, Weights::worth(['bhori' => '2', 'ana' => '8', 'carat' => 18], 20000000, 24));
        $this->assertSame(50000000, Weights::worth(['bhori' => '2', 'ana' => '8', 'carat' => 18], 20000000));
        $this->assertSame(0, Weights::worth(['bhori' => ''], 20000000));
        // 7.5 bhori are 87.48 g, 52.5 bhori 612.36 g.
        $this->assertSame([Weights::of(['gram' => '87.48']), Weights::of(['gram' => '612.36'])], [Weights::of(['bhori' => '7.5']), Weights::of(['bhori' => '52.5'])]);
        $this->assertSame([150000000, 10500000], [Weights::atPrice(750, 20000000), Weights::atPrice(5250, 200000)]);
    }

    public function test_gold_savings_and_debts_typed_in_bangla(): void
    {
        $this->post(route('panel.zakat.store'), ['kind' => 'personal', 'on_day' => '2026-12-22'])->assertRedirect();
        $sheet = ZakatSheet::query()->sole();
        $this->assertSame([null, (string) $this->user->getKey()], [$sheet->business_id, (string) $sheet->user_id]);
        $this->get(route('panel.zakat.show', $sheet))->assertOk()->assertSee('সোনা ও রূপা কতটুকু')->assertSee('সঞ্চয়পত্র')->assertDontSee('বিক্রির মাল কোন দামে')->assertDontSee('>zakat.', false);

        $this->saveForm($sheet, [
            'prices' => ['gold' => ['taka' => '২,০০,০০০', 'carat' => '২২'], 'silver' => ['taka' => '২০০০']],
            'metals' => ['gold' => [['bhori' => '১', 'ana' => '৮', 'carat' => '২২'], ['gram' => '১১.৬৬৪', 'carat' => '11']], 'silver' => [['bhori' => '১০']]],
            'lines' => ['cash' => ['taka' => '৫০,০০০'], 'debt_now' => ['taka' => '20000'], 'debt_later' => ['taka' => '900000'], 'lent_old' => ['taka' => '7000']],
        ])->assertSessionHasNoErrors();
        $this->assertSame([40000000, 2000000], [$this->line($sheet, 'metal:gold')['software'], $this->line($sheet, 'metal:silver')['software']]);
        $this->assertSame([[90000000, false], [700000, false]], [[$this->line($sheet, 'debt_later')['paisa'], $this->line($sheet, 'debt_later')['used']], [$this->line($sheet, 'lent_old')['paisa'], $this->line($sheet, 'lent_old')['used']]]);
        // 400,000 + 20,000 + 50,000 − 20,000 = 450,000 → 11,250. A changed own sum needs no reason.
        $this->get(route('panel.zakat.show', $sheet))->assertOk()->assertSee('৳১১,২৫০.০০')->assertSee('value="১১.৬৬৪"', false);
        $this->saveForm($sheet, ['prices' => ['silver' => ['taka' => '2000'], 'gold' => ['taka' => '200000', 'carat' => '22']], 'metals' => ['gold' => [['bhori' => '2']]], 'lines' => ['metal:gold' => ['taka' => '390000']]])->assertSessionHasNoErrors();
        $this->assertSame([39000000, 40000000], [$this->line($sheet, 'metal:gold')['paisa'], $this->line($sheet, 'metal:gold')['software']]);
        $this->saveForm($sheet, ['metals' => ['gold' => [['bhori' => '-2']]]])->assertSessionHasErrors('metals.gold.0.bhori');
        $this->saveForm($sheet, ['prices' => ['gold' => ['taka' => '5', 'carat' => '30']]])->assertSessionHasErrors('prices.gold.carat');

        // Nothing of it in the log or readable in the database.
        $this->assertSame(0, AuditLog::query()->withoutGlobalScopes()->where('event', 'like', '%zakat%')->count());
        $this->assertStringNotContainsString('gold', (string) DB::table('zakat_sheets')->value('data_enc'));
    }

    public function test_the_own_business_comes_in_on_wish_once(): void
    {
        $this->book('1010', '3010', 200000);
        $mine = $this->sheet(ZakatSheet::PERSONAL);
        $this->get(route('panel.zakat.show', $mine))->assertSee('আগে ব্যবসার যাকাতের হিসাব শেষ করুন');
        $shop = $this->sheet();
        $this->saveForm($shop, ['do' => 'finish', 'prices' => ['silver' => ['taka' => '2000']]])->assertSessionHasNoErrors();

        $this->saveForm($mine, ['prices' => ['silver' => ['taka' => '2000']], 'lines' => ['cash' => ['taka' => '10000']]])->assertSessionHasNoErrors();
        $id = 'biz:'.$this->business->getKey();
        $this->assertSame([20000000, false], [$this->line($mine, $id)['software'], $this->line($mine, $id)['used']]);
        $this->get(route('panel.zakat.show', $mine))->assertSee('হিসাবে যাকাত আসে না')->assertSee('আলাদা করে আর দেবেন না');
        $this->saveForm($mine, ['prices' => ['silver' => ['taka' => '2000']], 'lines' => [$id => ['used' => '1']]])->assertSessionHasNoErrors();
        $this->get(route('panel.zakat.show', $mine))->assertSee('৳৫,২৫০.০০');
    }

    public function test_nobody_else_sees_it_and_a_sheet_of_another_business_is_not_found(): void
    {
        $owner = $this->user;
        $mine = $this->sheet(ZakatSheet::PERSONAL);
        $shop = $this->sheet();
        $gift = Givings::give($mine, $this->business, $owner, ['form_key' => (string) Str::uuid(), 'paid_on' => '2026-12-22', 'paisa' => 500000, 'account_id' => null, 'whom' => 'রহিমা খালা']);

        // The manager of the same shop, with the right given by the owner.
        $this->signInStaff($this->business, 'manager');
        $this->get(route('panel.zakat.index'))->assertForbidden();
        $this->allow('manager', 'core.ledger.zakat.view', 'core.ledger.zakat.manage', 'core.ledger.zakat.pay');
        $this->get(route('panel.zakat.index'))->assertOk()->assertSee(route('panel.zakat.show', $shop))->assertDontSee(route('panel.zakat.show', $mine))->assertDontSee('রহিমা');
        $this->get(route('panel.zakat.show', $shop))->assertOk();
        foreach (['', '?print=1', '?export=xlsx'] as $query) {
            $this->get(route('panel.zakat.show', $mine).$query)->assertNotFound();
        }
        $this->put(route('panel.zakat.update', $mine), ['on_day' => '2026-12-22'])->assertNotFound();
        $this->delete(route('panel.zakat.destroy', $mine))->assertNotFound();
        $this->post(route('panel.zakat.reopen', $mine))->assertNotFound();
        $this->post(route('panel.zakat.give', $mine), ['form_key' => (string) Str::uuid(), 'amount' => '5', 'paid_on' => '2026-12-22', 'source' => 'own'])->assertNotFound();
        $this->post(route('panel.zakat.undo', [$mine, $gift]), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertNotFound();
        // A payment of another sheet does not come along through one's own.
        $this->post(route('panel.zakat.undo', [$shop, $gift]), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasErrors('reason');
        $this->assertTrue($gift->fresh()->stands());

        // Another business does not find the shop's sheet.
        $this->signInOwner('retail');
        $this->get(route('panel.zakat.show', $shop))->assertNotFound();
        $this->get(route('panel.zakat.index'))->assertOk()->assertSee('এখনো কোনো হিসাব নেই');
    }

    public function test_a_viewer_with_the_right_to_look_changes_nothing(): void
    {
        $shop = $this->sheet();
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.zakat.index'))->assertForbidden();
        $this->allow('viewer', 'core.ledger.zakat.view');
        $this->get(route('panel.zakat.index'))->assertOk()->assertDontSee('নতুন হিসাব শুরু করুন');
        $this->get(route('panel.zakat.show', $shop))->assertOk()->assertDontSee('name="do"', false)->assertDontSee('লিখে রাখুন');
        $this->post(route('panel.zakat.store'), ['kind' => 'personal', 'on_day' => '2026-12-22'])->assertForbidden();
        $this->put(route('panel.zakat.update', $shop), ['on_day' => '2026-12-22'])->assertForbidden();
        $this->post(route('panel.zakat.give', $shop), [])->assertForbidden();
    }

    public function test_the_copy_of_the_business_never_holds_it_and_the_own_copy_does(): void
    {
        $mine = $this->sheet(ZakatSheet::PERSONAL);
        $this->saveForm($mine, ['lines' => ['cash' => ['taka' => '4321']]])->assertSessionHasNoErrors();
        $this->sheet();
        $rows = function (array $sets, string $scope, string $key) {
            $set = collect($sets)->firstWhere('key', $key);

            return array_map(fn (object $r) => ExportSets::clean($set, (array) $r, $scope), $set['query']->get()->all());
        };
        $business = $rows(ExportSets::business($this->business)['sets'], 'business', 'zakat_sheets');
        $this->assertCount(1, $business);
        $this->assertStringNotContainsString('432100', json_encode($business));
        $own = $rows(ExportSets::personal($this->user), 'personal', 'zakat_sheets');
        $this->assertCount(1, $own);
        $this->assertStringContainsString('432100', $own[0]['data']);
    }

    public function test_the_account_goes_and_the_own_sheets_with_it(): void
    {
        $this->book('1010', '3010', 100000);
        $mine = $this->sheet(ZakatSheet::PERSONAL);
        $shop = $this->sheet();
        $give = fn (ZakatSheet $s, ?string $account) => Givings::give($s, $this->business, $this->user, ['form_key' => (string) Str::uuid(), 'paid_on' => '2026-12-22', 'paisa' => 10000, 'account_id' => $account, 'whom' => 'রহিমা খালা']);
        $give($mine, null);
        $give($mine, $this->account('1010'));
        $give($shop, null);
        $kept = $give($shop, $this->account('1010'));
        Sheets::forget((string) $this->user->getKey());
        $this->assertSame([(string) $shop->getKey()], ZakatSheet::query()->pluck('id')->map(strval(...))->all());
        $left = Givings::of($shop);
        $this->assertSame([2, 20000, ''], [count($left), Givings::sum($left), implode('', array_map(fn ($p) => $p->whom(), $left))]);
        $this->assertSame(2, DB::table('vouchers')->where('voucher_type', 'zakat_paid')->count());
        $this->assertNull($kept->fresh()->data);
    }
}
