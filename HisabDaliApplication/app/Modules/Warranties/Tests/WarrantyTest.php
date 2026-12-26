<?php

namespace App\Modules\Warranties\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Serials\Support\SerialBook;
use App\Modules\Serials\Support\Serials;
use App\Modules\Serials\Tests\PhoneSetup;
use App\Modules\Stock\Support\StockService;
use App\Modules\Warranties\Models\ServiceCenter;
use App\Modules\Warranties\Models\Warranty;
use App\Modules\Warranties\Models\WarrantyClaim;
use App\Modules\Warranties\Support\ClaimNews;
use App\Modules\Warranties\Support\Claims;
use App\Modules\Warranties\Support\Warranties;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M63.02 Warranties made by the sale, and the work with them. Added by hand (batch 38). */
class WarrantyTest extends TestCase
{
    use PhoneSetup;
    use RefreshDatabase;

    private function center(string $brand = 'নমুনা', string $name = 'নমুনা সেন্টার'): ServiceCenter
    {
        $c = (new ServiceCenter)->forceFill(['business_id' => $this->business->id, 'brand' => $brand, 'name' => $name, 'place' => 'নমুনা রোড', 'created_by' => $this->user->id]);
        $c->save();

        return $c;
    }

    public function test_the_last_day_stays_inside_the_month(): void
    {
        $this->assertSame('2027-02-28', Warranties::lastDay('2026-08-31', 6));
        $this->assertSame('2027-12-20', Warranties::lastDay('2026-12-20', 12));
        $this->assertSame('2028-02-28', Warranties::lastDay('2027-02-28', 12));
        $this->assertSame('2026-04-30', Warranties::lastDay('2026-03-31', 1));
    }

    public function test_a_sale_makes_the_warranty_and_a_return_ends_it(): void
    {
        $good = $this->phone(good: ['warranty_months' => 6, 'replace_days' => 7, 'warranty_words' => 'পানিতে পড়া']);
        $units = $this->numbers($good, $this->buy($good, 3), 1, 3);
        $sale = $this->sell($good, 2, [(string) $units[0]->id, (string) $units[1]->id], $this->customer());
        $rows = Warranty::query()->orderBy('created_at')->get();
        $this->assertSame([['2026-12-20', '2027-06-20', '2026-12-27', 'company', 'active']], $rows->map(fn ($w) => [$w->starts_on->toDateString(), $w->ends_on->toDateString(), $w->replace_until->toDateString(), $w->given_by, $w->state])->unique()->values()->all());
        $this->assertSame((string) $sale->id, (string) Warranties::now($this->business, $units[0]->number)?->voucher_id);
        $this->assertNull(Warranties::now($this->business, $units[2]->number));

        // Later terms do not touch what was sold.
        $this->put(route('panel.phone_goods.update', $good->item_id), ['kind' => 'phone', 'number_kind' => 'imei', 'warranty_by' => 'shop', 'warranty_months' => '1'])->assertSessionHasNoErrors();
        $line = (string) $sale->lines->firstWhere('line_kind', 'item')->id;
        $back = SalesService::createReturn($this->business, $sale, ['voucher_date' => '2026-12-22', 'return_reason' => 'পছন্দ হয়নি তাই ফেরত', 'lines' => [$line => ['qty' => '1', 'serials' => [(string) $units[0]->id]]], 'refunds' => [['account_id' => $this->cash(), 'amount' => '12000']]], (string) $this->user->id);
        $this->assertNull(Warranties::now($this->business, $units[0]->number));
        $this->assertSame('2027-06-20', Warranties::now($this->business, $units[1]->number)?->ends_on->toDateString());
        \App\Modules\Vouchers\Support\Vouchers::reverse($back, 'ফেরতটা ভুল করে লেখা', (string) $this->user->id);
        $this->assertNotNull(Warranties::now($this->business, $units[0]->number));
        SalesService::reverseSale($sale, 'ক্রেতা নেননি, ভুল বিল', (string) $this->user->id);
        $this->assertSame(2, Warranty::query()->where('state', 'void')->count());
        // The day after the last one.
        $this->sell($good, 1, [(string) $units[2]->id], day: '2026-12-26');
        $this->assertNotNull(Warranties::now($this->business, $units[2]->number));
        $this->clockAt('2027-01-26 12:00');
        $this->assertNotNull(Warranties::now($this->business, $units[2]->number));
        $this->clockAt('2027-01-27 12:00');
        $this->assertNull(Warranties::now($this->business, $units[2]->number));
    }

