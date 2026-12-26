<?php

namespace App\Modules\TailorWages\Tests;

use App\Models\AuditLog;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Modules\Hr\Support\Employees;
use App\Modules\Payroll\Support\Structures;
use App\Modules\TailorWages\Models\TailorWagePayment;
use App\Modules\TailorWages\Models\TailorWageRate;
use App\Modules\TailorWages\Models\TailorWageRun;
use App\Modules\TailorWages\Support\WageBook;
use App\Modules\TailorWages\Support\WagePeople;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M62.04 The pages of the wages: who may open them, Bangla digits, no customer, no mobile, HR, a tailor's own page. Added by hand (batch 38). */
class TailorWagePagesTest extends TestCase
{
    use RefreshDatabase;
    use WageSetup;

    private const VIEW = 'commerce.tailoring.wage.view';

    private const MANAGE = 'commerce.tailoring.wage.manage';

    private function id(object $row): string
    {
        return (string) $row->getKey();
    }

    /** Opens, no word is missing, no customer and no mobile. */
    private function tidy(TestResponse $page): TestResponse
    {
        $page->assertOk()->assertDontSee('আবদুল মালেক')->assertDontSee('01711556677')->assertDontSee('1711223344');
        $this->assertSame(0, preg_match('/(?<![\w.\/])tailor_(wages|wage_rates|orders|work|measures)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/(href|action|src|for|id|name|formaction)="[^"]*"/', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }

    public function test_the_whole_way_in_bangla_digits(): void
    {
        $this->asOwner();
        $this->sewn($this->karim);
        $this->sewn($this->karim, [$this->sew($this->shirt, 1, ['price_paisa' => 300_00])]);
        $this->tidy($this->get(route('panel.tailor_wages.reckon')))->assertSee(__('tailor_wages.unrated.title'));
        $this->post(route('panel.tailor_wage_rates.store'), ['garment_id' => $this->id($this->shirt), 'part' => 'whole', 'rate' => '৭৫.৫০', 'starts_on' => '২০২৬-১২-০১'])->assertSessionHasNoErrors()->assertRedirect(route('panel.tailor_wage_rates.index'));
        $this->assertSame(75_50, TailorWageRate::query()->withoutGlobalScopes()->where('garment_id', $this->shirt->getKey())->value('rate_paisa'));

        $id = $this->id($this->karim);
        $this->post(route('panel.tailor_wages.reckon.store'), ['to' => '২০২৬-১২-২৬', 'form_key' => (string) Str::uuid(), 'rows' => [$id => ['on' => '1', 'seen' => '37550', 'add' => '২৪.৫০', 'add_words' => 'ফিটিংয়ের কাজ'], $this->id($this->rahim) => ['seen' => '0']]])->assertSessionHasNoErrors();
        $run = TailorWageRun::query()->withoutGlobalScopes()->sole();
        $this->assertSame(400_00, $run->total_paisa);
        $this->tidy($this->get(route('panel.tailor_wages.run', $run)))->assertSee('ফিটিংয়ের কাজ');
        $this->tidy($this->get(route('panel.tailor_wages.slip', $run)))->assertSee('করিম দর্জি')->assertDontSee('ui.back');
        $this->tidy($this->get(route('panel.tailor_wages.slip', ['run' => $run, 'paper' => 'thermal80'])));

        // More than he is owed: only with a tick.
        $form = ['form_key' => (string) Str::uuid(), 'account_id' => $this->cash, 'day' => '২০২৬-১২-২৬', 'pay' => [$id => ['on' => '1', 'amount' => '৫০০']]];
        $this->post(route('panel.tailor_wages.pay.store', ['person' => $id]), $form)->assertRedirect(route('panel.tailor_wages.pay', ['person' => $id]))->assertSessionHasErrors('ahead');
        $this->post(route('panel.tailor_wages.pay.store', ['person' => $id]), ['ahead' => '1'] + $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.tailor_wages.person', $id));
        $this->assertSame(-100_00, WageBook::owedTo((string) $this->shop->getKey(), $id));
        $paid = TailorWagePayment::query()->withoutGlobalScopes()->sole();
        $this->assertSame(100_00, $paid->ahead_paisa);

        $this->post(route('panel.tailor_wages.payment.undo', $paid), ['reason' => 'ভুল মানুষকে দেওয়া হয়েছে'])->assertSessionHasNoErrors();
        $this->post(route('panel.tailor_wages.undo', $run), ['reason' => 'হিসাবটা ভুল হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(0, WageBook::owedTo((string) $this->shop->getKey(), $id));
        $this->tidy($this->get(route('panel.tailor_wages.run', $run)))->assertSee(__('tailor_wages.run.undone'));
    }

    public function test_every_page_in_english(): void
    {
        $order = $this->sewn($this->karim);
        $this->sewn(null);
        $this->order(null, []);
        $run = $this->reckon([$this->karim])->first();
        $this->pay($this->karim, 100);
        $this->sewn($this->karim, [$this->sew($this->shirt, 1, ['price_paisa' => 300_00])]);
        $this->asOwner();
        $this->owner->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        $rate = TailorWageRate::query()->withoutGlobalScopes()->first();
        $id = $this->id($this->karim);

        foreach ([['index'], ['person', $id], ['reckon'], ['reckon', ['person' => $id]], ['pay'], ['pay', ['person' => $id]], ['run', $run], ['slip', $run], ['report'], ['report', ['by' => 'garment']], ['report', ['by' => 'day']], ['piece', $this->piece($order, 1)], ['mine']] as $one) {
            $this->tidy($this->get(route('panel.tailor_wages.'.$one[0], $one[1] ?? [])));
        }

        $this->tidy($this->get(route('panel.tailor_wage_rates.index')));
        $this->tidy($this->get(route('panel.tailor_wage_rates.create')));
        $this->tidy($this->get(route('panel.tailor_wage_rates.edit', $rate)));
        $this->get(route('panel.vouchers.show', $run->voucher_id))->assertOk()->assertSee(route('panel.tailor_wages.person', $id));
        $this->get(route('panel.tailor_wages.report', ['export' => 'csv']))->assertOk();
        $this->get(route('panel.tailor_wages.report', ['export' => 'xlsx', 'by' => 'garment']))->assertOk();
        $this->get(route('panel.tailor_wages.report', ['export' => 'pdf']))->assertOk();
    }

    public function test_wages_are_for_who_has_the_key(): void
    {
        $this->sewn($this->karim);
        $run = $this->reckon([$this->karim])->first();
        $this->only(['commerce.tailoring.order.view', 'commerce.tailoring.work.manage']);
        $this->get(route('panel.tailor_wages.index'))->assertForbidden();
        $this->get(route('panel.tailor_wage_rates.index'))->assertForbidden();
        $this->get(route('panel.tailor_wages.run', $run))->assertForbidden();
        $this->get(route('panel.tailor_wages.report'))->assertForbidden();
        $this->tidy($this->get(route('panel.tailor_wages.mine')))->assertSee(__('tailor_wages.mine.nobody'));

        $this->only([self::VIEW]);
        $this->tidy($this->get(route('panel.tailor_wages.index')))->assertDontSee(route('panel.tailor_wages.reckon'));
        $this->get(route('panel.tailor_wages.reckon'))->assertForbidden();
        $this->post(route('panel.tailor_wages.undo', $run), ['reason' => 'হিসাবটা ভুল হয়েছে'])->assertForbidden();
        $this->post(route('panel.tailor_wage_rates.store'), [])->assertForbidden();
    }

    public function test_another_shop_sees_nothing_of_it(): void
    {
        $order = $this->sewn($this->karim);
        $run = $this->reckon([$this->karim])->first();
        ['business' => $other] = $this->signInOwner('clothing');
        BusinessModule::query()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M62'], ['enabled' => true]);
        $this->freshAccess();
        $this->get(route('panel.tailor_wages.index'))->assertOk()->assertDontSee('করিম');

        foreach ([['person', $this->karim], ['run', $run], ['slip', $run], ['piece', $this->piece($order, 1)]] as [$page, $row]) {
            $this->get(route('panel.tailor_wages.'.$page, $row))->assertNotFound();
        }

        $this->post(route('panel.tailor_wages.undo', $run), ['reason' => 'হিসাবটা ভুল হয়েছে'])->assertNotFound();
    }

    public function test_somebody_with_a_salary_is_paid_there_unless_the_shop_says_so(): void
    {
        $this->sewn($this->karim);
        BusinessModule::query()->updateOrCreate(['business_id' => $this->shop->getKey(), 'module' => 'M79'], ['enabled' => true]);
        $this->shop->unsetRelations();
        $this->asOwner();
        $login = $this->only(['commerce.tailoring.work.manage']);
        $member = Membership::query()->withoutGlobalScopes()->where('user_id', $login->getKey())->where('business_id', $this->shop->getKey())->firstOrFail();
        $employee = Employees::create($this->shop, ['name' => 'করিম', 'mobile' => null, 'pay_kind' => 'monthly', 'joined_on' => '2026-01-01'], null, $this->by);
        $employee->forceFill(['party_id' => $this->karim->getKey(), 'membership_id' => $member->getKey()])->save();
        $this->assertSame([], WagePeople::paidInHr($this->shop, [$this->id($this->karim)]));
        Structures::add($employee->load('business'), '2026-01-01', ['kind' => 'monthly', 'basic_paisa' => 1000000, 'allowances' => [], 'pieces' => [], 'over_way' => 'none', 'over_times' => 0, 'over_paisa' => 0, 'commission_from' => 'hand', 'commission_bp' => 0, 'absence_by' => 'none'], null, $this->by);

        $id = $this->id($this->karim);
        $this->assertSame([$id], WagePeople::paidInHr($this->shop, [$id]));
        $this->refuses('in_hr', fn () => $this->reckon([$this->karim]));
        $this->refuses('in_hr', fn () => $this->pay($this->karim, 100, true));
        // His own page says where he is paid, and shows him his pieces.
        $this->tidy($this->get(route('panel.tailor_wages.mine')))->assertSee(__('tailor_wages.mine.salary'))->assertDontSee('রহিম');

        $this->asOwner();
        $this->tidy($this->get(route('panel.tailor_wages.person', $id)))->assertSee(__('tailor_wages.hr.on'));
        $this->post(route('panel.tailor_wages.here', $id), ['on' => '1'])->assertSessionHasNoErrors();
        $this->shop->refresh();
        $this->assertSame(300_00, $this->reckon([$this->karim])->first()->total_paisa);
    }

    public function test_the_change_log_and_the_sums(): void
    {
        $this->asOwner();
        $this->sewn($this->karim);
        $this->reckon([$this->karim]);
        $this->pay($this->karim, 299);
        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'commerce.tailoring.wage%')->get();
        $this->assertGreaterThan(4, $log->count());
        $this->assertStringNotContainsString('299', $log->map(fn ($r) => json_encode([$r->summary, $r->meta, $r->changes]))->implode(' '));
    }
}
