<?php

namespace App\Modules\CityBus\Tests;

use App\Models\Voucher;
use App\Modules\CityBus\Models\BusShare;
use App\Modules\CityBus\Models\BusTerms;
use App\Modules\CityBus\Support\BusException;
use App\Modules\CityBus\Support\OwnerMoney;
use App\Modules\CityBus\Support\Sharing;
use App\Modules\CityBus\Support\SheetMath;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M40.03 Whose a bus is, its income shared, a loss carried over, later entries, money to an owner, and taking it all back. Added by hand (batch 26). */
class SharingTest extends TestCase
{
    use BusSetup, RefreshDatabase;

    private function owner1(): Party
    {
        return Party::query()->where('name', 'হাসান')->firstOrFail();
    }

    private function owed(string $name = 'হাসান'): int
    {
        $id = (string) Party::query()->where('name', $name)->value('id');

        return OwnerMoney::owed((string) $this->business->id, [$id])[$id];
    }

    /** @param callable(): mixed $do */
    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
        } catch (BusException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());

            return;
        }

        $this->fail('not refused: '.$reason);
    }

    public function test_a_sum_is_split_to_the_last_paisa(): void
    {
        $this->assertSame([3334, 3333, 3333], SheetMath::split(10000, [3334, 3333, 3333]));
        $this->assertSame([34, 33, 33], SheetMath::split(100, [3334, 3333, 3333]));
        $this->assertSame([0, 51, 50], SheetMath::split(101, [0, 5000, 5000]));
        $this->assertSame([0, 0], SheetMath::split(0, [5000, 5000]));
    }

    public function test_owners_are_written_on_the_page_and_a_change_is_a_new_row(): void
    {
        $url = route('panel.bus_owners.terms.save', $this->bus);
        $form = ['form' => 'terms', 'from_on' => '2026-12-01', 'fee_kind' => 'percent', 'fee_percent' => '৫', 'owners' => [['name' => 'হাসান', 'mobile' => '০১৮১২৩৪৫৬৭৮', 'percent' => '৩৩.৩৩'], ['name' => 'মিনা', 'percent' => '25'], ['name' => '', 'percent' => '']]];
        $this->post($url, ['owners' => [['name' => 'হাসান', 'percent' => '80'], ['name' => 'মিনা', 'percent' => '25']]] + $form)->assertSessionHasErrors('owners');
        $this->post($url, ['owners' => [['name' => '', 'percent' => '80']]] + $form)->assertSessionHasErrors('owners.0.name');
        $this->assertSame(0, BusTerms::query()->count());
        $this->post($url, $form)->assertSessionHasNoErrors();
        $terms = BusTerms::query()->with('owners.party')->sole();
        $this->assertSame([[null, 4167], ['হাসান', 3333], ['মিনা', 2500]], $terms->owners->map(fn ($o) => [$o->party?->name, $o->percent_bp])->all());
        $this->assertSame(['percent', 500], [$terms->fee_kind, $terms->fee_bp]);
        $this->post($url, $form)->assertSessionHasErrors('from_on');
        $this->post($url, ['from_on' => '2026-12-20'] + $form)->assertSessionHasNoErrors();
        $this->assertSame(2, BusTerms::query()->count());
        $this->get(route('panel.bus_owners.terms', $this->bus))->assertOk()->assertSee('৪১.৬৭%')->assertDontSee('1812345678');
        $this->delete(route('panel.bus_owners.terms.destroy', BusTerms::query()->where('from_on', '2026-12-20')->first()))->assertSessionHasNoErrors();
        $this->assertSame(1, BusTerms::query()->count());
    }

    public function test_income_less_every_cost_of_the_bus_is_shared_and_paid(): void
    {
        $this->terms(['হাসান' => 4000]);
        $this->dayOf('2026-12-05', 10000, 2000);
        $this->dayOf('2026-12-06', 8000, 1000);
        $this->spend('5160', 300000, '2026-12-07', $this->bus, 'ব্রেক মেরামত');

        $page = $this->get(route('panel.bus_shares.preview', [$this->bus, 'from' => '2026-12-01', 'to' => '2026-12-20']))->assertOk()->assertSee('১২,০০০')->assertSee('৪,৮০০')->assertSee('name="seen"', false);
        $this->assertSame(0, BusShare::query()->count());
        $form = ['key' => (string) Str::uuid(), 'from' => '2026-12-01', 'to' => '2026-12-20', 'seen' => '1200000', 'wear' => '0', 'day' => '2026-12-20'];
        $this->post(route('panel.bus_shares.store', $this->bus), ['seen' => '1'] + $form)->assertSessionHasErrors('share');
        $this->post(route('panel.bus_shares.store', $this->bus), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.bus_shares.store', $this->bus), $form)->assertSessionHasNoErrors(); // twice
        $share = BusShare::query()->sole();
        $this->assertSame([1800000, 600000, 1200000, 2], [$share->income_paisa, $share->cost_paisa, $share->result_paisa, $share->days_run]);
        $this->assertSame([480000, 480000, -480000], [$this->owed(), $this->balance('5985'), $this->balance('2150')]);
        // The bus itself earned and cost what it did.
        $this->assertSame([1800000, 600000], [($m = $this->money($this->bus))['income'], $m['cost']]);
        $this->assertBalanced();
        $this->get(route('panel.bus_shares.show', $share))->assertOk()->assertSee('হাসান')->assertSee('৪,৮০০');
        $this->get(route('panel.vouchers.show', $share->voucher))->assertOk()->assertSee(route('panel.bus_shares.show', $share));

        // Money in parts, never more than is owed.
        $pay = fn (string $amount, ?string $key = null) => $this->post(route('panel.bus_owners.pay', $this->owner1()), ['form' => 'pay', 'key' => $key ?? (string) Str::uuid(), 'amount' => $amount, 'account_id' => $this->account('1010'), 'day' => '2026-12-22']);
        $pay('৪,৮০১')->assertSessionHasErrors('amount');
        $pay('৩০০০', $key = (string) Str::uuid())->assertSessionHasNoErrors();
        $pay('৩০০০', $key)->assertSessionHasNoErrors();
        $this->assertSame(180000, $this->owed());
        $this->get(route('panel.bus_owners.show', $this->owner1()))->assertOk()->assertSee('৩,০০০')->assertSee('১,৮০০');

        // The sharing stands while its money is out; then all can go back.
        $this->post(route('panel.bus_shares.undo', $share), ['reason' => 'হিসাবে ভুল হয়েছে'])->assertSessionHasErrors('reason');
        $this->post(route('panel.vouchers.reverse', $share->voucher), ['reason' => 'হিসাবে ভুল হয়েছে'])->assertSessionHasErrors();
        $this->assertTrue($share->refresh()->stands());
        $this->post(route('panel.bus_owners.pay.back', [$this->owner1(), Voucher::query()->where('voucher_type', 'bus_owner_pay')->sole()]), ['reason' => 'ভুল মানুষকে দেওয়া'])->assertSessionHasNoErrors();
        $this->assertSame(480000, $this->owed());
        $this->post(route('panel.bus_shares.undo', $share), ['reason' => 'হিসাবে ভুল হয়েছে'])->assertSessionHasNoErrors();
        $this->assertFalse($share->refresh()->stands());
        $this->assertSame([0, 0], [$this->owed(), $this->balance('5985')]);
        $this->assertBalanced();
        $this->shareOut('2026-12-01', '2026-12-20');
        $this->assertSame(480000, $this->owed());
    }

    public function test_a_shared_day_cannot_be_opened_and_a_draft_day_stops_the_sharing(): void
    {
        $this->terms(['হাসান' => 5000]);
        $sheet = $this->dayOf('2026-12-05', 1000);
        $draft = $this->sheet(['day' => '2026-12-06', 'action' => 'draft']);
        $this->refused('open_days', fn () => $this->shareOut('2026-12-01', '2026-12-10'));
        $this->delete(route('panel.bus_sheets.destroy', $draft))->assertSessionHasNoErrors();
        $this->shareOut('2026-12-01', '2026-12-10');

        $this->post(route('panel.bus_sheets.reopen', $sheet), ['reason' => 'হিসাবটা বদলাতে চাই'])->assertSessionHasErrors('reason');
        $this->post(route('panel.vouchers.reverse', $sheet->voucher), ['reason' => 'হিসাবটা বদলাতে চাই'])->assertSessionHasErrors();
        $this->post(route('panel.bus_sheets.store'), $this->sheetForm(['day' => '2026-12-07']))->assertSessionHasErrors('day');
        $this->get(route('panel.bus_sheets.show', $sheet))->assertOk()->assertSee('ভাগ হয়ে গেছে');
        $this->refused('overlap', fn () => $this->shareOut('2026-12-10', '2026-12-15'));
        $this->refused('from_shared', fn () => $this->terms(['হাসান' => 1000], '2026-12-10'));
        $this->delete(route('panel.bus_owners.terms.destroy', BusTerms::query()->first()))->assertSessionHasErrors('terms');
        // Another bus and later days are free.
        $this->dayOf('2026-12-11', 500);
    }

    public function test_a_loss_is_carried_over_and_nothing_is_posted(): void
    {
        $this->terms(['হাসান' => 5000]);
        $this->dayOf('2026-12-05', 1000);
        $this->spend('5160', 500000, '2026-12-06', $this->bus);
        $loss = $this->shareOut('2026-12-01', '2026-12-10');
        $this->assertSame([-400000, null, 0], [$loss->result_paisa, $loss->voucher_id, $this->owed()]);
        $this->get(route('panel.bus_shares.show', $loss))->assertOk()->assertSee('খাতায় কিছু ওঠেনি');

        $this->dayOf('2026-12-12', 10000);
        $next = $this->shareOut('2026-12-11', '2026-12-20');
        $this->assertSame([-400000, 600000, 300000], [$next->carried_paisa, $next->result_paisa, $this->owed()]);
        // Only the last one goes back, and one without a voucher too.
        $this->refused('not_last', fn () => Sharing::undo($loss, 'ভুল', (string) $this->user->id));
        Sharing::undo($next, 'হিসাবে ভুল হয়েছে', (string) $this->user->id);
        Sharing::undo($loss, 'হিসাবে ভুল হয়েছে', (string) $this->user->id);
        $this->assertSame([0, 0], [BusShare::query()->standing()->count(), $this->owed()]);
        // With the books closed over the last day, the page offers the first open one.
        $this->business->forceFill(['lock_date' => '2026-12-15'])->save();
        $this->get(route('panel.bus_shares.preview', [$this->bus, 'from' => '2026-12-01', 'to' => '2026-12-12']))->assertOk()->assertSee('name="day" value="2026-12-16"', false);
    }

    public function test_what_is_written_later_into_shared_days_counts_the_next_time_once(): void
    {
        $this->terms(['হাসান' => 5000]);
        $this->dayOf('2026-12-05', 1000);
        $this->shareOut('2026-12-01', '2026-12-10');
        $late = $this->spend('5160', 30000, '2026-12-08', $this->bus);

        $this->dayOf('2026-12-12', 1000);
        $second = $this->shareOut('2026-12-11', '2026-12-14');
        $this->assertSame([-30000, 70000], [$second->late_paisa, $second->result_paisa]);
        $this->dayOf('2026-12-15', 1000);
        $this->assertSame(0, Sharing::work($this->business, $this->bus, '2026-12-15', '2026-12-20')['late']);
        // The late cost is taken back: it comes again, the other way.
        Vouchers::reverse($late, 'ভুল করে লেখা খরচ', (string) $this->user->id);
        $this->assertSame(30000, Sharing::work($this->business, $this->bus, '2026-12-15', '2026-12-20')['late']);
        $third = $this->shareOut('2026-12-15', '2026-12-20');
        $this->assertSame([30000, 130000], [$third->late_paisa, $third->result_paisa]);
        $this->assertSame(0, Sharing::work($this->business, $this->bus, '2026-12-21', '2026-12-21')['late']);
    }

    public function test_the_fee_other_income_and_a_change_of_shares_inside_the_time(): void
    {
        $this->terms(['হাসান' => 5000], more: ['fee_kind' => 'day', 'fee_paisa' => 10000]);
        $this->dayOf('2026-12-05', 1000);
        $this->dayOf('2026-12-06', 1000);
        CategoryVouchers::record($this->business, 'income', ['voucher_date' => '2026-12-07', 'asset_id' => (string) $this->bus->id, 'lines' => [['account_id' => $this->account('4090'), 'amount_paisa' => 50000]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 50000]]], (string) $this->user->id);

        $w = Sharing::work($this->business, $this->bus, '2026-12-01', '2026-12-10');
        $this->assertSame([200000, 20000, 180000], [$w['income'], $w['fee'], $w['result']]);
        $key = collect($w['lines'])->firstWhere('choice', true)['key'];
        $this->get(route('panel.bus_shares.preview', [$this->bus, 'from' => '2026-12-01', 'to' => '2026-12-10', 'chosen' => 1, 'other' => [$key]]))->assertOk()->assertSee('২,৩০০');
        $share = $this->shareOut('2026-12-01', '2026-12-10', [$key]);
        $this->assertSame([250000, 230000, 115000], [$share->income_paisa, $share->result_paisa, $this->owed()]);
        // The choice stays for the next time.
        $this->assertSame([$key], Sharing::work($this->business, $this->bus, '2026-12-11', '2026-12-12')['other']);

        $this->terms(['হাসান' => 2500, 'মিনা' => 2500], '2026-12-15', ['fee_kind' => 'percent', 'fee_bp' => 1000]);
        $this->refused('terms_change', fn () => Sharing::work($this->business, $this->bus, '2026-12-11', '2026-12-18'));
        $this->assertSame(['2026-12-11', '2026-12-14'], Sharing::next((string) $this->bus->id));
        $this->dayOf('2026-12-16', 1000);
        $w = Sharing::work($this->business, $this->bus, '2026-12-15', '2026-12-20', []);
        $this->assertSame([10000, 90000, [45000, 22500, 22500]], [$w['fee'], $w['result'], array_column($w['parts'], 'paisa')]);
        $this->refused('no_terms', fn () => Sharing::work($this->business, $this->cng, '2026-12-01', '2026-12-10'));
        $this->refused('future', fn () => Sharing::work($this->business, $this->bus, '2026-12-15', '2026-12-31'));
    }

    public function test_loss_in_value_counts_only_when_ticked(): void
    {
        $this->terms(['হাসান' => 5000]);
        $this->dayOf('2026-12-05', 1000);
        SystemAccounts::ensure($this->business, '5970');
        Posting::post($this->business, '2026-12-06', [['account' => '5970', 'debit' => 40000, 'asset_id' => (string) $this->bus->id], ['account' => '3010', 'credit' => 40000]], $this->bus, userId: (string) $this->user->id);
        $this->assertSame(100000, Sharing::work($this->business, $this->bus, '2026-12-01', '2026-12-10')['result']);
        $this->assertSame(60000, Sharing::work($this->business, $this->bus, '2026-12-01', '2026-12-10', null, true)['result']);
    }

    public function test_the_statement_on_paper_and_as_a_file(): void
    {
        $this->terms(['হাসান' => 5000]);
        $this->dayOf('2026-12-05', 1000);
        $this->shareOut('2026-12-01', '2026-12-10');
        OwnerMoney::pay($this->business, $this->owner1(), ['amount' => 20000, 'account_id' => $this->account('1010'), 'day' => '2026-12-12', 'note' => null, 'key' => (string) Str::uuid()], (string) $this->user->id);
        $book = OwnerMoney::statement($this->business, $this->owner1(), '2026-12-11', '2026-12-31');
        $this->assertSame([50000, 0, 20000, 30000], [$book['opening'], $book['got'], $book['paid'], $book['closing']]);

        $this->get(route('panel.bus_owners.show', [$this->owner1(), 'print' => 'a4']))->assertOk()->assertSee('হাসান')->assertSee('৩০০');
        $this->get(route('panel.bus_owners.show', [$this->owner1(), 'export' => 'csv']))->assertOk();
        $this->get(route('panel.bus_owners.show', $this->conductor))->assertNotFound();
        $this->post(route('panel.bus_owners.pay', $this->conductor), ['key' => (string) Str::uuid(), 'amount' => '10', 'account_id' => $this->account('1010'), 'day' => '2026-12-22'])->assertSessionHasErrors('amount');
    }
}
