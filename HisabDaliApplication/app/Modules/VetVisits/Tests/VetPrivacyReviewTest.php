<?php

namespace App\Modules\VetVisits\Tests;

use App\Models\BusinessModule;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\VetAnimals\Support\Animals;
use App\Modules\VetVaccines\Support\Consents;
use App\Modules\VetVaccines\Support\Vaccines;
use App\Modules\VetVaccines\Support\VaccineSms;
use App\Modules\VetVisits\Support\VisitBills;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Routing\Route as OneRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M78 Review of privacy, walls and permissions of a vet clinic: every route from outside, ids of another clinic in the forms, the vet's notes and the numbers of owners only where they belong. Everything is invented. Added by hand (batch 45). */
class VetPrivacyReviewTest extends TestCase
{
    use RefreshDatabase;
    use VetSetup;

    private const MOBILE = '01711000005';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpVet();
    }

    /** A clinic in which everything happened once. @return array<string, string> ids by the names in the addresses */
    private function filled(): array
    {
        $cow = $this->animal('নমুনা রহিম', ['owner_mobile' => self::MOBILE, 'name' => 'লালী', 'note' => 'গোপন নোট']);
        $fee = $this->fee('clinic', 300);
        $visit = $this->visit($cow, ['says' => 'গোপন কথা', 'found' => 'গোপন রোগ', 'treatment' => 'গোপন চিকিৎসা']);
        $goods = $this->medicine('নমুনা টিকা', kind: 'vaccine');
        $given = Vaccines::give($this->clinic, ['form_key' => (string) Str::uuid(), 'animals' => [(string) $cow->getKey()], 'stock' => 'lot:'.DB::table('lots')->where('item_id', $goods->getKey())->value('id'), 'given_on' => '2027-01-12', 'next_on' => '2027-01-13', 'note' => 'গোপন নোট'], $this->by())->first();
        VisitBills::write($visit, ['form_key' => (string) Str::uuid(), 'fees' => [['kind' => 'clinic', 'qty' => '1', 'paisa' => 30000]], 'pay' => 'due'], $this->by());
        SmsWallet::credit($this->clinic, 50, 'purchase');
        Consents::set($this->clinic, (string) $cow->party_id, true, $this->by());
        VaccineSms::sendTo($this->clinic, (string) $cow->party_id, '2027-01-13', $this->by());
        $kind = \App\Modules\VetVaccines\Support\Kinds::save($this->clinic, null, ['name' => 'নমুনা টিকা', 'species' => 'cow', 'again_n' => 6, 'again_unit' => 'month']);

        return ['vetAnimal' => (string) $cow->getKey(), 'animal' => (string) $cow->getKey(), 'vetVisit' => (string) $visit->getKey(), 'vetFee' => (string) $fee->getKey(), 'vaccine' => (string) $given->getKey(), 'party' => (string) $cow->party_id, 'vetVaccineKind' => (string) $kind->getKey(), 'draft' => 'x'];
    }

    /** @return list<OneRoute> */
    private function routes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (OneRoute $r) => str_starts_with((string) $r->getName(), 'panel.vet_')));
    }

    /** @param list<OneRoute> $routes @param array<string, string> $ids @return array<string, int> "POST name" => status */
    private function send(array $routes, array $ids): array
    {
        $out = [];

        foreach ($routes as $r) {
            $with = array_map(fn (string $p) => $ids[$p] ?? (string) Str::uuid(), array_combine($r->parameterNames(), $r->parameterNames()));
            $method = $r->methods()[0];
            $out[$method.' '.$r->getName()] = $this->call($method, route($r->getName(), $with, false), ['yes' => '0', 'day' => '2027-01-13', 'to' => 'done', 'state' => 'dead', 'due_on' => '2027-02-01', 'name' => 'xyz', 'form_key' => (string) Str::uuid()])->getStatusCode();
        }

        return $out;
    }

    private function state(): string
    {
        return collect(['vet_animals', 'vet_visits', 'vet_visit_animals', 'vet_visit_medicines', 'vet_fees', 'vet_bills', 'vet_vaccines', 'vet_vaccine_kinds', 'vet_consents', 'vet_messages', 'vouchers', 'sms_messages', 'parties', 'schedules'])
            ->map(fn (string $t) => (string) DB::table($t)->where('business_id', $this->clinic->getKey())->selectRaw("md5(coalesce(string_agg({$t}::text, ',' order by id), '')) as h")->value('h'))->implode('|');
    }

    public function test_no_route_opens_for_another_clinic_or_without_a_key_or_with_the_module_off(): void
    {
        $ids = $this->filled();
        $routes = $this->routes();
        $this->assertGreaterThan(50, count($routes));
        $was = $this->state();
        $this->signInOwner('vet');

        // Drafts are of nobody.
        foreach ($this->send(array_values(array_filter($routes, fn (OneRoute $r) => $r->parameterNames() !== [] && ! str_contains((string) $r->getName(), 'draft'))), $ids) as $what => $status) {
            // Told, sent, not told and a sale without a line answer with a line on the page; nothing is changed (below).
            $this->assertContains($status, preg_match('/vet_(sms\.(send|told|untold)|vaccines\.sell\.store)$/', $what) === 1 ? [302] : [404], $what);
        }

        $this->assertSame($was, $this->state());
        $this->asVetStaff('data_entry', without: array_values(preg_grep('/^health\./', array_keys(Permissions::all()))));

        foreach ($this->send($routes, $ids) as $what => $status) {
            $this->assertSame(403, $status, $what);
        }

        // A viewer reads, and writes nothing.
        $this->asVetStaff('viewer');

        foreach ($this->send($routes, $ids) as $what => $status) {
            str_starts_with($what, 'GET') || $this->assertSame(403, $status, $what);
            preg_match('/vet_(fees|sms|report\.index|visits\.settings)|\.(create|edit|bill|sell)$/', $what) !== 1 || $this->assertSame(403, $status, $what);
        }

        $this->actingAs($this->vet, 'web');
        $this->freshAccess();
        $this->openBusinessAs($this->vet, $this->clinic);
        BusinessModule::query()->updateOrCreate(['business_id' => $this->clinic->getKey(), 'module' => 'M78'], ['enabled' => false]);
        ModuleSwitch::flush();
        $this->freshAccess();

        foreach ($this->send($routes, $ids) as $what => $status) {
            $this->assertContains($status, [403, 404, 302], $what);
        }

        $this->assertSame($was, $this->state());
    }

    public function test_ids_of_another_clinic_in_the_fields_of_the_forms(): void
    {
        $ids = $this->filled();
        $theirItem = (string) DB::table('items')->where('name', 'নমুনা টিকা')->value('id');
        $theirLot = (string) DB::table('lots')->where('item_id', $theirItem)->value('id');
        $till = $this->till();
        $was = $this->state();

        ['user' => $me, 'business' => $mine] = $this->signInOwner('vet');
        \App\Modules\Ledger\Support\BusinessBooks::setUp($mine);
        $goat = Animals::save($mine, null, ['form_key' => (string) Str::uuid(), 'owner_name' => 'নিজের মালিক', 'species' => 'goat', 'count' => 1], (string) $me->getKey());
        $key = fn () => ['form_key' => (string) Str::uuid()];
        $this->post(route('panel.vet_animals.store'), $key() + ['party_id' => $ids['party'], 'species' => 'cow', 'count' => '1'])->assertSessionHasErrors('party_id');
        $this->put(route('panel.vet_animals.update', $goat), ['party_id' => $ids['party'], 'species' => 'goat', 'count' => '1'])->assertSessionHasErrors('party_id');
        $visit = ['day' => '2027-01-12', 'place' => 'clinic'];
        $this->post(route('panel.vet_visits.store'), $key() + $visit + ['animals' => [$ids['vetAnimal']]])->assertSessionHasErrors('animals');
        $this->post(route('panel.vet_visits.store'), $key() + $visit + ['animals' => [(string) $goat->getKey()]])->assertSessionHasNoErrors();
        $own = DB::table('vet_visits')->where('business_id', $mine->getKey())->value('id');
        $bill = fn (array $more) => $this->post(route('panel.vet_visits.bill.store', $own), $more + $key() + ['pay' => 'due', 'fees' => [['kind' => 'clinic', 'qty' => '1', 'rate' => '100']]]);
        $bill(['goods' => [['item_id' => $theirItem, 'qty' => '1', 'rate' => '10']]])->assertSessionHasErrors();
        $bill(['goods' => [['item_id' => $theirItem, 'vaccine_id' => $ids['vaccine'], 'lot_id' => $theirLot, 'qty' => '1', 'rate' => '10']]])->assertSessionHasErrors();
        $bill(['pay' => 'now', 'account_id' => $till])->assertSessionHasErrors('account_id');
        $give = ['animals' => [(string) $goat->getKey()], 'given_on' => '2027-01-12', 'name' => 'নমুনা'];
        $this->post(route('panel.vet_vaccines.store'), $key() + ['animals' => [$ids['vetAnimal']]] + $give)->assertSessionHasErrors('animals');
        $this->post(route('panel.vet_vaccines.store'), $key() + $give + ['stock' => 'lot:'.$theirLot])->assertSessionHasErrors('stock');
        $this->post(route('panel.vet_vaccines.store'), $key() + $give + ['stock' => 'item:'.$theirItem])->assertSessionHasErrors('stock');
        $this->post(route('panel.vet_vaccines.store'), $key() + $give + ['visit_id' => $ids['vetVisit']])->assertSessionHasErrors('visit_id');
        $this->post(route('panel.vet_vaccines.store'), $key() + $give + ['planned' => (string) DB::table('vet_vaccines')->where('state', 'planned')->value('id')])->assertSessionHasErrors('animals');

        foreach ([['vet_visits.create', ['owner' => $ids['party'], 'animal' => $ids['vetAnimal']]], ['vet_visits.create', ['after' => $ids['vetVisit']]], ['vet_animals.create', ['party' => $ids['party']]], ['vet_vaccines.create', ['animal' => $ids['vetAnimal']]], ['vet_vaccines.create', ['visit' => $ids['vetVisit']]], ['vet_animals.index', ['q' => 'রহিম']], ['vet_animals.create', ['q' => self::MOBILE]]] as [$page, $with]) {
            $this->assertStringNotContainsString('নমুনা রহিম', (string) $this->get(route('panel.'.$page, $with))->getContent(), $page.json_encode($with));
        }

        $this->assertSame($was, $this->state());
        $this->assertSame([0, 0], [DB::table('vet_bills')->where('business_id', $mine->getKey())->count(), DB::table('vet_vaccines')->where('business_id', $mine->getKey())->count()]);
    }

    public function test_the_words_of_the_vet_stand_only_in_the_visit(): void
    {
        $ids = $this->filled();
        $this->put(route('panel.vet_visits.update', $ids['vetVisit']), ['day' => '2027-01-12', 'place' => 'clinic', 'animals' => [$ids['vetAnimal']], 'says' => 'গোপন কথা ২', 'found' => 'গোপন রোগ'])->assertSessionHasNoErrors();
        $this->put(route('panel.vet_animals.update', $ids['vetAnimal']), ['species' => 'cow', 'count' => '1', 'name' => 'লালী', 'note' => 'গোপন নোট ২'])->assertSessionHasNoErrors();
        \App\Modules\VetVaccines\Support\VaccineNews::run('2027-01-13');

        foreach (['audit_logs', 'notifications', 'sms_messages', 'vouchers', 'voucher_lines', 'ledger_entries', 'ledger_lines', 'schedules', 'schedule_occurrences', 'vet_messages', 'vet_consents'] as $table) {
            $all = (string) DB::table($table)->selectRaw("coalesce(string_agg(to_jsonb({$table})::text, ' '), '') as t")->value('t');
            $this->assertStringNotContainsString('গোপন', $all, $table);
            in_array($table, ['sms_messages'], true) || $this->assertStringNotContainsString('1711000005', $all, $table);
        }

        // The SMS and the notice name neither a vaccine nor the owner.
        $said = SmsMessage::query()->pluck('body')->implode(' ').DB::table('notifications')->selectRaw("coalesce(string_agg(notifications::text, ' '), '') as t")->value('t');
        $this->assertGreaterThan(0, DB::table('notifications')->where('type', 'vet.vaccine_day')->count());

        foreach (['নমুনা টিকা', 'রহিম', 'লালী'] as $word) {
            $this->assertStringNotContainsString($word, $said);
        }

        // Who sees no visits reads no word of them on the page of the animal.
        $this->asVetStaff('manager', without: ['health.vet.visit.view', 'health.vet.visit.record', 'health.vet.fee.manage']);
        $page = (string) $this->get(route('panel.vet_animals.show', $ids['vetAnimal']))->assertOk()->getContent();
        $this->assertStringNotContainsString('গোপন রোগ', $page);
        $this->assertStringNotContainsString('গোপন কথা', $page);
        $this->get(route('panel.vet_visits.show', $ids['vetVisit']))->assertForbidden();
    }

    public function test_an_sms_that_broke_leaves_no_number_in_the_log(): void
    {
        $cow = $this->animal('নমুনা রহিম', ['owner_mobile' => self::MOBILE]);
        Vaccines::give($this->clinic, ['form_key' => (string) Str::uuid(), 'animals' => [(string) $cow->getKey()], 'name' => 'নমুনা টিকা', 'given_on' => '2027-01-12', 'next_on' => '2027-01-13'], $this->by());
        Consents::set($this->clinic, (string) $cow->party_id, true, $this->by());
        SmsWallet::credit($this->clinic, 50, 'purchase');
        $lines = [];
        Event::listen(MessageLogged::class, function (MessageLogged $m) use (&$lines) {
            $lines[] = $m->message.' '.json_encode($m->context, JSON_UNESCAPED_UNICODE);
        });
        // As a database error does: the values stand in its words.
        SmsMessage::creating(fn (SmsMessage $m) => throw new \RuntimeException('insert into sms_messages ('.$m->mobile.')'));

        try {
            VaccineSms::sendTo($this->clinic, (string) $cow->party_id, '2027-01-13', $this->by());
            $this->fail('It went.');
        } catch (\App\Modules\VetAnimals\Support\VetException $e) {
            $this->assertSame('sms_failed', $e->reason);
        }

        $this->assertNotSame([], $lines);
        $this->assertStringNotContainsString('1711000005', implode("\n", $lines));
    }

    public function test_the_pay_of_staff_stands_in_the_report_only_for_who_may_see_salaries(): void
    {
        $account = fn (string $code) => DB::table('accounts')->where('business_id', $this->clinic->getKey())->where('code', $code)->value('id');

        foreach (['5140' => 4321100, '5290' => 70000] as $code => $paisa) {
            CategoryVouchers::record($this->clinic, 'expense', ['voucher_date' => '2027-01-12', 'lines' => [['account_id' => $account((string) $code), 'amount_paisa' => $paisa]], 'payments' => [['account_id' => $this->till(), 'amount_paisa' => $paisa]]], $this->by());
        }

        $name = (string) DB::table('accounts')->where('id', $account('5140'))->value('name_bn');
        $page = fn () => $this->get(route('panel.vet_report.index', ['period' => 'custom', 'from' => '2027-01-01', 'to' => '2027-01-12']))->assertOk();
        // The owner: wages 43,211 and others 700, 43,911 more than came in.
        $page()->assertSee($name)->assertSee('৪৩,২১১')->assertSee('৪৩,৯১১')->assertDontSee(__('vet_report.no_pay'));

        $this->asVetStaff('manager', without: ['hr.salary.view']);
        $page()->assertSee('৭০০')->assertDontSee($name)->assertDontSee('৪৩,২১১')->assertDontSee('৪৩,৯১১')->assertDontSee(__('vet_report.columns.left'))->assertSee(__('vet_report.no_pay'));
        $this->get(route('panel.vet_report.index', ['period' => 'custom', 'from' => '2027-01-01', 'to' => '2027-01-12', 'export' => 'xlsx']))->assertOk();
    }
}
