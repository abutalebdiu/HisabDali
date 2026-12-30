<?php

namespace App\Modules\Labour\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\Notifications\Models\Notification;
use App\Models\User;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\PayDay;
use App\Modules\Labour\Support\WagePosting;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Parties\Models\Party;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** NTF-20 The pay day of a farm: who hears what, when, and that no sum and no name is said. Added by hand (batch 51). */
class PayDayTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // A Friday.
        Carbon::setTestNow(Carbon::parse('2026-12-25 07:00', 'Asia/Dhaka'));
        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        ['business' => $this->business, 'user' => $this->owner] = $this->signInOwner('farm');
        $this->partsOn($this->business, 'M07');
    }

    public function test_the_owner_sets_a_day_and_those_who_may_pay_hear_how_many_are_owed(): void
    {
        [$kalam, $amena, $jalil] = [$this->worker('কালাম'), $this->worker('আমেনা'), $this->worker('জলিল')];
        $this->work($kalam, '2026-12-22');
        $this->work($amena, '2026-12-23');
        // Jalil holds a bigger advance than he is owed, so nothing is owed to him.
        $this->work($jalil, '2026-12-23');
        $this->post(route('panel.wage_advances.store'), ['party_id' => $jalil->party_id, 'amount' => '১০০০', 'day' => '2026-12-24', 'account_id' => $this->account('1010'), 'key' => (string) Str::uuid(), 'owed_seen' => $jalil->party_id.':60000'])->assertSessionHasNoErrors();

        $this->assertSame(0, PayDay::run(), 'no day is set at the start');
        $this->get(route('panel.workers.index'))->assertOk()->assertSee('মজুরি দেওয়ার দিন')->assertSee('ঠিক করা নেই');
        $this->put(route('panel.workers.pay_day'), ['pay_day' => 'w9'])->assertSessionHasErrors('pay_day');
        $this->put(route('panel.workers.pay_day'), ['pay_day' => 'w5'])->assertSessionHasNoErrors()->assertRedirect(route('panel.workers.index'));
        $this->get(route('panel.workers.index'))->assertOk()->assertSee('প্রতি শুক্রবার');
        $this->withSession(['locale' => 'en'])->get(route('panel.workers.index'))->assertOk()->assertSee('Every Friday')->assertDontSee('workers.pay_day');
        $this->withSession(['locale' => 'bn']);

        $manager = $this->signInStaff($this->business, 'manager');
        $viewer = $this->signInStaff($this->business, 'viewer');
        $this->put(route('panel.workers.pay_day'), ['pay_day' => 'none'])->assertForbidden();

        $this->assertSame(1, PayDay::run());
        $this->assertSame(0, PayDay::run(), 'once a day');
        $rows = Notification::query()->where('type', PayDay::TYPE)->where('channel', Notification::IN_APP)->get();
        $this->assertEqualsCanonicalizing([$this->owner->id, $manager->id], $rows->pluck('user_id')->all());
        $this->assertNotContains($viewer->id, $rows->pluck('user_id')->all());
        $said = $rows->map(fn ($r) => $r->title.' '.$r->body)->implode(' ');
        $this->assertStringContainsString('২ জন শ্রমিকের মজুরি বাকি আছে।', $said);
        $this->assertStringNotContainsString('৳', $said);
        $this->assertStringNotContainsString('কালাম', $said);

        Carbon::setTestNow(Carbon::parse('2026-12-26 07:00', 'Asia/Dhaka'));
        $this->assertSame(0, PayDay::run(), 'a Saturday');
        // The next Friday with the part switched off.
        Carbon::setTestNow(Carbon::parse('2027-01-01 07:00', 'Asia/Dhaka'));
        BusinessModule::query()->where('business_id', $this->business->id)->where('module', 'M07')->update(['enabled' => false]);
        ModuleSwitch::flush();
        $this->assertSame(0, PayDay::run());
    }

    public function test_a_farm_that_owes_nobody_hears_nothing_and_the_day_can_be_taken_off(): void
    {
        $this->put(route('panel.workers.pay_day'), ['pay_day' => 'm25'])->assertSessionHasNoErrors();
        $this->assertSame('m25', PayDay::of($this->business->fresh()));
        $this->assertSame(0, PayDay::run());
        $this->put(route('panel.workers.pay_day'), ['pay_day' => 'none'])->assertSessionHasNoErrors();
        $this->assertNull(PayDay::of($this->business->fresh()));
    }

    public function test_the_days_of_the_month(): void
    {
        $on = fn (?string $set, string $day) => PayDay::isOn($set, CarbonImmutable::parse($day, 'Asia/Dhaka'));
        $this->assertTrue($on('m31', '2027-02-28'));
        $this->assertFalse($on('m31', '2027-01-30'));
        $this->assertTrue($on('m10', '2027-01-10'));
        $this->assertTrue($on('w6', '2026-12-26'));
        $this->assertFalse($on(null, '2026-12-26'));
    }

    private function worker(string $name, string $rate = '600', ?string $mobile = null): Worker
    {
        $party = Party::query()->create(['name' => $name, 'mobile' => $mobile, 'village' => 'কলমা']);
        $party->roles()->create(['role_key' => 'worker']);
        $worker = new Worker;
        $worker->forceFill(['business_id' => $this->business->id, 'party_id' => $party->id, 'daily_rate_paisa' => $rate === '' ? null : (int) $rate * 100])->save();

        return $worker->setRelation('party', $party);
    }

    private function work(Worker $worker, string $day, string $wage = '600'): Attendance
    {
        $row = new Attendance;
        $row->forceFill(['business_id' => $this->business->id, 'party_id' => $worker->party_id, 'worked_on' => $day, 'pay_basis' => 'contract', 'day_portion' => 'full', 'headcount' => 1, 'qty' => 1, 'amount_paisa' => (int) $wage * 100, 'created_by' => $this->owner->id]);

        return DB::transaction(fn () => WagePosting::create($row));
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }
}
