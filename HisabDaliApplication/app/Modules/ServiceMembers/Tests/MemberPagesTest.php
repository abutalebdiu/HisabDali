<?php

namespace App\Modules\ServiceMembers\Tests;

use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\PaymentSecurity\Support\Checks;
use App\Modules\ServiceMembers\Models\ServiceMembership;
use App\Modules\ServiceMembers\Support\MemberOrders;
use App\Modules\ServiceMembers\Support\MemberSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M81.16 Paid online, every page in both languages, HisabDali's income, the own data, and an account that goes. Added by hand (batch 48). */
class MemberPagesTest extends TestCase
{
    use MemberTestSetup, RefreshDatabase;

    private function press(ServiceMembership $row): OnlinePayment
    {
        $this->asBuyer()->post(route('account.service_membership.online', $row), ['gateway' => 'test'])->assertSessionHasNoErrors()->assertRedirect();

        return OnlinePayment::query()->orderByDesc('created_at')->orderByDesc('number')->firstOrFail();
    }

    private function comesBack(OnlinePayment $payment, string $state = Outcome::PAID): OnlinePayment
    {
        TestGateway::say($payment, $state);
        $this->get(route('shop.pay.back', $payment->id))->assertStatus(303);

        return $payment->refresh();
    }

    public function test_paid_online_it_starts_at_once_and_only_once(): void
    {
        $this->gateway();
        $this->takes();
        $row = ServiceMembership::query()->sole();
        $this->get(route('account.service_membership.show', $row))->assertOk()->assertSee('name="gateway"', false);
        $this->comesBack($this->press($row), Outcome::FAILED);
        $this->assertTrue($row->refresh()->isOpen());
        $this->travel(1)->minutes();
        $payment = $this->press($row);
        $this->assertSame(['service_member', (string) $row->getKey(), 60000, null, (string) $this->buyer->getKey()], [$payment->purpose, (string) $payment->about_id, (int) $payment->amount_paisa, $payment->business_id, (string) $payment->user_id]);
        $this->comesBack($payment);
        $this->comesBack($payment);
        $this->assertSame(['running', 1, '2026-12-27'], [$row->refresh()->stage(), $row->payments()->where('status', 'approved')->count(), $row->starts_on->toDateString()]);
        $this->assertSame(0, PaymentRefund::query()->count());
        // An admin found the money by hand first: what comes online as well goes back.
        $this->travel(1)->minutes();
        $second = MemberOrders::place($this->buyer, 60000);
        $late = $this->press($second);
        MemberOrders::cancel($second);
        $this->comesBack($late);
        $this->assertSame(['late', 60000], [PaymentRefund::query()->sole()->reason, (int) PaymentRefund::query()->sole()->amount_paisa]);
        $this->assertStringContainsString('বাড়তি টাকা', $this->told());
        $this->assertSame('cancelled', $second->refresh()->state);

        $this->signInAdmin(['super']);
        $this->get(route('admin.online_payments.index', ['q' => $row->number]))->assertOk()->assertSee('সেবার সদস্যপদ');
        $sums = (new \ReflectionMethod(Checks::class, 'sums'))->invoke(null);
        $this->assertTrue($sums[0], json_encode($sums));
    }

