<?php

namespace App\Modules\Tenants\Tests;

use App\Models\Document;
use App\Models\Voucher;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Documents\Support\ExpiryReminders;
use App\Modules\Home\Tests\WalksPages;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentBills\Support\Proposal;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\RentBills\Tests\RentBillSetup;
use App\Modules\RentCharges\Models\RentCharge;
use App\Modules\RentCharges\Support\Charges;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\RentRepairs\Models\RentRepair;
use App\Modules\RentRepairs\Support\Costs;
use App\Modules\RentRepairs\Support\RepairPhotos;
use App\Modules\RentRepairs\Support\Repairs;
use App\Modules\RentTaxes\Models\RentTax;
use App\Modules\RentTaxes\Support\TaxNews;
use App\Modules\RentTaxes\Support\Taxes;
use App\Modules\RentTerms\Support\TermNews;
use App\Modules\Tenants\Support\Tenancies;
use App\Modules\Tenants\Support\TenantPapers;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55 Who sees what of a landlord's book: every page of the panel opened by a caretaker, by somebody who only looks and by another landlord. Everything is invented. Added by hand (batch 34). */
class RentWallsTest extends TestCase
{
    use RefreshDatabase;
    use RentBillSetup;
    use WalksPages;

    private const CARETAKER = ['home.rent.unit.view', 'home.rent.tenant.view', 'home.rent.bill.view', 'home.rent.bill.record', 'home.rent.repair.view', 'home.rent.repair.record'];

    private RentTax $tax;

    private RentRepair $repair;

    private RentBill $bill;

    private Voucher $taxPaid;

