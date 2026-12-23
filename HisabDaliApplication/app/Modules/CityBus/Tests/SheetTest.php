<?php

namespace App\Modules\CityBus\Tests;

use App\Models\Voucher;
use App\Modules\CityBus\Models\BusSheet;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M40.03 The sums of a day, closing it, what does not add up, and opening it again. Added by hand (batch 26). */
class SheetTest extends TestCase
{
    use BusSetup, RefreshDatabase;

    public function test_a_day_in_one_form_goes_into_the_books_with_the_bus(): void
    {
        $sheet = $this->sheet(['sum' => '১০,০০০', 'costs' => ['toll' => ['amount' => '৫০০'], 'conductor_pay' => ['percent' => '৭.৫']], 'handed' => '৮৭৫০', 'rounds' => '৪', 'count' => '৪০০']);
        $bus = (string) $this->bus->id;

        $this->assertSame(BusSheet::CLOSED, $sheet->state);
        $this->assertSame(0, $sheet->diff_paisa);
        $this->assertSame(-1000000, $this->balance('4953', asset: $bus));
        $this->assertSame(875000, $this->balance('1010'));
        $this->assertSame(['ticket' => 1000000, 'cost' => 125000], ['ticket' => $this->money($this->bus)['income'], 'cost' => $this->money($this->bus)['cost']]);
        $this->assertSame(['BD', 1000000, 1000000, '2026-12-21'], [substr($sheet->voucher->number, 0, 2), $sheet->voucher->total_paisa, $sheet->voucher->paid_paisa, $sheet->voucher->voucher_date->toDateString()]);
        $this->assertNull($sheet->voucher->party_id);
        $this->assertBalanced();

        $this->get(route('panel.bus_sheets.show', $sheet))->assertOk()->assertSee('১০,০০০')->assertSee('মিলে গেছে');
        $this->get(route('panel.vouchers.show', $sheet->voucher))->assertOk()->assertSee(route('panel.bus_sheets.show', $sheet));
    }