    public function test_every_page_in_both_languages(): void
    {
        $this->gives(500);
        $row = $this->member();
        $this->done($this->started());
        $ahead = $this->member();
        MemberOrders::end($ahead, 'তিনি আর চান না', 60000, (string) User::factory()->create()->getKey());
        $other = User::factory()->create(['locale' => 'en']);
        $open = MemberOrders::place($other, 60000);
        $waiting = MemberOrders::place($third = User::factory()->create(), 60000);
        $this->asBuyer($third)->post(route('account.service_membership.pay', $waiting), $this->hand('BKMEM88888'))->assertSessionHasNoErrors();

        foreach (['bn', 'en'] as $locale) {
            foreach ([$this->buyer, $other, $third] as $user) {
                $user->forceFill(['locale' => $locale])->save();
                $this->asBuyer($user)->withSession(['locale' => $locale]);
                $this->assertWordsThere($this->get(route('account.service_membership')), $locale.' index');
                foreach (ServiceMembership::query()->where('user_id', $user->getKey())->get() as $one) {
                    $this->assertWordsThere($page = $this->get(route('account.service_membership.show', $one)), $locale.' '.$one->stage());
                    $page->assertDontSee('01711000001')->assertDontSee('০১৭১১০০০০০১');
                    $one->isPaid() && $this->assertWordsThere($this->get(route('account.service_membership.receipt', $one)), $locale.' receipt');
                }
            }
            $this->asBuyer()->withSession(['locale' => $locale]);
            $this->assertWordsThere($this->get(route('services.policy')), $locale.' policy');
            $owner = $this->cool->business->owner;
            $owner->forceFill(['locale' => $locale])->save();
            $this->asProvider();
            $this->assertWordsThere($this->withSession(['locale' => $locale])->get(route('panel.service_prices.index')), $locale.' prices');
            $this->signInAdmin(['super'])->forceFill(['locale' => $locale])->save();
            $this->withSession(['locale' => $locale]);
            foreach (['check', 'back', 'running', 'open', 'over', 'all'] as $tab) {
                $this->assertWordsThere($this->get(route('admin.service_members.index', ['show' => $tab])), $locale.' admin '.$tab);
            }
            foreach ([$row, $ahead, $open, $waiting] as $one) {
                $this->assertWordsThere($this->get(route('admin.service_members.show', $one)), $locale.' admin show');
            }
            $this->assertWordsThere($this->get(route('admin.service_members.settings')), $locale.' settings');
            $this->assertWordsThere($this->get(route('admin.billing_overview.index')), $locale.' billing');
        }

        foreach (['bn', 'en'] as $locale) {
            $words = Arr::dot((array) trans('service_members', [], $locale));
            $keys[$locale] = array_keys($words);
            $this->assertStringNotContainsString("\u{2014}", implode(' ', $words));
        }
        $this->assertSame($keys['bn'], $keys['en']);
    }

    public function test_the_own_data_and_an_account_that_goes(): void
    {
        $row = $this->member();
        $open = MemberOrders::place($this->buyer, 60000);
        $sets = collect(ExportSets::personal($this->buyer))->keyBy('key');
        $this->assertSame([$row->number, $open->number], $sets['service_memberships']['query']->pluck('number')->all());
        MemberOrders::forget((string) $this->buyer->getKey());
        $this->assertSame(['paid', 'cancelled'], [$row->refresh()->state, $open->refresh()->state]);
        $this->assertStringContainsString('MemberOrders::forget', (string) file_get_contents((string) (new \ReflectionClass(AccountDeletion::class))->getFileName()));
        // The rules can change afterwards; what was sold stays as it was.
        MemberSettings::fake(['price_paisa' => 90000, 'no_fee' => 0] + self::ON);
        $this->assertSame([60000, true], [$row->refresh()->total_paisa, $row->no_fee]);
    }

    public function test_the_tables_go_and_come_back_with_rows_in_place(): void
    {
        $this->gives(1000);
        $this->member();
        $bill = $this->done($this->started());
        $this->assertSame(5000, $bill->less_paisa);
        [$bills, $tables] = array_map(fn (string $f) => require app_path('Modules/ServiceMembers/Database/Migrations/'.$f), ['2027_01_22_104000_open_service_bills_to_a_discount.php', '2027_01_22_104100_create_service_membership_tables.php']);
        $tables->down();
        $this->assertFalse(Schema::hasTable('service_memberships') || Schema::hasColumn('service_providers', 'member_bp'));
        // A bill with a discount is a paper of money: its sums stay readable.
        $bills->down();
        $this->assertTrue(Schema::hasColumn('service_bills', 'less_paisa'));
        $bills->up();
        $tables->up();
        $this->assertSame(5000, $bill->refresh()->less_paisa);
        DB::table('service_bill_lines')->where('service_bill_id', $bill->getKey())->delete();
        DB::table('service_bills')->where('id', $bill->getKey())->delete();
        $bills->down();
        $this->assertFalse(Schema::hasColumn('service_bills', 'less_paisa'));
        $bills->up();
        $this->assertSame('running', $this->member()->stage());
    }
}
