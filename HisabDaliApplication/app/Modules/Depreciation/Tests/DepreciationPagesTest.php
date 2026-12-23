<?php

namespace App\Modules\Depreciation\Tests;

use App\Models\Asset;
use App\Models\Voucher;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Depreciation\Database\Seeders\DepreciationDemoSeeder;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Depreciation\Models\AssetDisposal;
use App\Modules\Depreciation\Models\DepreciationRun;
use App\Modules\Depreciation\Support\Register;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\VehicleCosts\Support\PerKm;
use App\Modules\VehicleCosts\Support\VehicleMoney;
use App\Modules\Vehicles\Support\Vehicles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M33.05 The pages: from typing to the books, who may, other people's businesses, paper and Excel, English. Added by hand (batch 25). */
class DepreciationPagesTest extends TestCase
{
    use DepreciationSetup;
    use RefreshDatabase;

    private const REASON = 'ভুল করে লেখা হয়েছিল';

    private function r(string $name, mixed $with = []): string
    {
        return route('panel.depreciation.'.$name, $with);
    }

    /** @param array<string, mixed> $more */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'way' => 'before', 'cost' => '১,২০,০০০', 'bought_on' => '২০২৪-০৭-০১', 'used_from' => '', 'method' => 'straight', 'rate' => '১০', 'years' => '', 'residual' => '', 'opening' => ''];
    }

    /** The hidden boxes of the page before the entry, with the tick. @return array<string, string> */
    private function typedAgain(TestResponse $page): array
    {
        preg_match_all('/<input type="hidden" name="([a-z_]+)" value="([^"]*)">/', $page->getContent(), $m);

        return ['confirmed' => '1'] + array_diff_key(array_combine($m[1], array_map(html_entity_decode(...), $m[2])), ['_token' => 1]);
    }

    private function words(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/\b(depreciation|profit_loss|vehicle_costs|year_close|vouchers|reports)\.[a-z_]+(\.[a-z_0-9]+)*\b(?!["\/])/', strip_tags($page->getContent()));

        return $page;
    }

    public function test_an_empty_business_and_the_way_in(): void
    {
        $this->get($this->r('index'))->assertOk()->assertSee('এখনো কোনো সম্পদের দাম খাতায় নেই');
        $this->get($this->r('runs.index'))->assertOk()->assertSee('এখন কিছু বাকি নেই');
        $this->get($this->r('runs.create'))->assertRedirect($this->r('runs.index'));
        $this->get($this->r('settings'))->assertOk()->assertSee('২০২৬-২৭');
        $asset = $this->asset(data: ['purchase_date' => '2024-07-01', 'purchase_cost_paisa' => 12000000]);
        $this->get($this->r('index'))->assertOk()->assertSee('দাম খাতায় তোলা হয়নি: ১টি')->assertSee($this->r('books.create', $asset), false);
        $this->get(route('panel.assets.show', $asset))->assertOk()->assertSee('দাম খাতায় তুলুন ও অবচয় ঠিক করুন');
        $this->get($this->r('books.create', $asset))->assertOk()->assertSee('PwC Worldwide Tax Summaries')->assertSee('শুধু প্রস্তাব')->assertSee('১২০০০০');
    }

    public function test_typed_in_bangla_seen_confirmed_posted_sold_and_back(): void
    {
        $asset = $this->asset();
        $check = $this->post($this->r('books.store', $asset), $this->form())->assertOk()->assertSee('লেখার আগে দেখে নিন')->assertSee('৳২৪,০০০.০০')->assertSee('৳৯৬,০০০.০০')->assertSee('3030 ');
        // Nothing is written before the tick.
        $this->assertSame([0, 0], [AssetBook::query()->count(), Voucher::query()->count()]);
        $typed = $this->typedAgain($check);
        $this->post($this->r('books.store', $asset), $typed)->assertRedirect($this->r('books.show', $book = AssetBook::query()->sole()));
        $this->post($this->r('books.store', $asset), $typed)->assertRedirect($this->r('books.show', $book));
        $this->assertSame([12000000, -2400000], $this->nets('1400', '1490'));
        $this->get($this->r('books.show', $book))->assertOk()->assertSee('বছরে ১০%')->assertSee('২০২৬-২৭')->assertSee('৳৯৬,০০০.০০');
        $this->get(route('panel.assets.show', $asset))->assertOk()->assertSee('খাতায় এখনকার দাম')->assertSee('৳৯৬,০০০.০০');
        $this->get(route('panel.vouchers.show', $book->voucher))->assertOk()->assertSee('সম্পদের দাম খাতায় তোলা')->assertSee($this->r('books.show', $book), false);

        $page = $this->get($this->r('runs.create'))->assertOk()->assertSee('২০২৬-২৭ অর্থবছর')->assertSee('৳১২,০০০.০০');
        $this->assertSame(0, DepreciationRun::query()->count());
        $this->post($this->r('runs.store'), array_diff_key($this->typedAgain($page), ['confirmed' => 1]))->assertSessionHasNoErrors();
        $run = DepreciationRun::query()->sole();
        $this->get($this->r('runs.show', $run))->assertOk()->assertSee($asset->name)->assertSee('৳১২,০০০.০০');
        $this->get($this->r('index'))->assertOk()->assertSeeInOrder(['কেনার দাম', '৳১,২০,০০০.০০', 'মোট অবচয়', '৳৩৬,০০০.০০']);

        $sell = ['form_key' => (string) Str::uuid(), 'kind' => 'sold', 'gone_on' => '২০২৭-০৭-১০', 'price' => '১,০০,০০০', 'received' => '', 'payment_account_id' => $this->account('1010')];
        $check = $this->post($this->r('disposals.store', $book), $sell)->assertOk()->assertSee('৳৮৩,৬৬৬.৬৭')->assertSee('৳১৬,৩৩৩.৩৩');
        $this->assertSame(0, AssetDisposal::query()->count());
        $this->post($this->r('disposals.store', $book), $this->typedAgain($check))->assertRedirect($this->r('disposals.show', $gone = AssetDisposal::query()->sole()));
        $this->assertSame([10000000, 0, 0, -1633333], $this->nets('1010', '1400', '1490', '4980'));
        $this->get($this->r('disposals.show', $gone))->assertOk()->assertSee('৳১৬,৩৩৩.৩৩');
        $this->get($this->r('books.show', $book))->assertOk()->assertSee('বিক্রি, ১০-০৭-২০২৭');

        $this->post($this->r('disposals.undo', $gone), ['reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->post($this->r('disposals.undo', $gone), ['reason' => self::REASON])->assertRedirect($this->r('books.show', $book));
        $this->post($this->r('runs.undo', $run), ['reason' => self::REASON])->assertRedirect($this->r('runs.show', $run));
        $this->get($this->r('runs.show', $run))->assertOk()->assertSee(self::REASON);
        $this->post($this->r('books.cancel', $book), ['reason' => self::REASON])->assertRedirect($this->r('index'));
        $this->assertSame([0, 0, 0, 0, 0], $this->nets('1010', '1400', '1490', '4980', '3030'));
        $this->assertBooksAgree();
    }

    public function test_what_is_refused_comes_back_with_its_words_and_the_boxes(): void
    {
        $asset = $this->asset();
        $this->post($this->r('books.store', $asset), $this->form(['cost' => '', 'bought_on' => '২০২৮-০১-০১', 'rate' => '']))->assertSessionHasErrors(['cost', 'bought_on', 'rate']);
        $this->post($this->r('books.store', $asset), $this->form(['rate' => '১০১']))->assertSessionHasErrors('rate');
        $this->spend($asset, 12000000);
        $this->post($this->r('books.store', $asset), $this->form())->assertRedirect($this->r('books.create', $asset))->assertSessionHasErrors('not_price');
        $this->followingRedirects()->post($this->r('books.store', $asset), $this->form())->assertOk()->assertSee('একই টাকা দুইবার')->assertSee('name="not_price"', false);
        $this->post($this->r('books.store', $asset), $this->form(['not_price' => '1']))->assertOk()->assertSee('name="not_price" value="1"', false);
        $this->post($this->r('books.store', $asset), $this->form(['not_price' => '1', 'way' => 'untagged']))->assertSessionHasErrors('way');
        $this->assertSame(0, AssetBook::query()->count());

        // An asset that went in meanwhile has no form any more.
        $book = $this->book(['not_price' => true], $asset);
        $this->get($this->r('books.create', $asset))->assertRedirect($this->r('index'))->assertSessionHasErrors('asset');
        $this->get($this->r('disposals.create', $book))->assertOk()->assertSee('আগে এই সময়ের অবচয় লিখুন: ২০২৬-২৭ অর্থবছর')->assertDontSee('name="price"', false);
        $this->post($this->r('runs.store'), ['ends_on' => '2027-06-30', 'seen' => 5, 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('run');
        $this->assertSame(0, $this->net('5970'));
    }

    public function test_the_rule_is_changed_on_its_page_and_settings_are_kept(): void
    {
        $book = $this->book();
        $this->get($this->r('books.terms', $book))->assertOk()->assertSee('নতুন নিয়ম খাটবে ০১-০৭-২০২৬ থেকে');
        $this->post($this->r('books.change', $book), ['method' => 'reducing', 'rate' => '২০'])->assertSessionHasErrors('agreed');
        $this->post($this->r('books.change', $book), ['method' => 'reducing', 'rate' => '১২.৫', 'years' => '5', 'agreed' => '1'])->assertRedirect($this->r('books.show', $book));
        $this->assertSame(['reducing', 1250, null], [($t = $book->fresh()->term())->method, $t->rate_bp, $t->life_months]);
        $this->get($this->r('books.show', $book))->assertOk()->assertSee('বছরে ১২.৫%')->assertSee('আগের নিয়মে ফিরুন');
        $this->post($this->r('books.drop', $book), ['reason' => self::REASON])->assertSessionHasNoErrors();
        $this->assertSame('straight', $book->fresh()->term()->method);
        $this->post($this->r('books.change', $book), ['method' => 'straight', 'rate' => '10', 'years' => '২.৫', 'agreed' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([30, null], [$book->fresh()->term()->life_months, $book->fresh()->term()->rate_bp]);
        $this->get($this->r('books.show', $book))->assertOk()->assertSee('মোট ২ বছর ৬ মাস ধরে');

        $this->put($this->r('settings.save'), ['period' => 'month', 'start_on' => '2025-07-01', 'remind' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(['period' => 'month', 'start_on' => '2025-07-01', 'remind' => 0], (array) $this->business->fresh()->settings['depreciation']);
        $this->get($this->r('runs.index'))->assertOk()->assertSee('জুলাই ২০২৬');
    }

    public function test_who_may_do_what(): void
    {
        $book = $this->book();
        $asset = $this->asset('পাম্প');
        $this->signInStaff($this->business, 'viewer');
        $this->get($this->r('index'))->assertOk()->assertDontSee($this->r('books.create', $asset), false)->assertDontSee('দেখে নিয়ে লিখুন');
        $this->get($this->r('books.show', $book))->assertOk()->assertDontSee('বিক্রি বা বাদ');
        $this->get($this->r('runs.create'))->assertForbidden();
        $this->post($this->r('books.store', $asset), $this->form())->assertForbidden();
        $this->get($this->r('disposals.create', $book))->assertForbidden();
        $this->get($this->r('settings'))->assertForbidden();
        $this->signInStaff($this->business, 'data_entry');
        $this->get($this->r('index'))->assertForbidden();
        $this->get(route('panel.assets.show', $book->asset))->assertOk()->assertDontSee('খাতায় এখনকার দাম');
        $this->signInStaff($this->business, 'manager');
        $this->get($this->r('runs.create'))->assertOk();
        $this->assertSame(0, $this->net('5970'));
    }

    public function test_only_the_owner_takes_back_when_the_business_wants_it(): void
    {
        $this->book();
        $run = $this->postNext();
        DB::table('businesses')->where('id', $this->business->id)->update(['settings' => json_encode(['reversal_needs_owner_approval' => true] + (array) $this->business->fresh()->settings)]);
        $this->signInStaff($this->business->fresh(), 'manager');
        $this->from($this->r('runs.show', $run))->post($this->r('runs.undo', $run), ['reason' => self::REASON])->assertSessionHas('error');
        $this->assertFalse($run->fresh()->isUndone());
    }

    public function test_another_business_sees_and_reaches_nothing(): void
    {
        $book = $this->book();
        $run = $this->postNext();
        $gone = $this->sell($book);
        ['business' => $other] = $this->signInOwner('farm');
        $this->get($this->r('index'))->assertOk()->assertDontSee($book->asset->name);

        foreach ([['books.show', $book], ['books.terms', $book], ['runs.show', $run], ['disposals.show', $gone], ['disposals.create', $book], ['books.create', $book->asset]] as [$page, $what]) {
            $this->get($this->r($page, $what))->assertNotFound();
        }
        $this->post($this->r('disposals.undo', $gone), ['reason' => self::REASON])->assertNotFound();
        $this->assertSame([], Register::of($other, '2026-07-01', '2027-07-10')['rows']);
        $this->assertFalse($gone->fresh()->isUndone());
    }

    public function test_the_register_on_paper_and_in_excel(): void
    {
        $this->book();
        $this->entry('2026-08-01', [['account' => '1400', 'debit' => 500000], ['account' => '1010', 'credit' => 500000]]);
        $this->postNext();
        $csv = $this->get($this->r('index', ['year' => '2026-07-01', 'export' => 'csv']))->assertOk()->getContent();
        $this->assertStringContainsString('কোনো সম্পদের নামে নেই', $csv);
        $this->assertStringContainsString('125000.00', $csv);
        $this->assertStringContainsString('113000.00', $csv);
        $this->get($this->r('index', ['export' => 'pdf']))->assertOk()->assertSee('সম্পদের দাম ও অবচয়');
        $this->get($this->r('index', ['export' => 'xlsx']))->assertOk();
        $book = AssetBook::query()->sole();
        $this->get($this->r('books.show', ['book' => $book, 'export' => 'pdf']))->assertOk()->assertSee('২০৩৫-৩৬');
        $this->get($this->r('index', ['type' => 'vehicle']))->assertOk()->assertDontSee('কোনো সম্পদের নামে নেই');
        $this->get(route('panel.reports.index'))->assertOk()->assertSee('সম্পদের দাম ও অবচয়');
        $this->assertBooksAgree();
    }

    public function test_the_profit_page_of_an_asset_has_it_on_a_line_of_its_own(): void
    {
        $asset = $this->asset();
        $url = route('panel.profit_loss.asset', [$asset, 'period' => 'all']);
        $this->spend($asset, 100000);
        $this->get($url)->assertOk()->assertSee('কেনার দাম, অবচয় আর নিজের কাজে')->assertDontSee('অবচয়ের আগে');
        $this->book([], $asset);
        $this->postNext();
        $page = $this->get($url)->assertOk()->assertSeeInOrder(['৳১,০০০.০০', 'অবচয়ের আগে', '−৳১,০০০.০০', 'অবচয়', '−৳১২,০০০.০০', 'অবচয়ের পরে', '−৳১৩,০০০.০০'])->assertDontSee('কেনার দাম, অবচয় আর নিজের কাজে')->assertDontSee('5970 ·');
        $this->assertStringNotContainsString('বিক্রি বা বাদে ক্ষতি', $page->getContent());
        // The business has it among its costs.
        $this->get(route('panel.profit_loss.index', ['period' => 'custom', 'from' => '2026-07-01', 'to' => '2027-07-10']))->assertOk()->assertSee('5970 · অবচয়')->assertSee('৳১৩,০০০.০০');
    }

    public function test_a_vehicle_has_a_kind_of_its_own_and_no_km_pays_for_it(): void
    {
        ['user' => $this->user, 'business' => $this->business] = $this->signInOwner('transport');
        BusinessBooks::setUp($this->business);
        $this->begin();
        $car = Vehicles::save($this->business, null, ['vehicle_kind' => 'cng', 'reg_no' => 'ঢাকা থ ১১-২৩৪৫', 'name' => 'সিএনজি', 'ownership' => 'own']);
        $this->get($this->r('books.create', $car))->assertOk()->assertSee('ভাড়ায় চলা গাড়ি, বছরে ২০%');
        $read = fn (string $day, float $km) => Readings::write($car, 'km', $day, $km, (string) $this->user->id);
        $read('2027-06-01', 1000);
        $read('2027-07-01', 2000);
        $this->spend($car, 500000, '2027-06-10', '5180');
        $id = (string) $car->id;
        $kinds = fn () => VehicleMoney::kinds(VehicleMoney::of($this->business, [$id], '2027-06-01', '2027-06-30')[$id]);
        $this->assertArrayNotHasKey('depreciation', $kinds());
        $this->get(route('panel.vehicle_costs.index', ['month' => '2027-06']))->assertOk()->assertDontSee('দাম কমা');
        $this->book([], $car);
        $this->postNext();

        $this->assertSame([1200000, 500000, 1700000], [$kinds()['depreciation'], $kinds()['fuel'], VehicleMoney::of($this->business, [$id], '2027-06-01', '2027-06-30')[$id]['cost']]);
        $this->assertSame([500000, 500], [($km = PerKm::of($this->business, $car, '2027-06-01', '2027-07-10'))['cost'], $km['paisa']]);
        $this->get(route('panel.vehicle_costs.index', ['month' => '2027-06']))->assertOk()->assertSee('দাম কমা (অবচয়)')->assertSee('৳১৭,০০০.০০');
        $this->get(route('panel.vehicle_costs.index', ['month' => '2027-06', 'export' => 'pdf']))->assertOk()->assertSee('দাম কমা (অবচয়)');
        $this->get(route('panel.vehicle_costs.vehicle', ['vehicle' => $car, 'month' => '2027-07', 'span' => 3]))->assertOk()->assertSee('দাম কমা (অবচয়)')->assertSee('অবচয় এতে ধরা নেই');
        $this->get(route('panel.vehicles.show', $car))->assertOk()->assertSee('খাতায় এখনকার দাম');
        $this->sell(AssetBook::query()->sole(), ['kind' => 'lost', 'reason' => 'চুরি গেছে']);
        $this->assertSame(0, VehicleMoney::of($this->business, [$id], '2027-07-01', '2027-07-31')[$id]['income']);
    }

    public function test_every_page_in_english_with_no_missing_words(): void
    {
        $this->user->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        $asset = $this->asset('Power tiller');
        $this->words($this->get($this->r('index')));
        $this->words($this->get($this->r('books.create', $asset)))->assertSee('This is only a proposal');
        $this->words($this->post($this->r('books.store', $asset), $this->form(['bought_on' => '2024-07-01', 'years' => '10', 'residual' => '100'])))->assertSee('over 10 years');
        $book = $this->book([], $asset);
        $land = $this->book(['method' => 'none', 'rate_bp' => null], $this->asset('North plot', 'land', ['area_value' => 5, 'area_unit' => 'decimal']));
        $this->words($this->get($this->r('books.create', $this->asset('South plot', 'land', ['area_value' => 5, 'area_unit' => 'decimal']))))->assertSee('Land does not depreciate');
        $this->words($this->get($this->r('disposals.create', $book)))->assertSee('Write the depreciation of Year 2026-27 first');
        $this->words($this->get($this->r('runs.create')));
        $run = $this->postNext();

        foreach ([['index', []], ['runs.index', []], ['runs.show', $run], ['books.show', $book], ['books.show', $land], ['books.terms', $book], ['books.terms', $land], ['disposals.create', $book], ['settings', []]] as [$page, $with]) {
            $this->words($this->get($this->r($page, $with)));
        }
        $this->words($this->post($this->r('disposals.store', $book), ['form_key' => (string) Str::uuid(), 'kind' => 'given_up', 'gone_on' => '2027-07-10', 'why' => 'Broken']))->assertSee('Loss');
        $gone = $this->sell($book);
        $this->words($this->get($this->r('disposals.show', $gone)));
        $this->words($this->get(route('panel.vouchers.show', $gone->voucher)))->assertSee('Asset sold or given up');
        $this->words($this->get(route('panel.vouchers.show', $run->voucher)));
        $this->words($this->get(route('panel.profit_loss.asset', [$asset, 'period' => 'all'])))->assertSee('Before depreciation');
        $this->words($this->get(route('panel.assets.show', $asset)))->assertSee('It has left the books');
        $this->words($this->get($this->r('index', ['export' => 'pdf'])));
        $this->words($this->get($this->r('books.show', ['book' => $book, 'export' => 'pdf'])));
    }

    public function test_the_list_asks_as_often_for_many_assets_as_for_few(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($this->r('index'))->assertOk();
            $this->get($this->r('runs.create'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->book();
        $count();
        $few = $count();

        foreach (range(1, 6) as $i) {
            $this->book([], $this->asset('যন্ত্র '.$i));
        }

        $this->assertLessThanOrEqual($few + 1, $count());
    }

    public function test_the_demo_farm_and_the_copy_of_the_data(): void
    {
        $this->asset('সেচ পাম্প', data: ['purchase_date' => '2022-01-15', 'purchase_cost_paisa' => 3500000]);
        $this->asset(data: ['purchase_date' => '2024-11-20', 'purchase_cost_paisa' => 18500000]);
        $user = $this->user;
        (new DepreciationDemoSeeder)->run();
        (new DepreciationDemoSeeder)->run();
        $this->asMember($user, $this->business);
        $this->assertSame([2, 21500000 + 500000], [AssetBook::query()->count(), $this->net('1400')]);
        $this->assertBooksAgree();
        $this->get($this->r('index'))->assertOk()->assertSee('সেচ পাম্প');
        $sets = collect(ExportSets::business($this->business->fresh())['sets'])->pluck('key')->all();
        $this->assertSame([], array_diff(['asset_books', 'asset_depreciation_terms', 'asset_depreciation_runs', 'asset_depreciation_lines', 'asset_disposals'], $sets));
    }
}