    public function test_the_same_form_twice_is_one_sheet_and_one_voucher(): void
    {
        $form = $this->sheetForm();
        $this->post(route('panel.bus_sheets.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.bus_sheets.store'), $form)->assertSessionHasNoErrors();

        $this->assertSame(1, BusSheet::query()->count());
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'bus_day')->count());

        // A second one for that day, or one shift of it, is refused.
        $this->post(route('panel.bus_sheets.store'), $this->sheetForm(['shift' => 'night']))->assertSessionHasErrors('day');
    }

    public function test_less_money_is_asked_about_and_then_owed_by_the_conductor(): void
    {
        $form = $this->sheetForm(['handed' => '8500']);
        $this->post(route('panel.bus_sheets.store'), $form)->assertSessionHasErrors('diff_ok');
        $this->assertSame(0, BusSheet::query()->count());
        $page = route('panel.bus_sheets.create', ['vehicle' => $this->bus->id]);
        $this->followingRedirects()->from($page)->post(route('panel.bus_sheets.store'), $form)->assertOk()->assertSee('৩০০.০০ মিলেনি')->assertSee('name="diff_ok"', false);

        $this->followRedirects = false;
        $this->post(route('panel.bus_sheets.store'), $form + ['diff_ok' => '1'])->assertSessionHasNoErrors();
        $sheet = BusSheet::query()->firstOrFail();
        $this->assertSame(-30000, $sheet->diff_paisa);
        $this->assertSame(30000, DriverMoney::due((string) $this->business->id, (string) $this->conductor->id));
        $this->assertSame([(string) $this->conductor->id, 1000000, 970000], [(string) $sheet->voucher->party_id, $sheet->voucher->total_paisa, $sheet->voucher->paid_paisa]);
        $this->get(route('panel.bus_sheets.show', $sheet))->assertOk()->assertSee(route('panel.collections.create', ['party' => $this->conductor->id]));
        $this->assertBalanced();
    }

    public function test_what_is_short_can_be_let_off_with_a_reason(): void
    {
        $form = $this->sheetForm(['handed' => '8500', 'short_to' => 'let_off', 'diff_ok' => '1']);
        $this->post(route('panel.bus_sheets.store'), $form)->assertSessionHasErrors('diff_reason');
        $this->post(route('panel.bus_sheets.store'), $form + ['diff_reason' => 'রাস্তায় বাস নষ্ট ছিল'])->assertSessionHasNoErrors();

        $this->assertSame(30000, $this->balance('4960', asset: (string) $this->bus->id));
        $this->assertSame(0, DriverMoney::due((string) $this->business->id, (string) $this->conductor->id));
        $this->assertSame(970000, $this->money($this->bus)['income']);
        $this->assertBalanced();
    }

    public function test_more_money_is_income_or_goes_on_the_account_of_the_conductor(): void
    {
        $this->sheet(['handed' => '8900', 'diff_ok' => '1']);
        $this->assertSame(-1010000, $this->balance('4953'));

        $this->sheet(['day' => '2026-12-20', 'handed' => '8900', 'over_to' => 'conductor', 'diff_ok' => '1']);
        $this->assertSame(-2010000, $this->balance('4953'));
        $this->assertSame(-10000, DriverMoney::due((string) $this->business->id, (string) $this->conductor->id));
        $this->assertBalanced();
    }

    public function test_costs_above_the_tickets_come_from_the_cash_or_are_owed_to_the_conductor(): void
    {
        $low = ['sum' => '400', 'costs' => ['toll' => ['amount' => '1000']], 'handed' => '0'];
        $this->post(route('panel.bus_sheets.store'), $this->sheetForm($low))->assertSessionHasErrors('diff_ok');
        $sheet = $this->sheet($low + ['diff_ok' => '1']);
        $this->assertSame(-60000, $this->balance('1010'));
        $this->assertSame(-40000, $this->balance('4953'));

        $this->reopenSheet($sheet);
        $this->put(route('panel.bus_sheets.update', $sheet), ['over_to' => 'conductor', 'diff_ok' => '1'] + $this->sheetForm($low))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->balance('1010'));
        $this->assertSame(-60000, DriverMoney::due((string) $this->business->id, (string) $this->conductor->id));
        $this->assertBalanced();
    }

    public function test_a_draft_touches_no_books_and_is_closed_later(): void
    {
        $sheet = $this->sheet(['action' => 'draft', 'handed' => '']);
        $this->assertSame([BusSheet::DRAFT, null], [$sheet->state, $sheet->voucher_id]);
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'bus_day')->count());

        $this->put(route('panel.bus_sheets.update', $sheet), $this->sheetForm(['handed' => '']))->assertSessionHasErrors('handed');
        $this->put(route('panel.bus_sheets.update', $sheet), $this->sheetForm())->assertSessionHasNoErrors();
        $this->assertSame(BusSheet::CLOSED, $sheet->refresh()->state);
        // Pressed again it stays one voucher.
        $this->put(route('panel.bus_sheets.update', $sheet), $this->sheetForm())->assertSessionHasNoErrors();
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'bus_day')->count());
        // And a settled one is not taken away.
        $this->delete(route('panel.bus_sheets.destroy', $sheet))->assertSessionHasErrors('sheet');
        $this->assertTrue($sheet->exists());
    }

    public function test_opened_again_from_its_page_or_from_the_voucher(): void
    {
        $sheet = $this->sheet();
        $this->post(route('panel.bus_sheets.reopen', $sheet), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post(route('panel.bus_sheets.reopen', $sheet), ['reason' => 'টোল ভুল লেখা'])->assertSessionHasNoErrors();
        $this->assertSame([BusSheet::DRAFT, null, 0], [$sheet->refresh()->state, $sheet->voucher_id, $this->balance('4953')]);

        $this->put(route('panel.bus_sheets.update', $sheet), $this->sheetForm())->assertSessionHasNoErrors();
        $this->post(route('panel.vouchers.reverse', $sheet->refresh()->voucher), ['reason' => 'ভাউচারের পাতা থেকে'])->assertSessionHasNoErrors();
        $this->assertSame(BusSheet::DRAFT, $sheet->refresh()->state);
        $this->delete(route('panel.bus_sheets.destroy', $sheet))->assertSessionHasNoErrors();
        $this->assertSame(0, BusSheet::query()->count());
        $this->assertBalanced();
    }

    public function test_days_that_are_closed_too_old_or_still_to_come_are_refused(): void
    {
        $this->post(route('panel.bus_sheets.store'), $this->sheetForm(['day' => '2026-12-23']))->assertSessionHasErrors('day');
        $this->post(route('panel.bus_sheets.store'), $this->sheetForm(['day' => '2026-11-01']))->assertSessionHasErrors('day');

        $draft = $this->sheet(['day' => '2026-12-10', 'action' => 'draft']);
        $done = $this->sheet(['day' => '2026-12-11']);
        $this->business->forceFill(['lock_date' => '2026-12-15'])->save();
        $this->post(route('panel.bus_sheets.store'), $this->sheetForm(['day' => '2026-12-14']))->assertSessionHasErrors('day');
        $this->put(route('panel.bus_sheets.update', $draft), $this->sheetForm())->assertSessionHasErrors('day');
        $this->get(route('panel.bus_sheets.show', $draft))->assertOk()->assertDontSee('name="handed"', false);
        // A settled day of closed books stays as it is, from its page and from the voucher.
        $this->get(route('panel.bus_sheets.show', $done))->assertOk()->assertSee('খাতা বন্ধ')->assertDontSee(route('panel.bus_sheets.reopen', $done));
        $this->post(route('panel.bus_sheets.reopen', $done), ['reason' => 'হিসাবটা বদলাতে চাই'])->assertSessionHasErrors('reason');
        $this->post(route('panel.vouchers.reverse', $done->voucher), ['reason' => 'হিসাবটা বদলাতে চাই'])->assertSessionHasErrors();
        $this->assertSame(BusSheet::CLOSED, $done->refresh()->state);
    }

    public function test_the_bus_did_not_run(): void
    {
        $form = ['form' => 'stood', 'key' => '6f1b7c1e-5a86-4b8a-9d8e-0a3f4f1d2c3b', 'asset_id' => (string) $this->bus->id, 'day' => '2026-12-21', 'shift' => 'full', 'stood_reason' => 'repair', 'stood_note' => 'গিয়ার বক্স'];
        $this->post(route('panel.bus_sheets.stood'), ['stood_reason' => ''] + $form)->assertSessionHasErrors('stood_reason');
        $this->post(route('panel.bus_sheets.stood'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.bus_sheets.stood'), $form)->assertSessionHasNoErrors();
        $sheet = BusSheet::query()->sole();
        $this->assertSame([BusSheet::STOOD, null], [$sheet->state, $sheet->voucher_id]);
        $this->get(route('panel.bus_sheets.show', $sheet))->assertOk()->assertSee('গিয়ার বক্স');
        $this->get(route('panel.bus_sheets.index', ['day' => '2026-12-21']))->assertOk()->assertSee('মেরামত');
    }

    public function test_a_new_conductor_is_made_as_a_worker_and_the_driver_comes_from_the_duty(): void
    {
        $driver = $this->licensed($this->business, 'কামাল');
        $this->duty($this->bus, $driver);
        $sheet = $this->sheet(['conductor_id' => '', 'conductor_name' => 'রতন', 'conductor_mobile' => '০১৭১২৩৪৫৬৭৮']);
        $this->assertSame([(string) $driver->id, 'রতন', ['worker']], [(string) $sheet->driver_id, $sheet->conductor->name, $sheet->conductor->roles->pluck('role_key')->all()]);
        $this->get(route('panel.bus_sheets.show', $sheet))->assertOk()->assertDontSee('01712345678')->assertDontSee('1712345678');

        // Without a conductor the driver answers for the cash; without both nobody can.
        $this->sheet(['day' => '2026-12-20', 'conductor_id' => '', 'handed' => '8000', 'diff_ok' => '1']);
        $this->assertSame(80000, DriverMoney::due((string) $this->business->id, (string) $driver->party_id));
        $this->post(route('panel.bus_sheets.store'), $this->sheetForm(['day' => '2026-12-19', 'conductor_id' => '', 'driver_id' => 'none', 'handed' => '8000', 'diff_ok' => '1']))->assertSessionHasErrors('conductor_id');
    }

    public function test_the_voucher_type_refuses_what_does_not_balance(): void
    {
        $line = fn (string $side, string $code, int $paisa) => ['line_kind' => 'account', 'side' => $side, 'account_id' => $this->account($code), 'amount_paisa' => $paisa, 'asset_id' => (string) $this->bus->id];
        $this->sheet();

        $this->expectException(VoucherException::class);
        Vouchers::create($this->business, 'bus_day', ['voucher_date' => '2026-12-21', 'asset_id' => (string) $this->bus->id], [$line('debit', '1010', 5000), $line('credit', '4953', 6000)], (string) $this->user->id);
    }
}