    public function test_goods_without_a_number_and_numbers_that_come_later(): void
    {
        $charger = $this->phone('নমুনা চার্জার', ['kind' => 'accessory', 'number_kind' => 'none', 'warranty_by' => 'shop', 'warranty_months' => null, 'replace_days' => 7], '180', '300');
        $this->buy($charger, 5, rate: '180');
        $sale = $this->sell($charger, 3, rate: '300');
        $w = Warranty::query()->firstOrFail();
        $this->assertSame([3.0, 0.0, '2026-12-27'], [$w->qty, $w->qty_back, $w->ends_on->toDateString()]);
        $line = (string) $sale->lines->firstWhere('line_kind', 'item')->id;
        $give = fn (string $qty) => SalesService::createReturn($this->business, $sale, ['voucher_date' => '2026-12-22', 'return_reason' => 'নষ্ট তাই ফেরত', 'lines' => [$line => ['qty' => $qty]], 'refunds' => [['account_id' => $this->cash(), 'amount' => (string) (300 * (int) $qty)]]], (string) $this->user->id);
        $give('1');
        $this->assertSame(['active', 1.0], [$w->refresh()->state, $w->qty_back]);
        $give('2');
        $this->assertSame('void', $w->refresh()->state);

        $good = $this->phone();
        $this->numbers($good, $this->buy($good, 2), 1, 2);
        $late = $this->sell($good, 2, origin: 'pos', channel: Posting::SYNC);
        $this->assertSame([2.0], Warranty::query()->where('voucher_id', $late->id)->get()->pluck('qty')->all());
        SerialBook::tie($this->business, $late, $late->lines()->where('line_kind', 'item')->first(), [['number' => self::imei(1)]], (string) $this->user->id);
        $this->assertEqualsCanonicalizing([1.0, 1.0], Warranty::query()->where('voucher_id', $late->id)->get()->pluck('qty')->all());
        SerialBook::tie($this->business, $late, $late->lines()->where('line_kind', 'item')->first(), [['number' => self::imei(2)]], (string) $this->user->id);
        $this->assertSame(0, Warranty::query()->where('voucher_id', $late->id)->whereNull('serial_unit_id')->count());
        $this->assertNotNull(Warranties::now($this->business, self::imei(2)));
    }

    public function test_the_card_and_a_change_with_a_word(): void
    {
        $center = $this->center();
        $good = $this->phone(good: ['service_center_id' => (string) $center->id, 'warranty_words' => 'পানিতে পড়া']);
        [$unit] = $this->numbers($good, $this->buy($good, 1), 1, 1)->all();
        $sale = $this->sell($good, 1, [(string) $unit->id], $this->customer());
        $w = Warranty::query()->firstOrFail();

        foreach ([route('panel.warranties.card', $w), route('panel.warranties.card', [$w, 'paper' => 'thermal80']), route('panel.warranties.cards', $sale)] as $url) {
            $page = $this->clean($this->get($url))->assertSee($unit->number)->assertSee('২০-১২-২০২৭')->assertSee('পানিতে পড়া')->assertSee('নমুনা সেন্টার')->assertDontSee('রহিম মিয়া');
            $this->assertStringNotContainsString('1711223344', (string) $page->getContent());
        }

        $this->clean($this->get(route('panel.sales.show', $sale)))->assertSee(route('panel.warranties.cards', $sale));
        $this->clean($this->get(route('panel.warranties.show', $w)))->assertSee('নমুনা রোড');
        $form = ['given_by' => 'shop', 'ends_on' => '2027-03-01', 'words' => ''];
        $this->put(route('panel.warranties.update', $w), $form)->assertSessionHasErrors('note');
        $this->put(route('panel.warranties.update', $w), ['ends_on' => '2026-12-01', 'note' => 'কোম্পানি বলেছে'] + $form)->assertSessionHasErrors('ends_on');
        $this->put(route('panel.warranties.update', $w), ['note' => 'কোম্পানি বলেছে'] + $form)->assertSessionHasNoErrors();
        $this->assertSame(['shop', '2027-03-01'], [$w->refresh()->given_by, $w->ends_on->toDateString()]);

        foreach ([$unit->number, $sale->number, 'রহিম'] as $words) {
            $this->clean($this->get(route('panel.warranties.index', ['q' => $words])))->assertSee(route('panel.warranties.show', $w));
        }

        $this->clean($this->get(route('panel.warranties.index', ['q' => 'কেউ না'])))->assertDontSee(route('panel.warranties.show', $w));
        $this->get(route('panel.warranties.index', ['export' => 'csv']))->assertOk();
        // A centre that is used stays.
        $this->delete(route('panel.service_centers.destroy', $center))->assertSessionHas('error');
        $this->assertSame(1, ServiceCenter::query()->count());
    }