    private Document $deed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRent();
        $by = $this->rentUserId;
        Tenancies::change($this->tenancy, ['words' => 'নোটকথা ঝগড়া করেন']);
        $this->agree($this->tenancy, 12000_00, '2026-06-01', ['ends_on' => '2027-01-20', 'advance' => 24683_00, 'set_off' => 1361_00, 'rise_kind' => 'percent', 'rise' => 13.0, 'rise_every' => 7, 'pays' => 'পানিরবিল মালিক দেবেন', 'words' => 'শর্তকথা রাত দশটা']);
        $this->bill = $this->billFor('2026-11');
        RentEntries::advance($this->tenancy, 23579_00, ['day' => '2026-11-02', 'account_id' => $this->cash(), 'words' => 'জামানতকথা'], $by);
        RentEntries::setOff($this->tenancy, 1373_00, ['day' => '2026-12-02'], $by);
        Charges::add($this->unit['A1'], ['kind' => 'water', 'way' => RentCharge::FIXED, 'sum' => 417_00, 'from_month' => '2026-12'], $by);
        $this->pay(3001_00);
        $this->repair = Repairs::add($this->rent, ['place' => (string) $this->unit['A1']->getKey(), 'kind' => 'water', 'words' => 'কলের কাজ', 'asked_on' => '2026-12-20', 'state' => 'open', 'payer' => 'tenant', 'tenant_paisa' => 503_00, 'form_key' => (string) Str::uuid()], $by);
        RepairPhotos::add($this->repair, UploadedFile::fake()->image('a.jpg', 300, 300), 'before', $by);
        Costs::write($this->rent, ['kind' => 'repair', 'paisa' => 611_00, 'day' => '2026-12-21', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()], $by, UploadedFile::fake()->image('b.jpg', 300, 300), $this->repair);
        $this->tax = Taxes::add($this->rent, ['house_id' => (string) $this->house->getKey(), 'kind' => 'holding', 'year' => '2026-27', 'office' => 'গোপনপৌরসভা', 'number' => 'HN98765', 'form_key' => (string) Str::uuid(), 'parts' => [1 => ['due_on' => '2026-12-28', 'paisa' => 7919_00], 2 => ['due_on' => '2027-03-31', 'paisa' => 7919_00]]], $by);
        $this->taxPaid = Taxes::pay($this->tax->parts[0], ['paisa' => 7907_00, 'day' => '2026-12-22', 'account_id' => $this->cash(), 'words' => 'করকথা', 'form_key' => (string) Str::uuid()], $by, UploadedFile::fake()->image('c.jpg', 300, 300));
        $this->deed = DocumentStore::store(UploadedFile::fake()->image('d.jpg', 300, 300), $this->tenancy->party, ['kind' => 'rent_agreement', 'expires_on' => '2027-01-20', 'title' => 'দলিলকথা'], $this->rent);
    }

    /** @return array<string, list<string>> */
    private function ids(): array
    {
        $id = fn (string $table, string $key = 'id') => DB::table($table)->where('business_id', $this->rent->getKey())->pluck($key)->map(strval(...))->all();

        return ['tenancy' => $id('rent_tenancies'), 'agreement' => $id('rent_agreements'), 'entry' => [...$id('vouchers'), ...$id('ledger_entries')], 'voucher' => $id('vouchers'), 'bill' => $id('rent_bills'), 'charge' => $id('rent_charges'), 'repair' => $id('rent_repairs'), 'photo' => $id('rent_repair_photos'),
            'cost' => $id('vouchers'), 'tax' => $id('rent_taxes'), 'part' => $id('rent_tax_parts'), 'party' => $id('parties'), 'document' => $id('documents'), 'account' => DB::table('ledger_lines')->where('business_id', $this->rent->getKey())->distinct()->pluck('account_id')->map(strval(...))->all(), 'house' => $id('rent_houses', 'asset_id'), 'unit' => $id('rent_units', 'asset_id'),
            'asset' => $id('rent_units', 'asset_id'), 'notification' => $id('notifications'), 'auditLog' => $id('audit_logs'), 'year' => ['2026'], 'month' => ['2026-12']];
    }

    /** @return array<string, list<string>> */
    private function kept(): array
    {
        return ['note' => ['নোটকথা'], 'terms' => ['শর্তকথা', 'পানিরবিল'], 'deed' => ['দলিলকথা'], 'advance agreed' => $this->sums(24683), 'advance' => [...$this->sums(23579), 'জামানতকথা'], 'monthly part' => $this->sums(1361), 'set off' => ['অগ্রিম থেকে কাটা'], 'advance held' => $this->sums(22206),
            'tax' => [...$this->sums(7919), ...$this->sums(7907), 'গোপনপৌরসভা', 'HN98765', 'HN-৯৮৭৬৫', 'করকথা'], 'asked' => $this->sums(12345)];
    }

    public function test_a_caretaker_sees_no_agreement_advance_tax_or_note_on_any_page(): void
    {
        $this->asRentStaff(self::CARETAKER);
        $pages = $this->walk($this->ids(), ['q=মালেকা', 'export=xlsx', 'month=2026-12', 'by=tenant', 'by=month']);
        $this->assertArrayHasKey('panel/rent_dues/'.$this->tenancy->getKey(), $pages);
        $this->assertSame([], $this->leaks($pages + ['phone' => $this->phone()], $this->kept()));
    }

    /** What the privacy page of a landlord promises (Home, privacy_landlord). */
    public function test_nothing_that_is_promised_to_be_hidden_stands_in_the_database(): void
    {
        $by = $this->rentUserId;
        RentBills::undo($this->bill, 'ফেরতকথা ভুল ছিল', $by);
        $p = $this->proposal('2026-11');
        RentBills::make($this->tenancy, '2026-11', ['lines' => Proposal::ready($p), 'due_on' => $p['due_on'], 'day' => $p['day'], 'less' => 151_00, 'less_words' => 'কমকথা', 'words' => 'বিলকথা'], $by);
        TenantPapers::save($this->rent, $this->tenancy->party, ['nid' => '1990123456789', 'emergency_name' => 'জরুরিনাম', 'emergency_relation' => 'মামাশ্বশুর', 'emergency_mobile' => null], ['photo' => UploadedFile::fake()->image('p.jpg', 300, 300)], [], $by);
        Costs::undo($this->rent, Costs::write($this->rent, ['kind' => 'repair', 'place' => (string) $this->unit['A1']->getKey(), 'paisa' => 611_00, 'day' => '2026-12-21', 'account_id' => $this->cash(), 'words' => 'মিস্ত্রিকথা', 'form_key' => (string) Str::uuid()], $by), 'wrong', $by);
        TermNews::run();
        TaxNews::run();
        ExpiryReminders::run('2027-01-20');

        $this->assertSame([], $this->readable(['নোটকথা', 'শর্তকথা', 'পানিরবিল', '24683', '২৪,৬৮৩', '24,683', 'ফেরতকথা', 'কমকথা', 'বিলকথা', 'জামানতকথা', 'কলের কাজ', 'মিস্ত্রিকথা', 'করকথা', 'গোপনপৌরসভা', 'HN98765', '1990123456789', 'জরুরিনাম', 'মামাশ্বশুর']));
        // In the log and the notices stands no name, no sum and no unit either.
        foreach (['audit_logs', 'notifications', 'rent_messages'] as $table) {
            $rows = (string) json_encode(DB::table($table)->where('business_id', $this->rent->getKey())->get(), JSON_UNESCAPED_UNICODE);
            foreach (['মালেকা', 'দলিলকথা', '1711000811', '23579', '২৩,৫৭৯', '7919', '৭,৯১৯', '12000', '১২,০০০', '611', '৬১১'] as $word) {
                $this->assertStringNotContainsString($word, preg_replace('/[0-9a-f]{8}-[0-9a-f-]{27}/', '#', $rows), $table);
            }
        }
        // And no picture can be read on the disk but the one kept under papers (M34).
        foreach (Storage::disk('local')->allFiles() as $file) {
            str_contains($file, '/documents/') || $this->assertFalse(@getimagesizefromstring((string) Storage::disk('local')->get($file)), $file);
        }
    }

    public function test_the_own_copy_holds_it_and_a_deleted_account_leaves_nothing_of_it(): void
    {
        $sets = collect(ExportSets::business($this->rent->fresh())['sets'])->keyBy('key');
        $copy = $sets->only(['rent_tenancies', 'rent_agreements', 'rent_agreement_rents', 'rent_bills', 'rent_charges', 'rent_repairs', 'rent_repair_costs', 'rent_taxes', 'rent_tax_parts', 'rent_sms_yes', 'rent_messages']);
        $this->assertCount(11, $copy);
        $text = $copy->map(fn (array $set) => $set['query']->get()->map(fn ($row) => ExportSets::clean($set, (array) $row, 'business'))->all())->toJson(JSON_UNESCAPED_UNICODE);
        foreach (['নোটকথা', 'শর্তকথা', '24683', 'কলের কাজ', 'গোপনপৌরসভা', 'HN98765'] as $word) {
            $this->assertStringContainsString($word, $text);
        }

        $this->rent->forceFill(['status' => 'closed'])->save();
        $request = AccountDeletion::request($this->rentOwner->fresh(), 'web', null);
        $this->travel(31)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $left = [];
        foreach (['rent_tenancies', 'rent_agreements', 'rent_agreement_rents', 'rent_bills', 'rent_charges', 'rent_repair_photos', 'rent_sms_yes', 'rent_messages', 'home_receipts'] as $table) {
            ($n = DB::table($table)->count()) > 0 && $left[$table] = $n;
        }
        // The books keep which entry was a repair or a tax, without a word or a number.
        foreach (['rent_repairs', 'rent_taxes', 'rent_tax_parts'] as $table) {
            ($n = DB::table($table)->whereNotNull('data_enc')->count()) > 0 && $left[$table] = $n;
        }
        $this->assertSame([], $left);
        $this->assertSame([], array_values(array_filter(Storage::disk('local')->allFiles(), fn (string $f) => ! str_contains($f, '/documents/'))));
    }

    public function test_the_page_of_dues_of_a_shop_names_no_tenant_to_who_may_not_see_them(): void
    {
        $this->asRentStaff(['core.sales.collection.view', 'core.sales.collection.create', 'core.party.party.view']);
        $this->get('/panel/collections')->assertOk()->assertDontSee('মালেকা');
        $this->get('/panel/collections/create?party='.$this->tenancy->party_id)->assertOk()->assertDontSee('মালেকা');
        $this->get('/panel/collections/create?party[]=x')->assertOk();
    }

    public function test_the_receipt_of_a_tax_does_not_open_for_a_caretaker(): void
    {
        $this->asRentStaff(self::CARETAKER);
        $this->get('/panel/rent_costs/'.$this->taxPaid->getKey().'/receipt')->assertNotFound();
        $this->get('/panel/rent_costs/'.$this->taxPaid->getKey().'/edit')->assertNotFound();
        $this->get('/panel/rent_costs?month=2026-12')->assertOk()->assertSee('৬১১')->assertDontSee('৭,৯০৭');

        $this->asRentStaff([...self::CARETAKER, 'home.rent.tax.view']);
        $this->get('/panel/rent_costs/'.$this->taxPaid->getKey().'/receipt')->assertOk();
        $this->get('/panel/rent_costs?month=2026-12')->assertOk()->assertSee('৭,৯০৭');
    }

    public function test_the_scan_of_an_agreement_opens_only_for_who_may_see_agreements(): void
    {
        $papers = [...self::CARETAKER, 'core.document.document.view', 'core.party.party.view'];
        $this->asRentStaff($papers);
        $page = '/panel/documents/'.$this->deed->getKey();
        $this->get($page)->assertNotFound();
        $this->get($page.'/file')->assertNotFound();
        $this->get('/panel/documents')->assertOk()->assertDontSee('দলিলকথা');
        $this->get('/panel/parties/'.$this->tenancy->party_id)->assertOk()->assertDontSee('দলিলকথা');
        $this->assertStringNotContainsString('দলিলকথা', $this->phone());

        $this->asRentStaff([...$papers, 'home.rent.agreement.view']);
        $this->get($page)->assertOk();
        $this->get('/panel/documents')->assertOk()->assertSee('দলিলকথা');
    }

    public function test_the_last_day_of_a_tenants_paper_is_told_only_to_who_may_see_tenants(): void
    {
        $paper = DocumentStore::store(UploadedFile::fake()->image('e.jpg', 320, 320), $this->tenancy->party, ['kind' => 'other', 'expires_on' => '2027-01-01', 'title' => 'গ্যাসকার্ড'], $this->rent);
        $paper->forceFill(['expiry_watch' => true])->save();
        $viewer = $this->asRentStaff(['core.document.document.view', 'core.document.document.update', 'core.party.party.view']);
        ExpiryReminders::run('2026-12-25');
        $told = DB::table('notifications')->where('type', 'like', 'document.%')->pluck('user_id')->unique()->all();
        $this->assertNotContains((string) $viewer->getKey(), $told);
        $this->assertContains($this->rentUserId, $told);
    }

    public function test_who_only_looks_sees_nothing_of_the_tenants(): void
    {
        $user = $this->signInStaff($this->rent, 'viewer');
        $this->openBusinessAs($user, $this->rent);
        $pages = $this->walk($this->ids(), ['q=011', 'month=2026-12']);
        $this->assertArrayHasKey('panel/rent_repairs', $pages);
        // Whoever may see the books finds the sums of the entries there, only not whose they are.
        $words = ['note', 'terms', 'deed'];
        $this->assertSame([], $this->leaks($pages + ['phone' => $this->phone()], ['name' => ['মালেকা'], 'mobile' => ['1711000811', '১৭১১০০০৮১১', '1711-000811', '১৭১১-০০০৮১১'], 'tax words' => ['গোপনপৌরসভা', 'HN98765'], 'advance words' => ['জামানতকথা']] + array_intersect_key($this->kept(), array_flip($words))));
        $this->assertSame([], $this->leaks(array_filter($pages, fn (string $a) => str_starts_with($a, 'panel/rent_'), ARRAY_FILTER_USE_KEY), array_diff_key($this->kept(), ['asked' => 1])));
    }

    /** Every key of a manager but those of the houses: somebody who keeps the books of the landlord. */
    public function test_who_keeps_only_the_books_finds_no_tenant_in_them(): void
    {
        $this->asRentStaff(array_values(array_filter(Permissions::templates()['manager'], fn (string $k) => ! str_starts_with($k, 'home.rent.'))));
        $pages = $this->walk($this->ids(), ['q=011', 'month=2026-12']);
        $this->assertArrayHasKey('panel/journal', $pages);
        $this->assertSame([], $this->leaks($pages + ['phone' => $this->phone()], ['name' => ['মালেকা'], 'mobile' => ['1711000811', '১৭১১০০০৮১১', '1711-000811', '১৭১১-০০০৮১১'], 'tax words' => ['গোপনপৌরসভা', 'HN98765'], 'advance words' => ['জামানতকথা']] + array_intersect_key($this->kept(), ['note' => 1, 'terms' => 1, 'deed' => 1])));
    }

    public function test_another_landlord_finds_nothing_by_an_address(): void
    {
        $ids = $this->ids();
        $this->signInOwner('landlord');
        $pages = $this->walk($ids);
        $this->assertSame([], $this->leaks($pages + ['phone' => $this->phone()], ['name' => ['মালেকা'], 'address' => ['গোপন গলি'], 'repair' => ['কলের কাজ']] + array_diff_key($this->kept(), ['asked' => 1])));
        $ours = array_filter(array_keys($pages), fn (string $a) => preg_match('#^panel/(rent_|home_)[a-z_]+/.*[0-9a-f]{8}-#', $a) === 1);
        $this->assertSame([], array_values($ours));
    }
}
