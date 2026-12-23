<?php

namespace App\Modules\Zakat\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\Zakat\Models\ZakatPayment;
use App\Modules\Zakat\Models\ZakatSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M13.19 Zakat that was given: out of the business, out of the own pocket, taken back; paper and Excel. Added by hand (batch 26). */
class GivingTest extends TestCase
{
    use RefreshDatabase;
    use ZakatSetup;

    private function give(ZakatSheet $sheet, array $over = [])
    {
        return $this->post(route('panel.zakat.give', $sheet), $over + ['form_key' => (string) Str::uuid(), 'amount' => '১,০০০', 'paid_on' => '2026-12-22', 'source' => $this->account('1010'), 'whom' => 'রহিমা খালা']);
    }

    private function done(): ZakatSheet
    {
        $this->book('1010', '3010', 200000);
        $sheet = $this->sheet();
        $this->saveForm($sheet, ['do' => 'finish', 'prices' => ['silver' => ['taka' => '2000']]])->assertSessionHasNoErrors();

        return $sheet->fresh();
    }

    public function test_out_of_the_business_it_is_the_owners_drawing_and_no_expense(): void
    {
        $sheet = $this->done();
        $key = (string) Str::uuid();
        $this->give($sheet, ['form_key' => $key])->assertSessionHasNoErrors()->assertRedirect(route('panel.zakat.show', $sheet).'#give');
        $this->give($sheet, ['form_key' => $key])->assertSessionHasNoErrors();
        $voucher = Voucher::query()->where('voucher_type', 'zakat_paid')->sole();
        $this->assertStringStartsWith('ZK-', $voucher->number);
        $this->assertSame([100000, 19900000, -20000000], [$this->balance('3020'), $this->balance('1010'), $this->balance('3010')]);
        $this->give($sheet, ['amount' => '500', 'source' => 'own', 'whom' => ''])->assertSessionHasNoErrors();
        $this->assertSame(19900000, $this->balance('1010'));
        $this->get(route('panel.zakat.show', $sheet))->assertOk()->assertSee('৳১,৫০০.০০')->assertSee('৳৩,৫০০.০০')->assertSee('রহিমা খালা')->assertSee('মালিকের উত্তোলন');
        $this->get(route('panel.zakat.index'))->assertOk()->assertSee('৳১,৫০০.০০');
        $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee('যাকাত দেওয়া')->assertDontSee('রহিমা');

        // The log knows that it was given, not how much nor to whom.
        $logs = AuditLog::query()->withoutGlobalScopes()->where('event', 'like', '%zakat%')->get()->toJson(JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('core.ledger.zakat_paid.created', $logs);
        $this->assertStringNotContainsString('রহিমা', $logs);
        $this->assertDoesNotMatchRegularExpression('/1,?000\.00|100000|১,?০০০/u', $logs);
    }

    public function test_taken_back_here_or_from_the_page_of_the_voucher(): void
    {
        $sheet = $this->done();
        $this->give($sheet);
        $this->give($sheet, ['amount' => '2000']);
        $this->give($sheet, ['amount' => '300', 'source' => 'own']);
        [$own, $second, $first] = [ZakatPayment::query()->whereNull('voucher_id')->sole(), ZakatPayment::query()->whereHas('voucher', fn ($q) => $q->where('total_paisa', 200000))->sole(), ZakatPayment::query()->whereHas('voucher', fn ($q) => $q->where('total_paisa', 100000))->sole()];

        $this->post(route('panel.zakat.undo', [$sheet, $first]), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.zakat.undo', [$sheet, $first]), ['reason' => 'ভুল করে দুবার লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->post(route('panel.zakat.undo', [$sheet, $first]), ['reason' => 'ভুল করে দুবার লেখা হয়েছে'])->assertSessionHasErrors('reason');
        Vouchers::reverse($second->voucher, 'অন্য পাতা থেকে বাতিল করা হলো', (string) $this->user->getKey());
        $this->assertSame([0, 20000000], [$this->balance('3020'), $this->balance('1010')]);
        $this->get(route('panel.zakat.show', $sheet))->assertOk()->assertSee('৳৩০০.০০')->assertSee('৳৪,৭০০.০০');
        $this->post(route('panel.zakat.undo', [$sheet, $own]), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertFalse($own->fresh()->stands());
    }

    public function test_the_payments_stay_with_the_next_version_and_a_draft_with_payments_is_not_thrown_away(): void
    {
        $sheet = $this->sheet();
        $this->book('1010', '3010', 200000);
        $this->give($sheet, ['source' => 'own'])->assertSessionHasNoErrors();
        $this->delete(route('panel.zakat.destroy', $sheet))->assertSessionHas('error');
        $this->saveForm($sheet, ['do' => 'finish', 'prices' => ['silver' => ['taka' => '2000']]])->assertSessionHasNoErrors();
        $this->post(route('panel.zakat.reopen', $sheet));
        $new = ZakatSheet::query()->where('version_no', 2)->sole();
        $this->get(route('panel.zakat.show', $new))->assertSee('রহিমা খালা')->assertSee('৳১,০০০.০০');
        $this->delete(route('panel.zakat.destroy', $new))->assertRedirect(route('panel.zakat.index'));
        $this->assertSame(1, ZakatPayment::query()->count());
    }

    public function test_wrong_input_and_money_of_others_is_refused(): void
    {
        $sheet = $this->done();
        $this->give($sheet, ['amount' => '0'])->assertSessionHasErrors('amount');
        $this->give($sheet, ['paid_on' => '2026-12-23'])->assertSessionHasErrors('paid_on');
        $this->give($sheet, ['source' => $this->account('4010')])->assertSessionHasErrors('source');
        $this->give($sheet, ['form_key' => 'x'])->assertSessionHasErrors('form_key');
        // The owner of another shop: not this sheet, and not the money of this shop on the own sheet.
        $other = $this->signInOwner('retail')['user'];
        $this->give($sheet, ['source' => 'own'])->assertNotFound();
        $this->post(route('panel.zakat.store'), ['kind' => 'personal', 'on_day' => '2026-12-22']);
        $this->give(ZakatSheet::query()->where('user_id', $other->getKey())->sole())->assertSessionHasErrors('source');
        $this->assertSame(0, Voucher::withoutGlobalScope('business')->where('voucher_type', 'zakat_paid')->count());
    }

    public function test_the_own_zakat_only_out_of_the_own_business(): void
    {
        $this->book('1010', '3010', 5000);
        $shop = $this->business;
        $staff = $this->signInStaff($shop, 'manager');
        $this->allow('manager', 'core.ledger.zakat.view', 'core.ledger.zakat.manage', 'core.ledger.zakat.pay');
        $this->post(route('panel.zakat.store'), ['kind' => 'personal', 'on_day' => '2026-12-22'])->assertRedirect();
        $own = ZakatSheet::query()->where('user_id', $staff->getKey())->sole();
        $this->get(route('panel.zakat.show', $own))->assertOk()->assertSee('এর মালিক হতে হবে')->assertDontSee('value="'.$this->account('1010').'"', false);
        $this->give($own)->assertSessionHasErrors('source');
        $this->assertSame(0, ZakatPayment::query()->count());
        $this->give($own, ['source' => 'own'])->assertSessionHasNoErrors();
    }

    public function test_paper_and_excel(): void
    {
        $sheet = $this->done();
        $this->give($sheet);
        $this->get(route('panel.zakat.show', [$sheet, 'print' => 1]))->assertOk()->assertSee('ফতোয়া নয়')->assertSee('৳৫,০০০.০০')->assertSee('রহিমা খালা')->assertSee('পরীক্ষার দোকান')->assertDontSee('>zakat.', false);
        $file = $this->get(route('panel.zakat.show', [$sheet, 'export' => 'xlsx']))->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="zakat-2026-12-22.xlsx"')->getContent();
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'zk'), $file);
        $zip = new \ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);
        $this->assertStringContainsString('<v>5000.00</v>', $xml);
        $this->assertStringContainsString('<v>200000.00</v>', $xml);
        $this->assertTrue(AuditLog::query()->withoutGlobalScopes()->where('event', 'core.ledger.zakat.exported')->exists());
    }
}
