<?php

namespace App\Modules\RentRepairs\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\Home\Tests\Ids;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Tests\RentSetup;
use App\Modules\RentRepairs\Models\RentRepair;
use App\Modules\RentRepairs\Models\RentRepairPhoto;
use App\Modules\RentRepairs\Support\Costs;
use App\Modules\RentRepairs\Support\Repairs;
use App\Modules\Tenants\Support\Tenancies;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55.06 Repairs and costs of the houses. Added by hand (batch 34). */
class RentRepairsTest extends TestCase
{
    use RefreshDatabase;
    use RentSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRent();
    }

    private function id(string $unit = 'A1'): string
    {
        return (string) $this->unit[$unit]->getKey();
    }

    private function cash(): string
    {
        return (string) Account::query()->where('code', '1010')->value('id');
    }

    /** @param array<string, mixed> $more */
    private function repair(array $more = []): RentRepair
    {
        return Repairs::add($this->rent, $more + ['place' => $this->id(), 'kind' => 'water', 'words' => 'কল দিয়ে গোপন পানি পড়ে', 'asked_on' => '2026-12-20', 'state' => 'open', 'payer' => 'owner', 'form_key' => (string) Str::uuid()], $this->rentUserId);
    }

    /** @param array<string, mixed> $more */
    private function cost(?RentRepair $repair, int $taka, array $more = []): Voucher
    {
        return Costs::write($this->rent, $more + ['kind' => 'repair', 'place' => $this->id(), 'paisa' => $taka * 100, 'day' => '2026-12-21', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()], $this->rentUserId, null, $repair);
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

    public function test_a_repair_from_the_form_to_the_books_and_back(): void
    {
        $form = ['form_key' => (string) Str::uuid(), 'place' => $this->id(), 'kind' => 'water', 'words' => 'কল দিয়ে গোপন পানি পড়ে', 'asked_on' => '2026-12-20', 'state' => 'open', 'payer' => 'owner'];
        $this->post('/panel/rent_repairs', $form)->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/panel/rent_repairs', $form)->assertRedirect();
        $repair = RentRepair::query()->sole();
        $this->assertSame([(string) $this->house->getKey(), $this->id(), 'open', null], [(string) $repair->house_id, (string) $repair->unit_id, $repair->state, $repair->done_on]);
        $this->get('/panel/rent_repairs')->assertOk()->assertSee('গোপন পানি')->assertSee('A১');

        $cost = ['form_key' => (string) Str::uuid(), 'repair' => (string) $repair->getKey(), 'sum' => '১,২৫০.৫০', 'day' => '2026-12-21', 'account_id' => $this->cash(), 'who' => 'মিস্ত্রি বাবুল', 'words' => 'কল বদল', 'photo' => UploadedFile::fake()->image('r.jpg', 400, 300)];
        $this->post('/panel/rent_costs', $cost)->assertRedirect(route('panel.rent_repairs.show', $repair))->assertSessionHasNoErrors();
        $this->post('/panel/rent_costs', $cost)->assertSessionHasNoErrors();
        $voucher = Voucher::query()->where('voucher_type', 'expense')->sole();
        $this->assertSame([1250_50, $this->id(), 'মিস্ত্রি বাবুল'], [(int) $voucher->total_paisa, (string) $voucher->asset_id, $voucher->party->name]);
        $this->assertSame(['5160'], DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.asset_id', $this->id())->where('l.debit', '>', 0)->pluck('a.code')->all());
        $page = $this->get('/panel/rent_repairs/'.$repair->getKey())->assertOk()->assertSee('৳১,২৫০.৫০')->assertSee('মিস্ত্রি বাবুল')->assertSee('কল বদল');
        $page->assertSee(route('panel.rent_costs.photo', $voucher));
        $this->assertSame('image/jpeg', $this->get(route('panel.rent_costs.photo', $voucher))->assertOk()->headers->get('content-type'));

        // Put right: the repair and the picture go along; the same workman is not made twice.
        $this->get(route('panel.rent_costs.edit', $voucher))->assertOk()->assertSee('১২৫০.৫');
        $this->put(route('panel.rent_costs.update', $voucher), ['form_key' => (string) Str::uuid(), 'sum' => '900', 'who' => 'মিস্ত্রি বাবুল', 'photo' => null] + $cost)->assertRedirect(route('panel.rent_repairs.show', $repair))->assertSessionHasNoErrors();
        $new = $repair->fresh()->costs->sole();
        $this->assertSame([900_00, true, 1], [(int) $new->total_paisa, Receipts::has($new), Party::query()->where('name', 'মিস্ত্রি বাবুল')->count()]);
        $this->put(route('panel.rent_costs.update', $voucher), ['form_key' => (string) Str::uuid()] + $cost)->assertSessionHasErrors('form');

        // Taken back on the general page: the repair has no cost any more.
        $this->post(route('panel.rent_costs.undo', $new), ['why' => ''])->assertSessionHasErrors('why');
        Vouchers::reverse($new, 'ভুল করে লেখা হয়েছে', $this->rentUserId);
        $this->assertSame(0, $repair->fresh()->cost());
        $this->get('/panel/rent_costs?month=2026-12')->assertOk()->assertSee(__('rent_costs.none'));
    }

    public function test_a_general_correction_keeps_the_repair(): void
    {
        $repair = $this->repair();
        $old = $this->cost($repair, 500);
        [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => '2026-12-21', 'asset_id' => $this->id(), 'lines' => [['account_id' => (string) Account::query()->where('code', '5160')->value('id'), 'amount_paisa' => 700_00]], 'payments' => [['account_id' => $this->cash(), 'amount_paisa' => 700_00]]]);
        Vouchers::correct($old, 'অঙ্ক ঠিক করা হয়েছে', $header, $lines, $this->rentUserId);
        $this->assertSame(700_00, $repair->fresh()->cost());
    }

    public function test_what_the_tenant_pays_waits_for_his_next_bill(): void
    {
        $repair = $this->repair(['payer' => 'tenant']);
        // Who lived there on that day is found without being asked.
        $this->assertSame((string) $this->tenancy->getKey(), (string) $repair->tenancy_id);
        $this->assertSame([], Repairs::forTenant($this->tenancy));
        $this->cost($repair, 800);
        $this->assertSame([], Repairs::forTenant($this->tenancy), 'the work is not done');
        Repairs::state($repair, 'done');
        $rows = Repairs::forTenant($this->tenancy);
        $this->assertSame([['id' => (string) $repair->getKey(), 'words' => 'পানির লাইন: কল দিয়ে গোপন পানি পড়ে', 'paisa' => 800_00]], $rows);
        // Another sum, known before the work is done.
        $repair = Repairs::update($repair, ['place' => $this->id(), 'kind' => 'water', 'words' => 'কল', 'asked_on' => '2026-12-20', 'state' => 'running', 'payer' => 'tenant', 'tenancy_id' => (string) $this->tenancy->getKey(), 'tenant_paisa' => 500_00]);
        $this->assertSame(500_00, Repairs::forTenant($this->tenancy)[0]['paisa']);

        $bill = (string) Str::uuid();
        Repairs::billed([(string) $repair->getKey()], $bill);
        Repairs::billed([(string) $repair->getKey()], $bill);
        $this->assertSame([], Repairs::forTenant($this->tenancy));
        $this->no('billed', fn () => Repairs::billed([(string) $repair->getKey()], (string) Str::uuid()));
        $this->no('billed', fn () => Repairs::remove($repair));
        $this->no('billed', fn () => Repairs::update($repair, ['place' => $this->id(), 'kind' => 'water', 'words' => 'কল', 'asked_on' => '2026-12-20', 'state' => 'done', 'payer' => 'owner']));
        $this->get('/panel/rent_repairs/'.$repair->getKey())->assertOk()->assertSee(__('rent_repairs.show.tenant_billed'))->assertSee('মালেকা বানু');
        Repairs::freed($bill);
        $this->assertCount(1, Repairs::forTenant($this->tenancy));
    }

    public function test_refusals(): void
    {
        $this->no('tenant', fn () => $this->repair(['place' => $this->id('A2'), 'payer' => 'tenant']));
        $this->no('tenant', fn () => $this->repair(['place' => (string) $this->house->getKey(), 'payer' => 'tenant']));
        $this->no('tenant_place', fn () => $this->repair(['place' => $this->id('A2'), 'payer' => 'tenant', 'tenancy_id' => (string) $this->tenancy->getKey()]));
        $this->no('place', fn () => $this->repair(['place' => (string) Str::uuid()]));
        $this->no('days', fn () => $this->repair(['state' => 'done', 'done_on' => '2026-12-19']));
        $repair = $this->repair();
        $this->cost($repair, 100);
        $this->no('has_costs_remove', fn () => Repairs::remove($repair));
        $this->no('has_costs', fn () => Repairs::update($repair, ['place' => $this->id('A2'), 'kind' => 'water', 'words' => 'x', 'asked_on' => '2026-12-20', 'state' => 'open', 'payer' => 'owner']));
        $this->no('place', fn () => $this->cost(null, 100, ['place' => (string) Str::uuid()]));
        $this->no('heading', fn () => $this->cost(null, 100, ['kind' => 'other', 'heading_id' => $this->cash()]));
        $this->no('account', fn () => $this->cost(null, 100, ['account_id' => (string) Account::query()->where('code', '5160')->value('id')]));
        $this->post('/panel/rent_repairs', ['form_key' => 'x', 'asked_on' => '2026-12-26', 'payer' => 'nobody'])->assertSessionHasErrors(['form_key', 'place', 'kind', 'words', 'asked_on', 'state', 'payer']);
        $this->post('/panel/rent_costs', ['form_key' => (string) Str::uuid(), 'sum' => '০', 'kind' => 'other', 'day' => '2026-12-26'])->assertSessionHasErrors(['sum', 'place', 'heading_id', 'day', 'account_id']);
        $this->post('/panel/rent_costs', ['form_key' => (string) Str::uuid(), 'sum' => '100', 'kind' => 'paint', 'place' => $this->id(), 'day' => '2026-12-20', 'account_id' => $this->cash(), 'photo' => UploadedFile::fake()->create('x.pdf', 10)])->assertSessionHasErrors('photo');
        $empty = $this->repair();
        $this->delete('/panel/rent_repairs/'.$empty->getKey())->assertRedirect(route('panel.rent_repairs.index'));
        $this->assertNull(RentRepair::query()->find($empty->getKey()));
    }

    public function test_costs_of_a_house_by_month_with_paper_and_file(): void
    {
        $house = (string) $this->house->getKey();
        $this->post('/panel/rent_costs', ['form_key' => (string) Str::uuid(), 'sum' => '৩৫০০', 'kind' => 'guard', 'place' => $house, 'day' => '2026-12-10', 'account_id' => $this->cash(), 'words' => 'ডিসেম্বরের বেতন', 'again' => '1'])->assertRedirect(route('panel.rent_costs.create', ['kind' => 'guard', 'place' => $house]));
        $this->cost(null, 1450, ['kind' => 'power', 'place' => $house]);
        $this->cost(null, 99, ['kind' => 'paint', 'day' => '2026-11-05']);
        $rows = Costs::rows($this->rent, '2026-12-01', '2026-12-31');
        $this->assertSame([[1450_00, $house], [3500_00, $house]], array_map(fn ($r) => [$r['paisa'], $r['house_id']], $rows));
        $this->get('/panel/rent_costs?month=২০২৬-১২')->assertOk()->assertSee('৳৪,৯৫০')->assertSee('ডিসেম্বরের বেতন')->assertDontSee('৳৯৯');
        $this->get('/panel/rent_costs?month=2026-11&house='.$house)->assertOk()->assertSee('৳৯৯');
        $this->get('/panel/rent_costs/print?month=2026-12')->assertOk()->assertSee('৳৪,৯৫০');
        $this->assertStringContainsString('spreadsheet', (string) $this->get('/panel/rent_costs/print?month=2026-12&export=xlsx')->assertOk()->headers->get('content-type'));
        // The same cost written on the page of all expenses stands here too.
        $this->get('/panel/rent_houses/'.$house)->assertOk()->assertSee(route('panel.rent_costs.create', ['place' => $house]));
        $this->get('/panel/rent_units/'.$this->id())->assertOk()->assertSee(route('panel.rent_repairs.create', ['place' => $this->id()]));
    }

    public function test_pictures_are_locked_and_seen_only_here(): void
    {
        $repair = $this->repair();
        $this->post(route('panel.rent_repairs.photo.add', $repair), ['photo' => UploadedFile::fake()->image('a.png', 600, 400), 'photo_kind' => 'before'])->assertRedirect()->assertSessionHasNoErrors();
        $photo = RentRepairPhoto::query()->sole();
        $this->assertStringStartsNotWith("\xFF\xD8", (string) Receipts::disk()->get($photo->path));
        $url = route('panel.rent_repairs.photo', [$repair, $photo]);
        $this->get(route('panel.rent_repairs.show', $repair))->assertOk()->assertSee($url)->assertDontSee($photo->path);
        $this->assertStringStartsWith("\xFF\xD8", (string) $this->get($url)->assertOk()->getContent());
        $this->post(route('panel.rent_repairs.photo.add', $repair), ['photo' => UploadedFile::fake()->create('a.txt', 2), 'photo_kind' => 'before'])->assertSessionHasErrors('photo');
        $this->signInOwner('landlord');
        $this->get($url)->assertNotFound();
        $this->asRentOwner();
        $this->delete(route('panel.rent_repairs.photo.remove', [$repair, $photo]))->assertRedirect();
        Receipts::disk()->assertMissing($photo->path);
    }

    public function test_words_and_sums_are_encrypted_and_not_in_the_log(): void
    {
        $repair = $this->repair(['payer' => 'tenant', 'tenant_paisa' => 76543_00]);
        Repairs::update($repair, ['place' => $this->id(), 'kind' => 'water', 'words' => 'আরেক গোপন কথা', 'asked_on' => '2026-12-20', 'state' => 'open', 'payer' => 'tenant', 'tenant_paisa' => 76544_00]);
        $all = Ids::without(json_encode([DB::table('rent_repairs')->get(), DB::table('audit_logs')->where('event', 'like', 'home.rent.repair%')->get(), DB::table('notifications')->get()], JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('গোপন', $all);
        $this->assertStringNotContainsString('7654', $all);
        $this->assertSame(76544_00, $repair->fresh()->content()['tenant_paisa']);
    }

    public function test_who_may_do_what(): void
    {
        $repair = $this->repair(['payer' => 'tenant']);
        $mine = $this->cost($repair, 300);
        // A caretaker writes repairs and costs; no names of tenants, no profit, no taxes, not the entries of others.
        $this->asRentStaff(['home.rent.unit.view', 'home.rent.repair.view', 'home.rent.repair.record']);
        $this->get('/panel/rent_repairs/'.$repair->getKey())->assertOk()->assertDontSee('মালেকা বানু')->assertDontSee(route('panel.rent_costs.edit', $mine));
        $this->get('/panel/rent_repairs/create')->assertOk()->assertDontSee('মালেকা বানু');
        $this->get('/panel/rent_repairs')->assertOk()->assertDontSee(route('panel.rent_profit.index'))->assertDontSee(route('panel.rent_taxes.index'));
        $this->get('/panel/rent_profit')->assertForbidden();
        $this->get('/panel/rent_taxes')->assertForbidden();
        $this->post(route('panel.rent_costs.undo', $mine), ['why' => 'wrong'])->assertSessionHasErrors('form');
        $this->post('/panel/rent_costs', ['form_key' => (string) Str::uuid(), 'sum' => '50', 'kind' => 'cleaning', 'place' => (string) $this->house->getKey(), 'day' => '2026-12-25', 'account_id' => $this->cash()])->assertSessionHasNoErrors()->assertRedirect();
        $own = Voucher::query()->where('total_paisa', 50_00)->sole();
        $this->post(route('panel.rent_costs.undo', $own), ['why' => 'wrong'])->assertSessionHasNoErrors();
        $this->assertFalse($own->fresh()->isPosted());
        $this->get('/panel/rent_costs/print?export=xlsx')->assertForbidden();

        $this->asRentStaff(['home.rent.repair.view']);
        $this->get('/panel/rent_repairs')->assertOk()->assertDontSee(route('panel.rent_repairs.create'));
        $this->get('/panel/rent_repairs/create')->assertForbidden();
        $this->post('/panel/rent_repairs', [])->assertForbidden();
        $this->post('/panel/rent_costs', [])->assertForbidden();
        $this->asRentStaff(['home.rent.unit.view']);
        $this->get('/panel/rent_repairs')->assertForbidden();

        // Somebody else's.
        $this->signInOwner('landlord');
        foreach (['/panel/rent_repairs/'.$repair->getKey(), '/panel/rent_repairs/'.$repair->getKey().'/edit', '/panel/rent_costs/'.$mine->getKey().'/edit', '/panel/rent_costs/'.$mine->getKey().'/receipt'] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post('/panel/rent_costs', ['form_key' => (string) Str::uuid(), 'sum' => '50', 'repair' => (string) $repair->getKey(), 'day' => '2026-12-25', 'account_id' => $this->cash()])->assertNotFound();
    }

    public function test_every_page_in_english_and_empty(): void
    {
        $repair = $this->repair(['payer' => 'tenant', 'state' => 'done']);
        $cost = $this->cost($repair, 300);
        Tenancies::leave($this->tenancy, '2026-12-24', null);
        $this->withSession(['locale' => 'en']);

        foreach (['/panel/rent_repairs', '/panel/rent_repairs?state=done&house='.$this->house->getKey(), '/panel/rent_repairs/create?place='.$this->id(), '/panel/rent_repairs/'.$repair->getKey(), '/panel/rent_repairs/'.$repair->getKey().'/edit', '/panel/rent_costs', '/panel/rent_costs/create', '/panel/rent_costs/create?repair='.$repair->getKey(), '/panel/rent_costs/'.$cost->getKey().'/edit', '/panel/rent_costs/print'] as $url) {
            $text = strip_tags((string) $this->get($url)->assertOk()->getContent());
            $this->assertDoesNotMatchRegularExpression('/\b(rent_repairs|rent_costs|rent_houses|rent_tenants)\.[a-z_]+/', $text, $url);
            $this->assertStringNotContainsString('01711000811', $text);
        }

        $this->signInOwner('landlord');
        foreach (['/panel/rent_repairs', '/panel/rent_costs', '/panel/rent_costs/print'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/panel/rent_repairs/create')->assertRedirect('/panel/rent_houses/create');
        $this->get('/panel/rent_costs/create')->assertRedirect('/panel/rent_houses/create');

        foreach (['rent_repairs', 'rent_costs'] as $file) {
            $keys = fn (string $l) => array_keys(Arr::dot(require app_path("Modules/RentRepairs/lang/$l/$file.php")));
            $this->assertSame($keys('bn'), $keys('en'), $file);
        }
        $this->signInOwner('farm');
        $this->assertContains($this->get('/panel/rent_repairs')->getStatusCode(), [302, 403, 404]);
    }
}