    public function test_a_thing_goes_to_the_centre_and_comes_back_with_a_new_number(): void
    {
        $center = $this->center();
        $good = $this->phone(good: ['service_center_id' => (string) $center->id]);
        [$unit] = $this->numbers($good, $this->buy($good, 1), 1, 1)->all();
        $sale = $this->sell($good, 1, [(string) $unit->id], $this->customer());
        $vouchers = Voucher::query()->count();
        $this->clean($this->get(route('panel.warranty_claims.create', ['number' => $unit->number])))->assertSee('নমুনা ফোন এ১');
        $form = ['form_key' => (string) Str::uuid(), 'warranty_id' => (string) Warranty::query()->value('id'), 'fault' => 'চার্জ হয় না', 'has_slip' => '1', 'came_on' => '2026-12-22'];
        $this->post(route('panel.warranty_claims.store'), ['fault' => ''] + $form)->assertSessionHasErrors('fault');
        // The same form twice is one job; a second job for the piece waits.
        $this->post(route('panel.warranty_claims.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.warranty_claims.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.warranty_claims.store'), ['form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('form');
        $claim = WarrantyClaim::query()->sole();
        $this->assertSame([1, 'here', 'নমুনা', (string) $sale->party_id], [$claim->no, $claim->state, $claim->brand, (string) $claim->party_id]);
        $this->clean($this->get(route('panel.warranty_claims.show', $claim)))->assertSee('রহিম মিয়া');
        $this->post(route('panel.warranty_claims.send', $claim), ['day' => '2026-12-21', 'service_center_id' => (string) $center->id])->assertSessionHasErrors('day');
        $this->post(route('panel.warranty_claims.send', $claim), ['day' => '2026-12-23', 'service_center_id' => (string) $center->id, 'job_no' => 'J-7'])->assertSessionHasNoErrors();
        $this->post(route('panel.warranty_claims.hand', $claim), ['day' => '2026-12-26'])->assertSessionHasErrors('form');

        // Late after the shop's days: one notice a day, without a name.
        $this->assertSame(0, ClaimNews::run('2027-01-06'));
        $this->assertSame(1, ClaimNews::run('2027-01-07'));
        $this->assertSame(0, ClaimNews::run('2027-01-07'));
        $told = Notification::query()->where('type', ClaimNews::TYPE)->get()->toJson(JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('রহিম', $told);
        $this->assertStringNotContainsString($unit->number, $told);

        $this->clockAt('2027-01-10 12:00');
        $this->clean($this->get(route('panel.warranty_claims.index', ['state' => 'late'])))->assertSee('নমুনা ফোন এ১');
        $back = ['day' => '2027-01-10', 'result' => 'replaced'];
        $this->post(route('panel.warranty_claims.back', $claim), $back)->assertSessionHasErrors('new_number');
        $this->post(route('panel.warranty_claims.back', $claim), $back + ['new_number' => $unit->number])->assertSessionHasErrors('new_number');
        $this->post(route('panel.warranty_claims.back', $claim), $back + ['new_number' => '123'])->assertSessionHasErrors('new_number');
        $this->post(route('panel.warranty_claims.back', $claim), $back + ['new_number' => self::imei(90)])->assertSessionHasNoErrors();
        $this->assertSame(self::imei(90), $unit->refresh()->number);
        $this->assertSame((string) $unit->id, (string) Serials::find($this->business, self::imei(90))->id);
        $this->assertSame('2027-12-20', Warranties::now($this->business, self::imei(90))?->ends_on->toDateString());
        $this->clean($this->get(route('panel.serials.show', $unit)))->assertSee(self::imei(1));
        // The memo of that day keeps the number of that day; the old one finds the warranty too.
        $this->clean($this->get(route('panel.sales.show', $sale)))->assertSee(self::imei(1));
        $this->clean($this->get(route('panel.warranties.index', ['q' => self::imei(1)])))->assertSee(self::imei(90));
        $this->post(route('panel.warranty_claims.undo', $claim))->assertSessionHasErrors('form');
        $this->post(route('panel.warranty_claims.hand', $claim), ['day' => '2027-01-10'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.warranty_claims.show', $claim)));
        // Never in the stock or the books.
        $this->assertSame($vouchers, Voucher::query()->count());
        $this->assertSame(0, StockService::onHand((string) $good->item_id));
        $this->assertStringNotContainsString('চার্জ হয় না', AuditLog::query()->where('event', 'like', '%warranty_claim%')->get()->toJson(JSON_UNESCAPED_UNICODE));

        foreach (['brand', 'center', 'result'] as $by) {
            $this->clean($this->get(route('panel.warranty_claims.report', ['by' => $by, 'period' => 'custom', 'from' => '2026-12-01', 'to' => '2027-01-31'])));
        }

        $this->get(route('panel.warranty_claims.report', ['export' => 'csv', 'period' => 'custom', 'from' => '2026-12-01', 'to' => '2027-01-31']))->assertOk();
    }

    public function test_a_thing_the_shop_does_not_know_and_steps_back(): void
    {
        $open = fn (array $more) => $this->post(route('panel.warranty_claims.store'), $more + ['form_key' => (string) Str::uuid(), 'fault' => 'শব্দ হয়', 'came_on' => '2026-12-26']);
        $open([])->assertSessionHasErrors('thing');
        $open(['thing' => 'ফ্যান', 'name' => 'করিম', 'mobile' => '০১৭৯৯৮৮৭৭৬৬'])->assertSessionHasNoErrors();
        $claim = WarrantyClaim::query()->with('party')->sole();
        $this->assertSame(['ফ্যান', 'করিম', null], [$claim->thing, $claim->party->name, $claim->warranty_id]);
        $this->post(route('panel.warranty_claims.back', $claim), ['day' => '2026-12-26', 'result' => 'refused'])->assertSessionHasErrors('note');
        $this->post(route('panel.warranty_claims.back', $claim), ['day' => '2026-12-26', 'result' => 'refused', 'note' => 'মেয়াদ শেষ'])->assertSessionHasNoErrors();
        $this->post(route('panel.warranty_claims.undo', $claim))->assertSessionHasNoErrors();
        $this->assertSame(['here', null], [$claim->refresh()->state, $claim->result]);
        $this->clean($this->get(route('panel.warranty_claims.index', ['q' => 'করিম'])))->assertSee('ফ্যান');

        ['business' => $other] = $this->signInOwner('electronics');
        $this->phonesOn($other);
        $this->get(route('panel.warranty_claims.show', $claim))->assertNotFound();
        $this->post(route('panel.warranty_claims.hand', $claim), ['day' => '2026-12-26'])->assertNotFound();
        $this->clean($this->get(route('panel.warranty_claims.index')))->assertDontSee('ফ্যান');
    }

    public function test_who_only_looks_changes_nothing_and_the_owner_who_leaves_takes_the_words_along(): void
    {
        $claim = Claims::open($this->business, ['thing' => 'ফ্যান', 'fault' => 'শব্দ হয়', 'came_on' => '2026-12-26'], (string) $this->user->id);
        $this->business->forceFill(['status' => 'closed'])->save();
        Claims::forget((string) $this->user->id);
        $this->assertSame(['', ''], [$claim->refresh()->fault, $claim->thing]);
        $this->business->forceFill(['status' => 'active'])->save();
        $this->signInStaff($this->business, 'data_entry');
        $role = \App\Models\Role::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('key', 'data_entry')->firstOrFail();
        \Illuminate\Support\Facades\DB::table('role_permissions')->where('role_id', $role->id)->delete();
        \Illuminate\Support\Facades\DB::table('role_permissions')->insert(['id' => (string) Str::uuid(), 'role_id' => $role->id, 'permission' => 'commerce.phone_shop.warranty.view']);
        $this->freshAccess();
        $this->clean($this->get(route('panel.warranty_claims.show', $claim)));
        $this->clean($this->get(route('panel.service_centers.index')));
        $this->get(route('panel.warranty_claims.create'))->assertForbidden();
        $this->post(route('panel.warranty_claims.back', $claim), ['day' => '2026-12-26', 'result' => 'repaired'])->assertForbidden();
        $this->post(route('panel.service_centers.store'), ['brand' => 'x', 'name' => 'y'])->assertForbidden();
    }

    public function test_the_pages_in_english(): void
    {
        $center = $this->center('Sample', 'Sample centre');
        $center->forceFill(['place' => 'Sample road'])->save();
        $good = $this->phone('Sample A1', ['brand' => 'Sample', 'model' => 'A1', 'service_center_id' => (string) $center->id]);
        [$a, $b] = $this->numbers($good, $this->buy($good, 2, supplier: 'Sample dealer'), 1, 2)->all();
        $this->sell($good, 1, [(string) $a->id], $this->customer('Rahim', null));
        $w = Warranty::query()->firstOrFail();
        $claim = Claims::open($this->business, ['warranty_id' => (string) $w->id, 'fault' => 'no charge', 'came_on' => '2026-12-22'], (string) $this->user->id);
        $urls = [route('panel.warranties.index'), route('panel.warranties.show', $w), route('panel.warranty_claims.index'), route('panel.warranty_claims.create', ['number' => $b->number]), route('panel.warranty_claims.create', ['number' => '999999']), route('panel.warranty_claims.create', ['warranty' => $w->id]), route('panel.warranty_claims.show', $claim), route('panel.warranty_claims.report'), route('panel.service_centers.index'), route('panel.service_centers.create'), route('panel.service_centers.edit', $center)];

        foreach ($urls as $url) {
            $this->english($url);
        }

        Claims::back($this->business, $claim, ['day' => '2026-12-26', 'result' => 'shop_new'], (string) $this->user->id);
        $this->english(route('panel.warranty_claims.show', $claim));
    }
}
