<?php

namespace App\Modules\MosqueAssets\Tests;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Document;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\CommunityPeople\Tests\MosqueSetup;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\MosqueAssets\Models\MosqueAsset;
use App\Modules\MosqueAssets\Support\AssetsBook;
use App\Modules\MosqueAssets\Support\Register;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M48.07 Land, buildings and things of a mosque beside the assets of M33: forms, papers, rent, look-over, who sees them. Added by hand (batch 30). */
class MosqueAssetsTest extends TestCase
{
    use MosqueSetup;
    use RefreshDatabase;

    private string $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMosque();
        $this->seed([AssetTypeSeeder::class, \Database\Seeders\UnitSeeder::class]);
        $this->cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->mosque->getKey())->where('code', '1010')->value('id');
    }

    /** @param array<string, mixed> $own */
    private function made(string $type, string $name, array $own = [], array $core = []): Asset
    {
        return Register::save($this->mosque, null, $type, $core + ['name' => $name], $own, $this->mosqueUserId);
    }

    public function test_land_with_bangla_digits_and_its_papers(): void
    {
        $this->get(route('panel.mosque_assets.create'))->assertOk()->assertSee('কী যোগ করবেন?');
        $this->get(route('panel.mosque_assets.create', ['type' => 'land']))->assertOk()->assertSee('দলিল নম্বর');
        $form = ['type' => 'land', 'form_key' => (string) Str::uuid(), 'name' => 'কবরস্থানের জমি', 'area_value' => '১২.৫', 'area_unit' => 'decimal', 'used_for' => 'graveyard', 'came' => 'waqf', 'came_by' => 'মরহুম হাজী কলিমুদ্দিন', 'came_on' => '১৯৮৪-০৩-০১',
            'mouza' => 'উত্তর রামপুর', 'dag' => '১২৩/৪, ৫৬', 'khatian' => '৭৮৯', 'deed_no' => '৪৫৬৭', 'deed_on' => '১৯৮৪-০৩-০৫', 'waqf_no' => 'EC-১১২২', 'mutawalli' => 'আব্দুল মালেক'];
        $this->post(route('panel.mosque_assets.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        // Sent twice: one asset.
        $this->post(route('panel.mosque_assets.store'), $form);
        $asset = Asset::query()->sole();
        $row = MosqueAsset::query()->sole();
        $this->assertSame(['land', 'own', 12.5, '123/4, 56', '789', '4567', 'EC-1122', '1984-03-01'], [$asset->asset_type, $asset->ownership, $asset->areaDec(), $row->dag, $row->khatian, $row->deed_no, $row->waqf_no, $row->came_on->toDateString()]);

        $this->get(route('panel.mosque_assets.show', $asset))->assertOk()->assertSee('১২৩/৪, ৫৬')->assertSee('৪৫৬৭')->assertSee('খাজনার রসিদ')->assertSee('এখনো রাখা হয়নি')->assertSee('kind=land_deed', false);
        $this->get(route('panel.mosque_assets.index', ['q' => '১২৩/৪']))->assertOk()->assertSee('কবরস্থানের জমি')->assertSee('ওয়াকফ');
        $this->get(route('panel.mosque_assets.index', ['q' => 'কিছু না']))->assertOk()->assertDontSee('কবরস্থানের জমি');

        // "We do not have it", and then a paper of M34.
        $this->post(route('panel.mosque_assets.paper', $asset), ['kind' => 'mutation', 'absent' => '1'])->assertSessionHasNoErrors();
        (new Document)->forceFill(['business_id' => $this->mosque->getKey(), 'documentable_type' => 'asset', 'documentable_id' => $asset->getKey(), 'kind' => 'land_deed', 'title' => 'মূল দলিল', 'file_path' => 'x/deed.pdf', 'mime' => 'application/pdf'])->save();
        $this->get(route('panel.mosque_assets.show', $asset))->assertOk()->assertSee('আমাদের কাছে নেই')->assertSee('রাখা আছে')->assertSee('মূল দলিল');
        $this->get(route('panel.mosque_assets.index'))->assertOk()->assertSee('২টি কাগজ রাখা বাকি');

        // Changing it keeps the mark and the code; the change log names fields, never a number or a name.
        $this->get(route('panel.mosque_assets.edit', $asset))->assertOk()->assertSee('৪৫৬৭');
        $this->put(route('panel.mosque_assets.update', $asset), ['deed_no' => '৯৯৮৮৭৭'] + $form)->assertSessionHasNoErrors();
        $this->assertSame(['998877', ['mutation']], [$row->refresh()->deed_no, $asset->refresh()->typeAttribute('papers_absent')]);
        $log = DB::table((new \App\Models\AuditLog)->getTable())->get()->map(fn ($r) => json_encode($r, JSON_UNESCAPED_UNICODE))->implode("\n");
        $this->assertStringContainsString('deed_no', $log);

        foreach (['4567', '998877', '123/4', 'EC-1122', 'কলিমুদ্দিন', 'আব্দুল মালেক'] as $private) {
            $this->assertStringNotContainsString($private, $log);
        }
    }

    public function test_what_the_forms_refuse(): void
    {
        $this->made('equipment', 'সিলিং ফ্যান');
        $bad = ['type' => 'land', 'form_key' => (string) Str::uuid(), 'name' => 'জমি', 'area_value' => '5', 'rent' => '100', 'came' => 'stolen', 'deed_on' => '2027-01-01'];
        $this->post(route('panel.mosque_assets.store'), $bad)->assertSessionHasErrors(['area_unit', 'rent_per', 'came', 'deed_on']);
        $this->post(route('panel.mosque_assets.store'), ['type' => 'equipment', 'form_key' => (string) Str::uuid(), 'name' => 'সিলিং  ফ্যান'])->assertSessionHasErrors('name');
        $this->post(route('panel.mosque_assets.store'), ['type' => 'vehicle', 'form_key' => (string) Str::uuid(), 'name' => 'ভ্যান'])->assertSessionHasErrors('type');
        $this->assertSame(1, Asset::query()->count());
    }

    public function test_rent_comes_in_on_the_asset_and_its_fund(): void
    {
        $fund = tap(new Fund, fn (Fund $f) => $f->forceFill(['business_id' => $this->mosque->getKey(), 'name' => 'নির্মাণ', 'kind' => Fund::BUILDING])->save());
        $shop = $this->made('building', '১ নম্বর দোকান', ['used_for' => 'rent', 'used_by' => 'করিম স্টোর', 'rent_paisa' => 2000_00, 'rent_per' => 'month', 'rent_from' => '2026-03-01']);
        $row = AssetsBook::row($shop);
        $this->assertSame(20000_00, AssetsBook::agreed($row));
        $this->assertSame(24000_00, AssetsBook::agreed($row, '2027-05-05'));
        $form = ['amount' => '২,০০০', 'day' => '২০২৬-১২-১০', 'account_id' => $this->cash, 'fund_id' => (string) $fund->getKey(), 'words' => 'নভেম্বরের ভাড়া', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.mosque_assets.income', $shop), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.mosque_assets.income', $shop), $form)->assertSessionHasNoErrors();
        $this->assertSame([(string) $shop->getKey() => 2000_00], AssetsBook::income($this->mosque, '2026-01-01', '2026-12-31'));
        $this->assertSame(2000_00, (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.code', '4975')->sum('l.credit'));
        $this->assertSame([2000_00, 0], [Funds::money((string) $this->mosque->getKey(), (string) $fund->getKey()), Funds::money((string) $this->mosque->getKey(), null)]);
        $this->get(route('panel.mosque_assets.show', $shop))->assertOk()->assertSee('৳২০,০০০')->assertSee('নভেম্বরের ভাড়া')->assertSee('করিম স্টোর');
        $this->get(route('panel.mosque_assets.index'))->assertOk()->assertSee('৳২,০০০');
        // It cannot be deleted any more, only put away; and the row beside it stays.
        $this->delete(route('panel.mosque_assets.destroy', $shop))->assertSessionHasErrors('form');
        $this->assertSame(1, MosqueAsset::query()->count());
        $this->post(route('panel.mosque_assets.away', $shop), ['reason' => 'ভেঙে ফেলা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertFalse($shop->refresh()->isActive());
        $this->get(route('panel.mosque_assets.index', ['gone' => 1]))->assertOk()->assertSee('১ নম্বর দোকান');
        $this->post(route('panel.mosque_assets.away', $shop))->assertSessionHasNoErrors();
        $this->assertTrue($shop->refresh()->isActive());
        // One written by mistake goes for good.
        $wrong = $this->made('other', 'ভুল লেখা', ['pieces' => 1]);
        $this->delete(route('panel.mosque_assets.destroy', $wrong))->assertSessionHasNoErrors()->assertRedirect(route('panel.mosque_assets.index'));
        $this->assertSame([1, 1], [Asset::query()->count(), MosqueAsset::query()->count()]);
    }

    public function test_the_yearly_look_over(): void
    {
        $fan = $this->made('equipment', 'সিলিং ফ্যান', ['pieces' => 12, 'kept_at' => 'নিচতলা', 'condition' => 'good', 'looked_on' => '2025-01-10']);
        // Added on the page of M33: no row beside it yet.
        $mic = AssetRegister::create('equipment', ['name' => 'মাইক', 'ownership' => 'own'], [], $this->mosque);
        $land = $this->made('land', 'মসজিদের জায়গা');
        $this->get(route('panel.mosque_assets.index', ['group' => 'things']))->assertOk()->assertSee('২ রকম জিনিস এক বছরের মধ্যে')->assertDontSee('মসজিদের জায়গা');
        $this->get(route('panel.mosque_assets.look'))->assertOk()->assertSee('শেষ দেখা')->assertSee('এখনো দেখা হয়নি');
        $this->get(route('panel.mosque_assets.look.print'))->assertOk()->assertSee('নিচতলা');
        $this->post(route('panel.mosque_assets.look.store'), ['day' => '2026-12-23', 'rows' => [(string) $fan->getKey() => ['pieces' => '9']]])->assertSessionHasErrors('rows');
        $this->post(route('panel.mosque_assets.look.store'), ['day' => '২০২৬-১২-২৩', 'rows' => [(string) $fan->getKey() => ['on' => '1', 'pieces' => '১১', 'kept_at' => 'নিচতলা', 'condition' => 'repair'], (string) $mic->getKey() => ['on' => '1', 'pieces' => '2', 'condition' => 'not_found']]])->assertSessionHasNoErrors();
        $row = AssetsBook::row($fan);
        $this->assertSame([11, 'repair', '2026-12-23', $this->mosqueUserId], [$row->pieces, $row->condition, $row->looked_on->toDateString(), (string) $row->looked_by]);
        $this->assertSame(2, AssetsBook::row($mic)->pieces);
        $this->get(route('panel.mosque_assets.show', $mic))->assertOk()->assertSee('পাওয়া যাচ্ছে না');
        // Land is no thing to count.
        $this->post(route('panel.mosque_assets.look.store'), ['day' => '2026-12-23', 'rows' => [(string) $land->getKey() => ['on' => '1']]])->assertSessionHasErrors('rows');
    }

    public function test_who_may_see_and_change(): void
    {
        $land = $this->made('land', 'রামপুরের ওয়াকফ জমি', ['deed_no' => '445566']);
        $paper = tap(new Document, fn (Document $d) => $d->forceFill(['business_id' => $this->mosque->getKey(), 'documentable_type' => 'asset', 'documentable_id' => $land->getKey(), 'kind' => 'land_deed', 'title' => 'গোপন দলিল', 'file_path' => 'x/deed.pdf', 'mime' => 'application/pdf'])->save());
        $this->get(route('panel.documents.index'))->assertOk()->assertSee('গোপন দলিল')->assertSee(route('panel.mosque_assets.show', $land));

        // May see but not change.
        $this->asMosqueStaff('manager', ['community.mosque.asset.manage']);
        $this->get(route('panel.mosque_assets.show', $land))->assertOk()->assertSee('৪৪৫৫৬৬')->assertDontSee(route('panel.mosque_assets.away', $land));
        $this->get(route('panel.mosque_assets.edit', $land))->assertForbidden();
        $this->post(route('panel.mosque_assets.income', $land), [])->assertForbidden();
        $this->get(route('panel.documents.show', $paper))->assertOk();

        // Without the key neither the pages nor the papers, whatever else the role has.
        $this->asMosqueStaff('manager', ['community.mosque.asset.view', 'community.mosque.asset.manage']);
        $this->get(route('panel.mosque_assets.index'))->assertForbidden();
        $this->get(route('panel.documents.index'))->assertOk()->assertDontSee('গোপন দলিল');
        $this->get(route('panel.documents.show', $paper))->assertNotFound();

        // Another mosque and a shop.
        $this->signInOwner('mosque');
        $this->get(route('panel.mosque_assets.show', $land))->assertNotFound();
        $this->put(route('panel.mosque_assets.update', $land), ['name' => 'অন্যের জমি'])->assertNotFound();
        $this->get(route('panel.mosque_assets.report'))->assertOk()->assertDontSee('রামপুরের ওয়াকফ জমি');
        $this->signInOwner('retail');
        $this->get(route('panel.mosque_assets.index'))->assertRedirect();
    }

    public function test_the_list_on_paper_in_excel_and_in_english(): void
    {
        $this->made('land', 'Ground', ['came' => 'waqf', 'came_by' => 'Haji', 'mouza' => 'Rampur', 'dag' => '12', 'deed_no' => '99', 'deed_on' => '1990-01-01', 'waqf_no' => '7', 'used_for' => 'mosque', 'dispute' => 'With the neighbour'], ['area_value' => 10, 'area_unit' => 'decimal']);
        $shop = $this->made('building', 'Shop', ['used_for' => 'rent', 'rent_paisa' => 100_00, 'rent_per' => 'year', 'rent_from' => '2025-01-01', 'rent_words' => 'paid in Falgun']);
        $fan = $this->made('equipment', 'Fan', ['pieces' => 4, 'kept_at' => 'Hall', 'condition' => 'good', 'looked_on' => '2026-12-01']);
        $this->get(route('panel.mosque_assets.print'))->assertOk()->assertSee('Rampur')->assertSee('Hall');
        $this->get(route('panel.mosque_assets.report', ['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.mosque_assets.report', ['export' => 'pdf']))->assertOk()->assertSee('Rampur');
        $this->get(route('panel.reports.index'))->assertOk()->assertSee('মসজিদের সম্পদ ও ওয়াকফ জমির তালিকা');
        $this->get(route('panel.assets.show', $fan))->assertOk()->assertSee(route('panel.mosque_assets.show', $fan));
        $this->withSession(['locale' => 'en']);

        foreach ([['index'], ['index', ['group' => 'things']], ['index', ['gone' => 1]], ['create'], ['create', ['type' => 'land']], ['create', ['type' => 'equipment']], ['look'], ['look.print'], ['print'], ['report'], ['show', $shop], ['show', $fan], ['edit', $shop], ['edit', $fan]] as $page) {
            $html = $this->get(route('panel.mosque_assets.'.$page[0], $page[1] ?? []))->assertOk()->getContent();
            $this->assertStringNotContainsString('mosque_assets.', preg_replace('#(href|action|content)="[^"]*"#', '', $html), json_encode($page[0]));
        }
        $this->get(route('panel.mosque_assets.show', $shop))->assertSee('Rent and income')->assertSee('৳100.00 a year');

        // Ten more pieces of land, not ten more questions to the database.
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('panel.mosque_assets.index'))->assertOk();

            return count(DB::getQueryLog());
        };
        $before = $count();
        foreach (range(1, 10) as $n) {
            $this->made('land', 'Land '.$n, ['dag' => (string) $n]);
        }
        $this->assertLessThanOrEqual($before + 1, $count());
    }
}
