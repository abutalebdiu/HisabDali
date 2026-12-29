<?php

namespace App\Modules\WorkWages\Tests;

use App\Models\BusinessModule;
use App\Modules\Hr\Models\Employee;
use App\Modules\Payroll\Support\Structures;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Models\WorkWagePayment;
use App\Modules\WorkWages\Models\WorkWageRate;
use App\Modules\WorkWages\Models\WorkWageRun;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Pays;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Reckon;
use App\Modules\WorkWages\Support\RunMakers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M70.03 The pages: rates, work, attendance, who made it, reckon, pay, slip, taking back, report, and who may see them. Added by hand (batch 42). */
class WorkWagePagesTest extends TestCase
{
    use RefreshDatabase;
    use WorkSetup;

    private const BASE = '/panel/factory_wages';

    public function test_the_whole_way_through_the_pages_with_bangla_digits(): void
    {
        foreach (['', '/work', '/attendance', '/reckon', '/pay', '/rates', '/rates/create', '/report'] as $page) {
            $this->words($this->get(self::BASE.$page));
        }

        $this->post(self::BASE.'/people', ['name' => 'Selim'])->assertSessionHasNoErrors();
        $this->assertSame(3, Employee::query()->count());
        $rate = ['item_id' => $this->goods['bucket'], 'step' => 'Polish', 'basis' => 'piece', 'per_qty' => '১২', 'rate' => '৬০.৫০', 'starts_on' => '2027-01-01'];
        $this->post(self::BASE.'/rates', $rate)->assertRedirect(self::BASE.'/rates')->assertSessionHasNoErrors();
        $row = WorkWageRate::query()->sole();
        $this->assertSame([60_50, '12.000', 'Polish', 'factory'], [$row->rate_paisa, (string) $row->per_qty, $row->step, $row->trade]);
        $this->post(self::BASE.'/rates', ['per_qty' => ''] + $rate)->assertSessionHasErrors('per_qty');
        $this->put(self::BASE.'/rates/'.$row->id, ['rate' => '৬০'] + $rate)->assertSessionHasNoErrors();

        // Who made it: on the form of what was made, and later on a page of its own.
        $order = $this->order('bucket', 240);
        $this->words($this->get('/panel/factory_orders/'.$order->id.'/made'))->assertSee('name="people[0][id]"', false);
        $this->post('/panel/factory_orders/'.$order->id.'/made', ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14', 'good' => '১২০', 'people' => [['id' => (string) $this->karim->id, 'step' => 'Polish', 'share' => '২'], ['id' => (string) $this->rahim->id, 'step' => 'Polish', 'share' => '১'], ['id' => '']]])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame([400_00, 200_00], WorkEntry::query()->orderByDesc('amount_paisa')->pluck('amount_paisa')->all());
        $run = $order->runs()->first();
        $this->words($this->get('/panel/factory_orders/'.$order->id))->assertSee(route('panel.factory_wages.makers', $run), false)->assertSee('Rahim');
        $this->words($this->get(self::BASE.'/makers/'.$run->id));
        $this->post(self::BASE.'/makers/'.$run->id, ['people' => [['id' => (string) $this->karim->id, 'step' => 'Polish', 'share' => '']]])->assertSessionHasNoErrors()->assertRedirect('/panel/factory_orders/'.$order->id);
        $this->post(self::BASE.'/makers/'.$run->id, ['people' => [['id' => (string) $this->karim->id], ['id' => (string) $this->karim->id]]])->assertSessionHasErrors('people');
        $this->assertSame([600_00], WorkEntry::query()->standing()->pluck('amount_paisa')->all());

        // Work without a paper, once for a form; a job without a sum gets it later.
        $work = ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->rahim->id, 'work_day' => '2027-01-13', 'kind' => 'job', 'step' => 'Machine', 'work_words' => 'Cleaned it', 'sum' => ''];
        $this->post(self::BASE.'/work', $work)->assertSessionHasNoErrors();
        $this->post(self::BASE.'/work', $work)->assertSessionHasNoErrors();
        $job = WorkEntry::query()->where('source_type', 'hand')->sole();
        $this->post(self::BASE.'/work', ['form_key' => (string) Str::uuid(), 'kind' => 'piece'] + $work)->assertSessionHasErrors('qty');
        $this->post(self::BASE.'/work/'.$job->id.'/sum', ['amount' => '৩০০'])->assertSessionHasNoErrors();
        $this->assertSame(300_00, $job->fresh()->amount_paisa);
        $this->words($this->get(self::BASE.'/work?order='.$order->operation_id));
        $this->words($this->get(self::BASE));

        // Attendance is HR's own.
        $id = (string) Employee::query()->where('party_id', $this->karim->id)->value('id');
        $this->post(self::BASE.'/attendance', ['day' => '2027-01-14', 'marks' => [$id => 'half']])->assertSessionHasNoErrors();
        $this->assertSame('half', DB::table('hr_attendances')->where('employee_id', $id)->value('mark'));
        $this->words($this->get(self::BASE.'/attendance'))->assertSee('orders['.$this->karim->id.']', false);
        $this->post(self::BASE.'/attendance/order', ['work_day' => '2027-01-14', 'orders' => [(string) $this->karim->id => (string) $order->operation_id]])->assertSessionHasNoErrors();
        $this->post(self::BASE.'/attendance/order', ['work_day' => '2027-01-14', 'orders' => [(string) $this->rahim->id => (string) $order->operation_id]])->assertSessionHasErrors('order');
        $this->words($this->get(self::BASE.'/attendance?month=2027-01'));
        $this->words($this->get(self::BASE))->assertSee(e(route('panel.factory_wages.rates.create', ['basis' => 'day', 'party' => (string) $this->karim->id])), false);

        $this->words($this->get(self::BASE.'/reckon'));
        $rows = [(string) $this->karim->id => ['on' => 1, 'seen' => 600_00, 'add' => '২০', 'add_words' => 'Night'], (string) $this->rahim->id => ['seen' => 300_00]];
        $this->post(self::BASE.'/reckon', ['to' => '2027-01-14', 'form_key' => (string) Str::uuid(), 'rows' => $rows])->assertSessionHasNoErrors();
        $wage = WorkWageRun::query()->sole();
        $this->assertSame([620_00, 600_00], [$wage->total_paisa, $wage->work_paisa]);

        foreach (['', '/reckon', '/pay', '/people/'.$this->karim->id, '/runs/'.$wage->id, '/runs/'.$wage->id.'/slip', '/runs/'.$wage->id.'/slip?paper=thermal80', '/makers/'.$run->id, '/report', '/report?by=good', '/report?by=step', '/report?by=month', '/rates', '/rates/'.$row->id.'/edit'] as $page) {
            $this->words($this->get(self::BASE.$page));
            str_contains($page, 'slip') || $this->english(self::BASE.$page);
        }
        // The titles of orders are kept in Bangla, so none may be open to choose from here.
        DB::table('operations')->update(['status' => 'completed']);
        foreach (['/work', '/attendance?day=2027-01-13', '/attendance?month=2027-01', '/rates/create'] as $page) {
            $this->english(self::BASE.$page);
        }

        $pay = ['account_id' => $this->cash, 'day' => '2027-01-14', 'form_key' => (string) Str::uuid(), 'pay' => [(string) $this->karim->id => ['on' => 1, 'amount' => '৬২০']]];
        $this->post(self::BASE.'/pay', $pay)->assertSessionHasNoErrors();
        $this->post(self::BASE.'/pay', $pay);
        $payment = WorkWagePayment::query()->sole();
        $this->assertSame(0, $this->owedTo($this->karim));
        $this->words($this->get('/panel/vouchers/'.$payment->voucher_id))->assertSee(route('panel.factory_wages.person', $this->karim), false);
        $this->post(self::BASE.'/payments/'.$payment->id.'/undo', ['reason' => 'Written wrongly'])->assertSessionHas('success');
        $this->post(self::BASE.'/runs/'.$wage->id.'/undo', ['reason' => 'Written wrongly'])->assertSessionHas('success');
        $this->assertSame([0, 0], [$this->owedTo($this->karim), $this->net('5140')]);
        $this->post(self::BASE.'/work/'.$job->id.'/drop')->assertSessionHas('success');
        $this->assertFalse($job->fresh()->stands());

        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(self::BASE.'/report?by=person&export='.$format)->assertOk();
        }
    }

    public function test_who_records_production_writes_the_work_and_sees_no_sum(): void
    {
        $this->rate(7.13);
        $order = $this->order('bucket', 100);
        $run = $this->make($order, 100);
        RunMakers::write($run, [['id' => (string) $this->karim->id, 'step' => null, 'share' => 1, 'paisa' => null]], $this->by);
        $done = $this->reckon([$this->karim])->first();
        $this->only(['commerce.factory.order.view', 'commerce.factory.order.record', 'core.ledger.voucher.view', 'core.ledger.account.view']);

        foreach (['', '/people/'.$this->karim->id, '/report', '/reckon', '/pay', '/rates', '/runs/'.$done->id] as $page) {
            $this->get(self::BASE.$page)->assertForbidden();
        }
        $this->assertContains($this->get('/panel/vouchers/'.$done->voucher_id)->getStatusCode(), [403, 404]);

        foreach ([self::BASE.'/work', '/panel/factory_orders/'.$order->id, self::BASE.'/makers/'.$run->id] as $page) {
            $html = (string) $this->words($this->get($page))->assertSee('Karim')->getContent();
            $this->assertStringNotContainsString('713', strtr(strip_tags((string) strstr($html, '<h1')), ['৭' => '7', '১' => '1', '৩' => '3']), $page);
        }

        $this->post(self::BASE.'/work', ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->rahim->id, 'work_day' => '2027-01-13', 'kind' => 'job', 'step' => 'Machine', 'sum' => '900'])->assertSessionHasNoErrors();
        $job = WorkEntry::query()->where('kind', 'job')->sole();
        $this->assertNull($job->amount_paisa);
        $this->post(self::BASE.'/work/'.$job->id.'/sum', ['amount' => '900'])->assertForbidden();
        $this->post(self::BASE.'/attendance', ['day' => '2027-01-14', 'marks' => []])->assertForbidden();
        $this->only(['commerce.factory.wage.view']);
        $this->get(self::BASE)->assertOk()->assertDontSee(self::BASE.'/reckon');
        $this->get(self::BASE.'/work')->assertOk()->assertDontSee('name="party_id"', false);
        $this->post(self::BASE.'/work', [])->assertForbidden();
        $this->post(self::BASE.'/people', ['name' => 'Selim'])->assertForbidden();
        // The sums are in no change log.
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', '%factory.wage%')->whereRaw("(coalesce(changes::text, '') || coalesce(meta::text, '') || coalesce(summary, '')) like '%713.%'")->count());
    }

    public function test_another_business_another_trade_and_without_the_module(): void
    {
        $this->rate(7);
        $entry = $this->work($this->karim, ['source_type' => 'hand', 'source_id' => (string) Str::uuid()]);
        $rate = WorkWageRate::query()->withoutGlobalScope('business')->first();
        $run = $this->reckon([$this->karim])->first();
        $supplier = Suppliers::quickAdd($this->business, 'Grain shop');
        $this->get(self::BASE.'/people/'.$supplier->id)->assertNotFound();

        // The same business with a furniture workshop beside: its pages know nothing of the factory.
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => 'M71'], ['enabled' => true]);
        $this->freshAccess();
        foreach (['/runs/'.$run->id, '/rates/'.$rate->id.'/edit'] as $page) {
            $this->get('/panel/furniture_wages'.$page)->assertNotFound();
        }
        $this->post('/panel/furniture_wages/work/'.$entry->id.'/drop')->assertNotFound();
        $this->get('/panel/furniture_wages/people/'.$this->karim->id)->assertOk()->assertDontSee(route('panel.factory_wages.run', $run), false);

        [$other, $shop] = $this->owner('factory');
        $this->factoryOn($shop);
        $this->asMember($other, $shop);
        foreach (['/people/'.$this->karim->id, '/runs/'.$run->id, '/rates/'.$rate->id.'/edit'] as $page) {
            $this->get(self::BASE.$page)->assertNotFound();
        }
        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $shop->id)->where('module', 'M70')->update(['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(self::BASE)->getStatusCode());
    }

    public function test_without_hr_nothing_new_and_nothing_gone(): void
    {
        $this->rate(3);
        $run = $this->reckon([$this->work($this->karim, ['qty' => '100'])->party])->first();
        $made = $this->make($this->order('bucket', 100), 100);
        $this->hr(false);
        $this->assertSame([], People::options($this->business, 'factory'));
        $this->refuses('hr_off', fn () => $this->work($this->karim));
        $this->refuses('hr_off', fn () => People::add($this->business, ['name' => 'Selim'], $this->by));
        $this->refuses('hr_off', fn () => RunMakers::write($made, [['id' => (string) $this->karim->id, 'step' => null, 'share' => 1, 'paisa' => null]], $this->by));
        $this->refuses('hr_off', fn () => $this->reckon([$this->karim], ['add' => 10_00, 'add_words' => 'Bonus']));
        $this->refuses('hr_off', fn () => $this->pay($this->rahim, 100, true));
        $this->refuses('hr_off', fn () => $this->rate(5, '1', ['party_id' => (string) $this->rahim->id]));
        $this->get('/panel/parties/create')->assertOk()->assertDontSee('value="worker"', false);

        foreach (['', '/work', '/attendance', '/reckon', '/pay', '/rates', '/rates/create', '/report', '/people/'.$this->karim->id, '/runs/'.$run->id, '/makers/'.$made->id] as $page) {
            $html = (string) $this->words($this->get(self::BASE.$page))->getContent();
            $this->assertStringNotContainsString('<option value="'.$this->rahim->id.'"', $html, $page);
            $this->assertStringNotContainsString('action="'.route('panel.factory_wages.add').'"', $html, $page);
        }
        $this->get(self::BASE)->assertSee(__('work_wages.hr_off.title'));
        $this->get('/panel/factory_orders/'.$made->order_id.'/made')->assertOk()->assertDontSee('people[0]', false);
        $pay = $this->pay($this->karim, 300);
        Pays::undo($pay, 'Written wrongly', $this->by);
        Reckon::undo($run, 'Written wrongly', $this->by);
        $this->assertSame(0, $this->owedTo($this->karim));
        $this->hr(true);
        $this->assertSame(300_00, $this->reckon([$this->karim])->first()->total_paisa);
    }

    public function test_somebody_with_a_salary_is_not_paid_here_unless_it_is_said(): void
    {
        $this->rate(3);
        $order = $this->order('mug', 5);
        $employee = Employee::query()->withoutGlobalScope('business')->where('party_id', $this->karim->id)->firstOrFail();
        Structures::add($employee->load('business'), '2027-01-01', ['kind' => 'monthly', 'basic_paisa' => 1000000, 'allowances' => [], 'pieces' => [], 'over_way' => 'none', 'over_times' => 0, 'over_paisa' => 0, 'commission_from' => 'hand', 'commission_bp' => 0, 'absence_by' => 'none'], null, $this->by);
        $this->work($this->karim, ['operation_id' => (string) $order->operation_id]);
        $open = fn () => Entries::byOperation($this->business, [(string) $order->operation_id])[(string) $order->operation_id]['open'];
        $this->refuses('in_hr', fn () => $this->reckon([$this->karim]));
        $this->assertSame(0, $open());
        $this->words($this->get(self::BASE.'/people/'.$this->karim->id))->assertSee('name="on"', false);
        $this->post(self::BASE.'/people/'.$this->karim->id.'/here', ['on' => 1])->assertSessionHas('success');
        $this->business->refresh();
        $this->assertSame([30_00, 30_00], [$open(), $this->reckon([$this->karim])->first()->total_paisa]);
        // Work from before the day the reckoning begins is settled elsewhere.
        $this->post(self::BASE.'/since', ['since' => '2027-01-14'])->assertSessionHasNoErrors();
        $this->business->refresh();
        $this->work($this->karim, ['day' => '2027-01-10', 'operation_id' => (string) $order->operation_id]);
        $this->assertSame(0, $open());
        $this->assertSame('2027-01-14', People::settings($this->business, 'factory')['since']);
        $this->assertNull(People::settings($this->business, 'furniture')['since']);
    }

    private function words(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(work_wages|work_wage_rates|factory_orders|reports|panel)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $page;
    }
}
