<?php

namespace App\Modules\RentTerms\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Documents\Support\ExpiryReminders;
use App\Modules\Home\Tests\Ids;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Tests\RentSetup;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentTerms\Models\RentAgreement;
use App\Modules\RentTerms\Support\Agreements;
use App\Modules\RentTerms\Support\TermNews;
use App\Modules\Tenants\Database\Seeders\RentDemoSeeder;
use App\Modules\Tenants\Support\Tenancies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55.02 Agreements: writing one, the next term, rises that only the landlord confirms, the end, notices, privacy and permissions. Added by hand (batch 34). */
class AgreementsTest extends TestCase
{
    use RefreshDatabase;
    use RentSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRent();
    }

    /** @param callable(): mixed $do */
    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (RentException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());
        }
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['tenancy' => (string) $this->tenancy->getKey(), 'starts_on' => '2026-06-01', 'ends_on' => '2027-02-10', 'rent' => '৯,৩৭৫', 'due_day' => '১০', 'advance' => '২০০০০', 'rise_kind' => 'percent', 'rise' => '১০', 'rise_every' => '১২', 'pays' => 'বিদ্যুৎ ভাড়াটিয়া', 'words' => 'ছাদে গাছ রাখা যাবে', 'notice' => '২', 'form_key' => (string) Str::uuid()];
    }

    /** @param array<string, mixed> $more */
    private function agree(array $more = []): RentAgreement
    {
        return Agreements::write($this->tenancy, $more + ['starts_on' => '2026-06-01', 'ends_on' => null, 'rent' => 9375_00, 'due_day' => 10, 'rise_kind' => 'percent', 'rise' => 10.0, 'rise_every' => 12], $this->rentUserId);
    }

    public function test_the_form_writes_the_agreement_with_bangla_digits_and_what_stood_before(): void
    {
        $this->get('/panel/rent_agreements')->assertOk()->assertSee(__('rent_agreements.without'))->assertSee('মালেকা বানু');
        $this->get('/panel/rent_agreements/create')->assertOk()->assertSee('মালেকা বানু');
        $this->get('/panel/rent_agreements/create?tenancy='.$this->tenancy->getKey())->assertOk()->assertSee(__('rent_agreements.before.title'));
        $form = $this->form(['before_advance' => '১৮০০০', 'before_due' => '৫০০.৫০']);
        $this->post('/panel/rent_agreements', $form)->assertSessionHasNoErrors()->assertRedirect();
        $row = RentAgreement::query()->firstOrFail();
        $this->assertSame([9375_00, 10, 20000_00, 'percent', 12, 2], [$row->content()['rent'], $row->content()['due_day'], $row->content()['advance'], $row->content()['rise_kind'], $row->content()['rise_every'], $row->content()['notice']]);
        $this->assertSame('2027-06-01', $row->rise_on->toDateString());
        $this->assertSame([18000_00, 500_50], [RentBooks::advance($this->tenancy), RentBooks::due($this->tenancy)]);
        // Sent twice: once.
        $this->post('/panel/rent_agreements', $form)->assertRedirect('/panel/rent_agreements/'.$row->getKey());
        $this->assertSame([1, 1], [RentAgreement::query()->count(), Voucher::query()->count()]);
        $this->post('/panel/rent_agreements', $this->form())->assertSessionHasErrors('form');
        $this->get('/panel/rent_agreements/create?tenancy='.$this->tenancy->getKey())->assertRedirect('/panel/rent_agreements/'.$row->getKey());
        $this->get('/panel/rent_agreements/'.$row->getKey())->assertOk()->assertSee('৳৯,৩৭৫')->assertSee('ছাদে গাছ রাখা যাবে')->assertSee(__('rent_agreements.law.advance'))->assertSee(__('rent_agreements.law.rise'))->assertSee('kind=rent_agreement', false)->assertSee('until=2027-02-10', false);
        $this->get('/panel/rent_agreements/'.$row->getKey().'/paper')->assertOk()->assertSee(__('rent_agreements.paper.no_deed'))->assertSee(__('rent_agreements.paper.sign_tenant'));
        $this->get('/panel/rent_agreements/'.$row->getKey().'/edit')->assertOk()->assertSee('৯৩৭৫')->assertSee('2027-06');
        $this->get('/panel/rent_agreements?q=A1')->assertOk()->assertSee('মালেকা');
        $this->get('/panel/rent_agreements/print')->assertOk()->assertSee('মালেকা')->assertDontSee('ছাদে গাছ');
        $this->assertStringContainsString('spreadsheet', (string) $this->get('/panel/rent_agreements/print?export=xlsx')->assertOk()->headers->get('content-type'));
    }

    public function test_wrong_forms_are_refused(): void
    {
        $go = fn (array $more, string $field) => $this->post('/panel/rent_agreements', $this->form($more))->assertSessionHasErrors($field);
        $go(['rent' => ''], 'rent');
        $go(['rent' => '0'], 'rent');
        $go(['due_day' => '29'], 'due_day');
        $go(['ends_on' => '2026-05-01'], 'ends_on');
        $go(['starts_on' => '2026-05-31'], 'starts_on');
        $go(['starts_on' => '2028-01-01', 'ends_on' => null], 'starts_on');
        $go(['rise' => '101'], 'rise');
        $go(['rise' => ''], 'rise');
        $go(['words' => ['a']], 'words');
        $go(['rise_on' => '2027-13'], 'rise_on');
        $this->assertSame(0, RentAgreement::query()->count());
        $this->post('/panel/rent_agreements', $this->form(['tenancy' => (string) Str::uuid()]))->assertNotFound();
    }

    public function test_the_rent_of_a_day_and_rises_that_only_the_landlord_confirms(): void
    {
        $this->assertNull(Agreements::rentOn($this->tenancy, '2026-12-01'));
        $row = $this->agree(['rise_on' => '2027-01']);
        $this->assertNull(Agreements::on($this->tenancy, '2026-05-31'));
        $this->assertSame(['month' => '2027-01-01', 'from' => 9375_00, 'to' => 10313_00], Agreements::riseDue($row));
        // Nothing rises by itself.
        $this->assertSame(9375_00, Agreements::rentOn($this->tenancy, '2027-03-01'));
        $this->get('/panel/rent_agreements/'.$row->getKey())->assertOk()->assertSee(__('rent_agreements.rise.skip'))->assertSee('১০৩১৩');
        $this->post('/panel/rent_agreements/'.$row->getKey().'/rent', ['rent' => '১০৩০০', 'month' => '2027-01'])->assertSessionHasNoErrors();
        $this->post('/panel/rent_agreements/'.$row->getKey().'/rent', ['rent' => '১০৩০০', 'month' => '2027-01'])->assertSessionHasNoErrors();
        $row = $row->fresh();
        $this->assertSame([1, '2028-01-01', null], [$row->rents->count(), $row->rise_on->toDateString(), Agreements::riseDue($row)]);
        $this->assertSame([9375_00, 10300_00, 10300_00], [Agreements::rentOn($this->tenancy, '2026-12-31'), Agreements::rentOn($this->tenancy, '2027-01-01'), Agreements::rentOn($this->tenancy, '2027-06-15')]);
        $this->refused('month_there', fn () => Agreements::raise($row, 11000_00, '2027-01', $this->rentUserId));
        $this->refused('month_later', fn () => Agreements::raise($row, 11000_00, '2028-01', $this->rentUserId));
        $this->delete('/panel/rent_agreements/'.$row->getKey().'/rent/'.$row->rents->first()->getKey())->assertSessionHasNoErrors();
        $this->assertSame(['2027-01-01', 9375_00], [$row->fresh()->rise_on->toDateString(), Agreements::rentOn($this->tenancy, '2027-01-01')]);
        $this->post('/panel/rent_agreements/'.$row->getKey().'/rent', ['skip' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['2028-01-01', 9375_00], [$row->fresh()->rise_on->toDateString(), Agreements::rentOn($this->tenancy, '2027-06-01')]);
        $this->post('/panel/rent_agreements/'.$row->getKey().'/rent', ['rent' => 'abc', 'month' => '2027-02'])->assertSessionHasErrors('rent');
    }

    public function test_a_rise_in_taka_and_a_start_years_ago(): void
    {
        Tenancies::change($this->tenancy, ['from' => '2023-03-15']);
        $row = $this->agree(['starts_on' => '2023-03-15', 'rise_kind' => 'taka', 'rise' => 500_00, 'rise_every' => 24]);
        // The rounds that are over are not asked for again.
        $this->assertSame('2027-03-01', $row->rise_on->toDateString());
        $this->assertSame(9875_00, Agreements::risen($row, 9375_00));
        $this->assertSame([], Agreements::hints($row));
    }

    public function test_the_next_term_closes_the_one_before(): void
    {
        $row = $this->agree(['ends_on' => '2027-01-31']);
        $this->get('/panel/rent_agreements')->assertOk()->assertSee(__('rent_agreements.ending.title'));
        $this->get('/panel/rent_agreements/'.$row->getKey().'/renew')->assertOk()->assertSee('2027-02-01')->assertSee('2027-09-30');
        $form = $this->form(['starts_on' => '2027-02-01', 'ends_on' => '2028-01-31', 'rent' => '10000']);
        $this->post('/panel/rent_agreements/'.$row->getKey().'/renew', $form)->assertSessionHasNoErrors();
        $this->post('/panel/rent_agreements/'.$row->getKey().'/renew', $form)->assertSessionHasNoErrors();
        $this->assertSame(['closed', '2027-01-31', 2], [$row->fresh()->status, $row->fresh()->closed_on->toDateString(), RentAgreement::query()->count()]);
        $this->assertSame([9375_00, 10000_00], [Agreements::rentOn($this->tenancy, '2027-01-31'), Agreements::rentOn($this->tenancy, '2027-02-01')]);
        $new = Agreements::latest($this->tenancy);
        $this->refused('followed', fn () => Agreements::reopen($row));
        $this->refused('followed', fn () => Agreements::remove($row));
        $this->refused('before_in', fn () => Agreements::change($new, ['starts_on' => '2026-01-01', 'ends_on' => null]));
        $this->refused('over_lap', fn () => Agreements::change($new, ['starts_on' => '2027-01-15']));
        // Removed: the one before holds again.
        $this->delete('/panel/rent_agreements/'.$new->getKey())->assertSessionHasNoErrors();
        $this->assertSame(['open', null], [$row->fresh()->status, $row->fresh()->closed_on]);
        // The last day over and nothing written: the same terms go on.
        $this->assertSame(9375_00, Agreements::rentOn($this->tenancy, '2027-05-01'));
        $this->post('/panel/rent_agreements/'.$row->getKey().'/end', ['day' => '2026-12-31'])->assertSessionHasNoErrors();
        $this->assertNull(Agreements::rentOn($this->tenancy, '2027-05-01'));
        $this->get('/panel/rent_agreements/'.$row->getKey())->assertOk()->assertSee(__('rent_agreements.reopen'));
        $this->post('/panel/rent_agreements/'.$row->getKey().'/reopen')->assertSessionHasNoErrors();
        $this->assertTrue($row->fresh()->isOpen());
        $this->refused('end_before', fn () => Agreements::end($row, '2026-01-01'));
    }

    public function test_notices_go_once_for_each_step_and_name_nobody(): void
    {
        $row = $this->agree(['ends_on' => '2027-02-10', 'rise_on' => '2027-01']);
        $this->assertSame(2, TermNews::run());
        $this->assertSame(0, TermNews::run());
        $texts = fn () => Notification::query()->withoutGlobalScopes()->whereIn('type', ['rent.term', 'rent.rise'])->get();
        $this->assertSame(['rent.rise', 'rent.term'], $texts()->where('channel', 'in_app')->pluck('type')->sort()->values()->all());
        $this->assertStringNotContainsString('মালেকা', $texts()->toJson(JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('9375', Ids::without($texts()->toJson()));
        Carbon::setTestNow(Carbon::parse('2027-01-12 09:20', 'Asia/Dhaka')->utc());
        $this->assertSame(1, TermNews::run());
        Carbon::setTestNow(Carbon::parse('2027-02-05 09:20', 'Asia/Dhaka')->utc());
        $this->assertSame([1, 0], [TermNews::run(), TermNews::run()]);
        // Somebody who left is not told of.
        $row->forceFill(['told_step' => null])->save();
        Tenancies::leave($this->tenancy, '2027-02-01', null);
        $this->assertSame(0, TermNews::run());
    }

    public function test_the_deed_in_m34_is_not_told_of_a_second_time(): void
    {
        $this->agree(['ends_on' => '2027-01-20']);
        $add = fn (string $kind, string $until) => DB::table('documents')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->rent->getKey(), 'documentable_type' => 'party', 'documentable_id' => $this->tenancy->party_id, 'kind' => $kind, 'title' => 'x', 'file_path' => '', 'mime' => '', 'size_bytes' => 0, 'expires_on' => $until, 'expiry_watch' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $add('rent_agreement', '2027-01-20');
        $this->assertSame(0, ExpiryReminders::run()['papers']);
        $add('rent_agreement', '2027-01-15');
        $this->assertSame(1, ExpiryReminders::run()['papers']);
        $this->get('/panel/documents/create?owner=party:'.$this->tenancy->party_id.'&kind=rent_agreement&until=2027-01-20')->assertOk()->assertSee('2027-01-20');
    }

    public function test_nothing_of_it_stands_in_plain_text(): void
    {
        $this->post('/panel/rent_agreements', $this->form(['rise_on' => '2027-01']))->assertSessionHasNoErrors();
        $row = RentAgreement::query()->firstOrFail();
        $this->post('/panel/rent_agreements/'.$row->getKey().'/rent', ['rent' => '10313', 'month' => '2027-01'])->assertSessionHasNoErrors();
        $kept = Ids::without(json_encode([DB::table('rent_agreements')->get(), DB::table('rent_agreement_rents')->get(), AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'home.rent.agreement.%')->get()], JSON_UNESCAPED_UNICODE));

        foreach (['9375', '10313', 'ছাদে', 'বিদ্যুৎ', 'মালেকা'] as $word) {
            $this->assertStringNotContainsString($word, $kept);
        }

        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'home.rent.agreement.%')->count());
    }

    public function test_who_may_see_and_write(): void
    {
        $row = $this->agree();
        $this->asRentStaff(['home.rent.tenant.view', 'home.rent.bill.view', 'home.rent.bill.record']);
        $this->get('/panel/rent_agreements')->assertForbidden();
        $this->get('/panel/rent_agreements/'.$row->getKey())->assertForbidden();
        $this->get('/panel/rent_agreements/'.$row->getKey().'/paper')->assertForbidden();
        $this->asRentStaff(['home.rent.agreement.view']);
        $this->get('/panel/rent_agreements/'.$row->getKey())->assertOk()->assertDontSee(__('rent_agreements.wrong'))->assertDontSee('/edit"', false);
        $this->get('/panel/rent_agreements/create')->assertForbidden();
        $this->post('/panel/rent_agreements/'.$row->getKey().'/rent', ['skip' => '1'])->assertForbidden();
        // Who writes agreements but not advances writes nothing into the books.
        $this->asRentOwner();
        Agreements::remove($row);
        $this->asRentStaff(['home.rent.agreement.view', 'home.rent.agreement.manage']);
        $this->get('/panel/rent_agreements/create?tenancy='.$this->tenancy->getKey())->assertOk()->assertDontSee(__('rent_agreements.before.title'));
        $this->post('/panel/rent_agreements', $this->form(['before_advance' => '5000']))->assertSessionHasNoErrors();
        $this->assertSame(0, Voucher::query()->count());
        // Another landlord does not see it.
        $id = RentAgreement::query()->firstOrFail()->getKey();
        ['user' => $other, 'business' => $b] = $this->signInOwner('landlord');
        $this->openBusinessAs($other, $b);
        $this->get('/panel/rent_agreements/'.$id)->assertNotFound();
        $this->get('/panel/rent_agreements/create?tenancy='.$this->tenancy->getKey())->assertOk()->assertDontSee('মালেকা');
    }

    public function test_every_page_in_english(): void
    {
        $row = $this->agree(['ends_on' => '2027-01-20', 'rise_on' => '2027-01', 'advance' => 20000_00]);
        $this->withSession(['locale' => 'en']);

        foreach (['', '/create', '/print', '/'.$row->getKey(), '/'.$row->getKey().'/edit', '/'.$row->getKey().'/renew', '/'.$row->getKey().'/paper'] as $path) {
            $html = (string) $this->get('/panel/rent_agreements'.$path)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(?<!panel\.)rent_(advances|agreements|tenants)\.[a-z]+/', $html, $path);
            $this->assertStringContainsString('lang="en"', $html);
        }
    }

    public function test_a_closed_account_and_a_copy_of_the_own_data(): void
    {
        $row = $this->agree(['words' => 'ছাদে গাছ']);
        Agreements::raise($row, 10000_00, '2027-01', $this->rentUserId);
        $set = collect(ExportSets::business($this->rent)['sets'])->firstWhere('key', 'rent_agreements');
        $this->assertContains('data_enc', $set['columns']);
        $this->assertContains('rent_agreements.data', config('hisabdali.data_exports.reveal.business'));
        DB::table('businesses')->where('id', $this->rent->getKey())->update(['status' => 'closed']);
        Tenancies::forget($this->rentUserId);
        $this->assertSame([0, 0], [DB::table('rent_agreements')->count(), DB::table('rent_agreement_rents')->count()]);
    }

    public function test_the_demo_has_a_term_that_ends_and_a_rise(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(RentDemoSeeder::class);
        $this->seed(RentDemoSeeder::class);
        $demo = RentDemoSeeder::business();
        $all = Agreements::open($demo);
        $this->assertSame([5, 1, 1], [$all->count(), $all->filter(fn ($a) => Agreements::isEnding($a))->count(), $all->filter(fn ($a) => Agreements::riseDue($a) !== null)->count()]);
        // Bills of the other parts may take their month from the shop's advance.
        $this->assertGreaterThan(60000_00, array_sum(RentBooks::advances($demo)));
    }
}
