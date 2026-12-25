<?php

namespace App\Modules\RentTaxes\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\Home\Tests\Ids;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\Properties\Tests\RentSetup;
use App\Modules\RentTaxes\Models\RentTax;
use App\Modules\RentTaxes\Models\RentTaxPart;
use App\Modules\RentTaxes\Support\Taxes;
use App\Modules\RentTaxes\Support\TaxNews;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55.06 Holding tax and land tax of a landlord's houses. Added by hand (batch 34). */
class RentTaxesTest extends TestCase
{
    use RefreshDatabase;
    use RentSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRent();
    }

    private function cash(): string
    {
        return (string) Account::query()->where('code', '1010')->value('id');
    }

    /** @param array<int, array{0: ?string, 1: ?int}> $parts no => day, taka */
    private function tax(array $parts = [1 => ['2027-01-09', 1800], 2 => ['2027-03-31', 1800]], array $more = []): RentTax
    {
        return Taxes::add($this->rent, $more + ['house_id' => (string) $this->house->getKey(), 'kind' => 'holding', 'year' => '২০২৬-২৭', 'office' => 'গোপন পৌরসভা', 'number' => 'HN-98765', 'form_key' => (string) Str::uuid(),
            'parts' => array_map(fn (array $p) => ['due_on' => $p[0], 'paisa' => $p[1] === null ? null : $p[1] * 100], $parts)], $this->rentUserId);
    }

    private function no(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('not refused: '.$reason);
        } catch (RentException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());
        }
    }

    public function test_from_the_paper_to_paid_and_back(): void
    {
        $form = ['form_key' => (string) Str::uuid(), 'house_id' => (string) $this->house->getKey(), 'kind' => 'holding', 'year' => '২০২৬-২৭', 'office' => 'গোপন পৌরসভা', 'number' => 'HN-98765',
            'parts' => [1 => ['due_on' => '2027-01-09', 'sum' => '১,৮০০'], 2 => ['due_on' => '', 'sum' => '1800.50'], 3 => ['due_on' => '', 'sum' => ''], 4 => ['due_on' => '', 'sum' => '0']]];
        $this->post('/panel/rent_taxes', $form)->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/panel/rent_taxes', $form)->assertRedirect();
        $tax = RentTax::query()->sole();
        $this->assertSame(['2026-27', [[1, '2027-01-09', 1800_00], [2, null, 1800_50]]], [$tax->year, $tax->parts->map(fn ($p) => [$p->no, $p->due_on?->toDateString(), $p->paisa()])->all()]);
        $this->get('/panel/rent_taxes')->assertOk()->assertSee('২০২৬-২৭')->assertSee('৳১,৮০০')->assertSee(__('rent_taxes.no_day'))->assertDontSee('HN-98765');
        $this->get(route('panel.rent_taxes.show', $tax))->assertOk()->assertSee('HN-৯৮৭৬৫')->assertSee('গোপন পৌরসভা');

        $part = $tax->parts[0];
        $this->get(route('panel.rent_taxes.pay', $part))->assertOk()->assertSee('value="১৮০০"', false);
        $pay = ['form_key' => (string) Str::uuid(), 'sum' => '১৭১০', 'day' => '2026-12-24', 'account_id' => $this->cash(), 'receipt_no' => 'R-55', 'photo' => UploadedFile::fake()->image('r.jpg', 300, 300)];
        $this->post(route('panel.rent_taxes.pay.store', $part), $pay)->assertRedirect(route('panel.rent_taxes.show', $tax))->assertSessionHasNoErrors();
        $this->post(route('panel.rent_taxes.pay.store', $part), $pay)->assertSessionHasNoErrors();
        $this->post(route('panel.rent_taxes.pay.store', $part), ['form_key' => (string) Str::uuid()] + $pay)->assertSessionHasErrors('form');
        $voucher = Voucher::query()->where('voucher_type', 'expense')->sole();
        $this->assertSame([1710_00, 'R-55', (string) $this->house->getKey()], [(int) $voucher->total_paisa, $voucher->metaValue('receipt_no'), (string) $voucher->asset_id]);
        $this->assertSame(1710_00, (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.code', '5983')->where('l.asset_id', $this->house->getKey())->sum('l.debit'));
        $this->get(route('panel.rent_taxes.show', $tax))->assertOk()->assertSee('৳১,৭১০')->assertSee('R-৫৫')->assertSee(route('panel.rent_taxes.photo', $part));
        $this->get(route('panel.rent_taxes.photo', $part))->assertOk();
        $this->get(route('panel.rent_taxes.pay', $part))->assertRedirect(route('panel.rent_taxes.show', $tax));
        // It stands under the costs of the house, and is not changed there.
        $this->get('/panel/rent_costs')->assertOk()->assertSee('৳১,৭১০')->assertDontSee(route('panel.rent_costs.edit', $voucher));

        // A part that is paid stays when the rest is changed.
        $this->get(route('panel.rent_taxes.edit', $tax))->assertOk()->assertSee(__('rent_taxes.form.paid'));
        $this->put(route('panel.rent_taxes.update', $tax), ['parts' => [2 => ['due_on' => '2027-04-01', 'sum' => '1900']]] + $form)->assertSessionHasNoErrors();
        $this->assertSame([[1, 1800_00], [2, 1900_00]], $tax->fresh()->parts->map(fn ($p) => [$p->no, $p->paisa()])->all());
        $this->no('paid_remove', fn () => Taxes::remove($tax));

        // Corrected on the general page: still paid, with the picture. Then taken back.
        [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => '2026-12-24', 'asset_id' => (string) $this->house->getKey(), 'lines' => [['account_id' => (string) Account::query()->where('code', '5983')->value('id'), 'amount_paisa' => 1720_00]], 'payments' => [['account_id' => $this->cash(), 'amount_paisa' => 1720_00]]]);
        $new = Vouchers::correct($voucher, 'অঙ্ক ঠিক করা হয়েছে', $header, $lines, $this->rentUserId);
        $this->assertSame([true, (string) $new->getKey(), true], [$part->fresh()->isPaid(), (string) $part->fresh()->voucher_id, Receipts::has($new)]);
        $this->post(route('panel.rent_taxes.undo', $part), ['why' => 'nothing'])->assertSessionHasErrors('why');
        $this->post(route('panel.rent_taxes.undo', $part), ['why' => 'wrong'])->assertSessionHasNoErrors();
        $this->assertFalse($part->fresh()->isPaid());
        $this->no('not_paid', fn () => Taxes::undo($part, 'wrong', $this->rentUserId));
        $this->post(route('panel.rent_taxes.pay.store', $part), $pay)->assertSessionHasErrors('form');
        $this->post(route('panel.rent_taxes.pay.store', $part), ['form_key' => (string) Str::uuid(), 'photo' => null] + $pay)->assertSessionHasNoErrors();
        $this->assertTrue($part->fresh()->isPaid());
    }

    public function test_the_next_year_and_the_years(): void
    {
        $tax = $this->tax([1 => ['2028-02-29', 500]]);
        $this->get(route('panel.rent_taxes.create', ['from' => $tax->getKey()]))->assertOk()->assertSee(__('rent_taxes.form.copied'))->assertSee('২০২৭-২৮')->assertSee('value="2029-02-28"', false)->assertSee('HN-98765');
        $this->assertSame(['2027-28', '2099-00', '2027-2028', '1434', 'দুই বছর'], array_map(Taxes::nextYear(...), ['২০২৬-২৭', '2098-99', '2026-2027', '১৪৩৩', 'দুই বছর']));
        $this->delete(route('panel.rent_taxes.destroy', $tax))->assertRedirect(route('panel.rent_taxes.index'));
        $this->assertSame(0, RentTaxPart::query()->count());
    }

    public function test_refusals(): void
    {
        $this->no('parts', fn () => $this->tax([]));
        $this->no('house', fn () => $this->tax(more: ['house_id' => (string) $this->unit['A1']->getKey()]));
        $tax = $this->tax();
        $this->no('account', fn () => Taxes::pay($tax->parts[0], ['paisa' => 100, 'day' => '2026-12-24', 'account_id' => (string) Str::uuid(), 'form_key' => (string) Str::uuid()], $this->rentUserId));
        $this->post('/panel/rent_taxes', ['form_key' => (string) Str::uuid(), 'kind' => 'income', 'parts' => [1 => ['due_on' => 'soon', 'sum' => 'অনেক'], 9 => ['sum' => '1']]])->assertSessionHasErrors(['house_id', 'kind', 'year', 'parts', 'parts.1.due_on', 'parts.1.sum']);
        $this->post('/panel/rent_taxes', ['form_key' => (string) Str::uuid(), 'house_id' => (string) $this->house->getKey(), 'kind' => 'land', 'year' => '১৪৩৩'])->assertSessionHasErrors('parts');
        $this->post(route('panel.rent_taxes.pay.store', $tax->parts[0]), ['form_key' => (string) Str::uuid(), 'sum' => '0', 'day' => '2026-12-26'])->assertSessionHasErrors(['sum', 'day', 'account_id']);
    }

    public function test_notices_before_and_after_the_day_each_once(): void
    {
        $tax = $this->tax([1 => ['2027-01-20', 1800], 2 => ['2027-03-31', null]]);
        $rows = fn () => DB::table('notifications')->where('type', 'rent.tax')->where('channel', 'in_app')->get();
        $on = function (string $day) {
            Carbon::setTestNow(Carbon::parse($day.' 09:20', 'Asia/Dhaka')->utc());

            return TaxNews::run();
        };
        $this->assertSame([0, 0, 1, 0, 0, 1, 0, 0, 1, 0], array_map($on, ['2026-12-25', '2027-01-04', '2027-01-05', '2027-01-05', '2027-01-16', '2027-01-17', '2027-01-18', '2027-01-20', '2027-01-21', '2027-01-22']));
        $this->assertCount(3, $rows());
        $all = Ids::without(json_encode($rows(), JSON_UNESCAPED_UNICODE));
        foreach (['1800', '১,৮০০', 'শাপলা', 'গোপন', '98765'] as $word) {
            $this->assertStringNotContainsString($word, $all);
        }
        // Another day: from the beginning; paid or switched off: nothing.
        Taxes::update($tax, ['house_id' => (string) $this->house->getKey(), 'kind' => 'holding', 'year' => '2026-27', 'parts' => [1 => ['due_on' => '2027-01-25', 'paisa' => 1800_00], 2 => ['due_on' => '2027-03-31', 'paisa' => null]]]);
        $this->post('/panel/rent_taxes/remind', ['on' => '0'])->assertRedirect();
        $this->assertSame(0, $on('2027-01-22'));
        $this->post('/panel/rent_taxes/remind', ['on' => '1'])->assertRedirect();
        $this->assertTrue(RentSettings::of($this->rent->fresh())['tax_remind']);
        $this->assertSame(1, $on('2027-01-22'));
        Taxes::pay($tax->fresh()->parts[0], ['paisa' => 1800_00, 'day' => '2027-01-22', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()], $this->rentUserId);
        $this->assertSame(0, $on('2027-01-26'));
    }

    public function test_what_is_private_stays_so(): void
    {
        $tax = $this->tax();
        Taxes::pay($tax->parts[0], ['paisa' => 1800_00, 'day' => '2026-12-24', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()], $this->rentUserId);
        $all = Ids::without(json_encode([DB::table('rent_taxes')->get(), DB::table('rent_tax_parts')->get(), DB::table('audit_logs')->where('event', 'like', 'home.rent.tax%')->get()], JSON_UNESCAPED_UNICODE));

        foreach (['গোপন', '98765', '1800', '180000'] as $word) {
            $this->assertStringNotContainsString($word, $all);
        }

        $this->asRentStaff(['home.rent.tax.view']);
        $this->get('/panel/rent_taxes')->assertOk()->assertDontSee(route('panel.rent_taxes.create'));
        $this->get(route('panel.rent_taxes.show', $tax))->assertOk()->assertDontSee(route('panel.rent_taxes.edit', $tax));
        $this->get('/panel/rent_taxes/create')->assertForbidden();
        $this->post(route('panel.rent_taxes.undo', $tax->parts[0]), ['why' => 'wrong'])->assertForbidden();
        $this->post('/panel/rent_taxes/remind', ['on' => '0'])->assertForbidden();
        $this->signInOwner('landlord');
        foreach ([route('panel.rent_taxes.show', $tax), route('panel.rent_taxes.edit', $tax), route('panel.rent_taxes.pay', $tax->parts[1]), route('panel.rent_taxes.photo', $tax->parts[0])] as $url) {
            $this->get($url)->assertNotFound();
        }

        Taxes::forget($this->rentUserId);
        $this->assertNotNull($tax->fresh()->data, 'the business is still open');
        $this->rent->forceFill(['status' => 'closed'])->save();
        Taxes::forget($this->rentUserId);
        $this->assertSame([null, null], [DB::table('rent_taxes')->value('data_enc'), DB::table('rent_tax_parts')->where('no', 1)->value('data_enc')]);
    }

    public function test_every_page_in_english_and_empty(): void
    {
        $tax = $this->tax();
        $this->withSession(['locale' => 'en']);

        foreach (['/panel/rent_taxes', '/panel/rent_taxes/create', '/panel/rent_taxes/print', route('panel.rent_taxes.show', $tax), route('panel.rent_taxes.edit', $tax), route('panel.rent_taxes.pay', $tax->parts[0])] as $url) {
            $this->assertDoesNotMatchRegularExpression('/\b(rent_taxes|rent_repairs|rent_costs|rent_houses)\.[a-z_]+/', strip_tags((string) $this->get($url)->assertOk()->getContent()), $url);
        }

        $this->assertStringContainsString('spreadsheet', (string) $this->get('/panel/rent_taxes/print?export=xlsx')->assertOk()->headers->get('content-type'));
        $keys = fn (string $l) => array_keys(Arr::dot(require app_path("Modules/RentTaxes/lang/$l/rent_taxes.php")));
        $this->assertSame($keys('bn'), $keys('en'));
        $this->signInOwner('landlord');
        $this->get('/panel/rent_taxes')->assertOk();
        $this->get('/panel/rent_taxes/print')->assertOk();
        $this->get('/panel/rent_taxes/create')->assertRedirect('/panel/rent_houses/create');
    }
}
