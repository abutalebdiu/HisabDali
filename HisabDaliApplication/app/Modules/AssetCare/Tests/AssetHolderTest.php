<?php

namespace App\Modules\AssetCare\Tests;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Membership;
use App\Modules\AssetCare\Models\AssetAssignment;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Support\AssetCareException;
use App\Modules\AssetCare\Support\Holders;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M33.04 Giving, handing over and taking back; one person at a time; the past; the slip; who leaves. Added by hand (batch 21). */
class AssetHolderTest extends TestCase
{
    use AssetCareSetup, RefreshDatabase;

    /** @param array<string, mixed> $data */
    private function give(Asset $asset, string $person, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('panel.asset_holders.create', ['asset' => $asset->id]))
            ->post(route('panel.asset_holders.store'), $data + ['asset_id' => $asset->id, 'person' => $person, 'current' => (string) Holders::current($asset)?->id, 'at' => '2026-12-22T10:00', 'state' => 'good']);
    }

    private function open(): AssetAssignment
    {
        return AssetAssignment::query()->open()->sole();
    }

    private function dhaka(?Carbon $at): ?string
    {
        return $at?->copy()->timezone('Asia/Dhaka')->format('Y-m-d H:i');
    }

    public function test_give_hand_over_in_one_step_and_take_back(): void
    {
        [$karim, $rahim] = [$this->party('করিম মিয়া'), $this->party('রহিম শেখ')];
        $this->noMissingWords($this->get(route('panel.asset_holders.index'))->assertSee('এখন কোনো সম্পদ কারো দায়িত্বে লেখা নেই'));
        $this->noMissingWords($this->get(route('panel.asset_holders.index', ['tab' => 'free']))->assertSee('সবুজ CNG'));
        $this->noMissingWords($this->get(route('panel.asset_holders.create'))->assertSee('সবুজ CNG'));
        $this->noMissingWords($this->get(route('panel.asset_holders.create', ['asset' => $this->cng->id]))->assertSee('করিম মিয়া'));

        $this->give($this->cng, 'party:'.$karim->id, ['at' => '২০২৬-১২-২২T১০:০০', 'value' => '৫,০০০', 'note' => 'চাবি দুইটা'])->assertSessionHasNoErrors()->assertRedirect(route('panel.asset_holders.asset', $this->cng));
        $first = $this->open();
        $this->assertSame(['2026-12-22 10:00', 'good', 5000.0, 'km', (string) $this->owner->id], [$this->dhaka($first->from_at), $first->state_given, $first->value_given, $first->run_kind, (string) $first->given_by]);
        $this->assertSame('holder', AssetReading::query()->sole()->source);
        $this->noMissingWords($this->get(route('panel.asset_holders.index'))->assertSee('করিম মিয়া')->assertSee('২২-১২-২০২৬ ১০:০০ থেকে'));
        $this->noMissingWords($this->get(route('panel.asset_holders.index', ['q' => 'রহিম']))->assertDontSee('সবুজ CNG'));
        $this->get(route('panel.assets.show', $this->cng))->assertOk()->assertSee('করিম মিয়া')->assertSee('আরেকজনকে দিন');

        // To the same one again, and from before the first one had it.
        $this->give($this->cng, 'party:'.$karim->id, ['at' => '2026-12-22T11:00'])->assertSessionHasErrors('person');
        $this->give($this->cng, 'party:'.$rahim->id, ['at' => '2026-12-22T09:00'])->assertSessionHasErrors('at');
        $this->give($this->cng, 'party:'.$rahim->id, ['at' => '2026-12-22T13:00'])->assertSessionHasErrors('at');
        $this->noMissingWords($this->get(route('panel.asset_holders.create', ['asset' => $this->cng->id]))->assertSee('এখন করিম মিয়া-এর কাছে'));
        $this->give($this->cng, 'party:'.$rahim->id, ['at' => '2026-12-22T11:30', 'state' => 'worn', 'value' => '5040'])->assertSessionHasNoErrors();

        $first->refresh();
        $second = $this->open();
        $this->assertSame(['2026-12-22 11:30', 'handed_over', 'worn', 5040.0], [$this->dhaka($first->to_at), $first->ended_by, $first->state_back, $first->value_back]);
        $this->assertSame([$this->dhaka($first->to_at), (string) $rahim->id], [$this->dhaka($second->from_at), (string) $second->party_id]);

        $this->noMissingWords($this->get(route('panel.asset_holders.back_form', $second)));
        $this->post(route('panel.asset_holders.back', $second), ['at' => '2026-12-22T11:00'])->assertSessionHasErrors('at');
        $this->post(route('panel.asset_holders.back', $second), ['at' => '2026-12-22T11:50', 'state' => 'damaged', 'value' => '5030'])->assertSessionHasNoErrors();
        $this->post(route('panel.asset_holders.back', $second), ['at' => '2026-12-22T11:55'])->assertSessionHasErrors('at');
        $this->assertSame(['back', 'damaged', (string) $this->owner->id], [$second->refresh()->ended_by, $second->state_back, (string) $second->taken_by]);
        $this->assertSame(0, AssetAssignment::query()->open()->count());

        $this->noMissingWords($this->get(route('panel.asset_holders.asset', $this->cng))->assertSeeInOrder(['রহিম শেখ', 'করিম মিয়া'])->assertSee('এখন কারো কাছে নেই'));
        $this->noMissingWords($this->get(route('panel.asset_holders.person', ['party', $karim->id]))->assertSee('সবুজ CNG')->assertSee('আরেকজনকে দেওয়া হয়েছে'));
        $this->assertSame(3, AuditLog::query()->where('event', 'like', 'core.asset.holder.%')->count());

        // Not into the time somebody else had it.
        $this->give($this->cng, 'party:'.$karim->id, ['at' => '2026-12-22T11:40'])->assertSessionHasErrors('at');
        $this->give($this->cng, 'party:'.$karim->id, ['at' => '2026-12-22T11:50'])->assertSessionHasNoErrors();
    }

    public function test_two_presses_and_a_page_that_is_out_of_date(): void
    {
        [$karim, $rahim] = [$this->party('করিম মিয়া'), $this->party('রহিম শেখ')];
        $this->give($this->cng, 'party:'.$karim->id)->assertSessionHasNoErrors();
        // Drawn while nobody had it.
        $this->give($this->cng, 'party:'.$rahim->id, ['current' => '', 'at' => '2026-12-22T11:00'])->assertSessionHasErrors('person');
        $old = $this->open();
        Holders::takeBack($old, ['at' => Carbon::parse('2026-12-22 11:00', 'Asia/Dhaka'), 'state' => null, 'value' => null, 'note' => null], (string) $this->owner->id);
        $this->give($this->cng, 'party:'.$rahim->id, ['current' => (string) $old->id, 'at' => '2026-12-22T11:30'])->assertSessionHasErrors('person');
        $this->give($this->cng, 'party:'.$rahim->id, ['at' => '2026-12-22T11:30'])->assertSessionHasNoErrors();

        // The database keeps it so too.
        $this->expectException(UniqueConstraintViolationException::class);
        (new AssetAssignment)->forceFill(['business_id' => $this->business->id, 'asset_id' => $this->cng->id, 'party_id' => $karim->id, 'from_at' => now()])->save();
    }

    public function test_from_tomorrow_but_not_later(): void
    {
        $karim = $this->party('করিম মিয়া');
        $this->give($this->cng, 'party:'.$karim->id, ['at' => '2026-12-23T12:30'])->assertSessionHasErrors('at');
        $this->give($this->cng, 'party:'.$karim->id, ['at' => '2026-12-23T08:00', 'value' => '7000'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-22', AssetReading::query()->sole()->read_on->toDateString());
        $this->noMissingWords($this->get(route('panel.asset_holders.index'))->assertSee('২৩-১২-২০২৬ ০৮:০০ থেকে থাকবে'));
        // Thought better of it.
        $this->post(route('panel.asset_holders.back', $this->open()), ['at' => '2026-12-22T12:00'])->assertSessionHasNoErrors();
        $this->assertSame(0, AssetAssignment::query()->open()->count());
        // It was never with them, so somebody else can have it today.
        $this->give($this->cng, 'party:'.$this->party('রহিম শেখ')->id, ['at' => '2026-12-22T12:00'])->assertSessionHasNoErrors();
    }

    public function test_employees_members_and_those_who_are_gone(): void
    {
        $login = $this->signInStaff($this->business, 'data_entry');
        $member = Membership::query()->withoutGlobalScope('business')->where('user_id', $login->id)->sole();
        $other = $this->signInStaff($this->business, 'viewer');
        $plain = Membership::query()->withoutGlobalScope('business')->where('user_id', $other->id)->sole();
        $this->asOwner();
        $salma = Employees::create($this->business, ['name' => 'সালমা খাতুন', 'mobile' => null, 'pay_kind' => 'monthly', 'joined_on' => '2026-01-01', 'membership_id' => $member->id], null, (string) $this->owner->id);
        $gone = $this->party('পুরোনো চালক');
        $gone->forceFill(['status' => Party::ARCHIVED])->save();

        $people = Holders::people((string) $this->business->id);
        $this->assertSame(['party:'.$salma->party_id], array_keys($people['employees']));
        $this->assertArrayNotHasKey('member:'.$member->id, $people['members']);
        $this->assertArrayHasKey('member:'.$plain->id, $people['members']);
        $this->assertStringNotContainsString('পুরোনো চালক', json_encode($people, JSON_UNESCAPED_UNICODE));
        $this->give($this->cng, 'party:'.$gone->id)->assertSessionHasErrors('person');
        $this->give($this->cng, 'member:'.$salma->party_id)->assertSessionHasErrors('person');
        $this->give($this->cng, 'nobody')->assertSessionHasErrors('person');

        $laptop = $this->asset('equipment', 'ল্যাপটপ');
        $this->give($this->cng, 'party:'.$salma->party_id)->assertSessionHasNoErrors();
        $this->give($laptop, 'member:'.$plain->id)->assertSessionHasNoErrors();
        $this->get(route('panel.asset_holders.index', ['q' => $other->name]))->assertOk()->assertSee('ল্যাপটপ')->assertDontSee('সবুজ CNG');
        // By her login or as the employee: the same person.
        $this->noMissingWords($this->get(route('panel.asset_holders.person', ['member', $member->id]))->assertSee('সবুজ CNG')->assertSee('সালমা খাতুন'));

        \App\Models\BusinessModule::query()->updateOrCreate(['business_id' => $this->business->id, 'module' => 'M79'], ['enabled' => true]);
        \App\Modules\Reports\Support\ModuleSwitch::flush();
        $this->get(route('panel.employees.show', $salma))->assertOk()->assertSee('তাঁর কাছে এখনো যা আছে')->assertSee('সবুজ CNG');
        $this->get(route('panel.parties.show', $salma->party_id))->assertOk()->assertSee('তাঁর কাছে এখনো যা আছে');
        $this->get(route('panel.parties.show', $this->party('কেউ না')))->assertOk()->assertDontSee('তাঁর কাছে এখনো যা আছে');
        Employees::move($salma, 'left', '2026-12-22', 'চলে গেছেন', (string) $this->owner->id);
        $this->assertSame(Employee::LEFT, $salma->refresh()->state);
        $this->noMissingWords($this->get(route('panel.asset_holders.index'))->assertSee('এখানে আর নেই, ফেরত নিন'));
        $this->give($laptop, 'party:'.$salma->party_id, ['at' => '2026-12-22T11:00'])->assertSessionHasErrors('person');

        // Her own copy of her data.
        $mine = collect(ExportSets::personal($login->refresh()))->firstWhere('key', 'asset_assignments');
        $this->assertSame(['সবুজ CNG'], $mine['query']->pluck('asset')->all());
    }

    public function test_a_vehicle_somebody_drives_today_is_given_only_after_it_was_said(): void
    {
        if (! class_exists(\App\Modules\Drivers\Support\Duties::class)) {
            $this->markTestSkipped('M37.03 is not there.');
        }

        $driver = $this->party('ড্রাইভার জামাল');
        $id = (string) \Illuminate\Support\Str::uuid7();
        DB::table('drivers')->insert(['id' => $id, 'business_id' => $this->business->id, 'party_id' => $driver->id, 'status' => 'active', 'joined_on' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('vehicle_duties')->insert(['id' => (string) \Illuminate\Support\Str::uuid7(), 'business_id' => $this->business->id, 'asset_id' => $this->cng->id, 'driver_id' => $id, 'shift' => 'full', 'from_on' => '2026-12-01', 'is_substitute' => false, 'created_at' => now(), 'updated_at' => now()]);
        $karim = $this->party('করিম মিয়া');

        $this->give($this->cng, 'party:'.$karim->id)->assertSessionHasErrors(['duty_seen' => __('asset_care.errors.duty', ['asset' => $this->cng->label(), 'names' => 'ড্রাইভার জামাল'])]);
        $this->noMissingWords($this->get(route('panel.asset_holders.create', ['asset' => $this->cng->id]))->assertSee('name="duty_seen"', false)->assertSee('ড্রাইভার জামাল চালাচ্ছেন'));
        $this->give($this->cng, 'party:'.$karim->id, ['duty_seen' => '1'])->assertSessionHasNoErrors();
        $this->noMissingWords($this->get(route('panel.asset_holders.asset', $this->cng))->assertSee('আজ চালাচ্ছেন: ড্রাইভার জামাল'));
        // The driver himself needs no question.
        $this->give($this->cng, 'party:'.$driver->id, ['at' => '2026-12-22T11:00'])->assertSessionHasNoErrors();
    }

    public function test_selling_the_asset_ends_it_and_land_is_never_given(): void
    {
        $this->give($this->cng, 'party:'.$this->party('করিম মিয়া')->id)->assertSessionHasNoErrors();
        AssetRegister::changeStatus($this->cng, Asset::SOLD, 'বিক্রি');
        $row = AssetAssignment::query()->sole();
        $this->assertSame(['closed', '2026-12-22 12:00'], [$row->ended_by, $this->dhaka($row->to_at)]);
        $this->give($this->cng, 'party:'.$this->party('রহিম')->id)->assertSessionHasErrors('asset_id');
        $this->noMissingWords($this->get(route('panel.asset_holders.asset', $this->cng))->assertDontSee('কাউকে দিন'));
        $this->get(route('panel.asset_holders.index', ['tab' => 'free']))->assertOk()->assertDontSee('সবুজ CNG');

        $land = new Asset(['name' => 'জমি']);
        $land->forceFill(['asset_type' => 'land', 'code' => 'PL-001', 'business_id' => $this->business->id])->save();
        $this->give($land, 'party:'.$this->party('সেলিম')->id)->assertSessionHasErrors('asset_id');
        $this->get(route('panel.asset_holders.asset', $land))->assertNotFound();
    }

    public function test_the_slip_has_empty_lines_to_sign(): void
    {
        $karim = $this->party('করিম মিয়া');
        $karim->forceFill(['mobile' => '+8801711223344'])->save();
        $this->give($this->cng, 'party:'.$karim->id, ['value' => '5000', 'note' => 'চাবি দুইটা'])->assertSessionHasNoErrors();
        $row = $this->open();
        $this->noMissingWords($this->get(route('panel.asset_holders.paper', $row))->assertSeeInOrder(['হস্তান্তরের কাগজ', 'সবুজ CNG', 'করিম মিয়া', '০১৭১১২২৩৩৪৪', '২২-১২-২০২৬ ১০:০০', '৫,০০০ কিমি', 'চাবি দুইটা', 'যিনি নিচ্ছেন, স্বাক্ষর ও তারিখ']));
        // Only the last digits stand in the list of people.
        $this->get(route('panel.asset_holders.create', ['asset' => $this->cng->id]))->assertOk()->assertDontSee('1711223344')->assertDontSee('১৭১১২২৩৩৪৪');
        $this->withSession(['locale' => 'en']);

        foreach (['index' => [], 'create' => ['asset' => $this->cng->id], 'asset' => $this->cng, 'paper' => $row, 'back_form' => $row, 'person' => ['party', $karim->id]] as $page => $to) {
            $this->noMissingWords($this->get(route('panel.asset_holders.'.$page, $to)));
        }

        $this->get(route('panel.asset_holders.paper', $row))->assertSee('Hand-over slip');
    }

    public function test_permissions_and_another_business(): void
    {
        $karim = $this->party('করিম মিয়া');
        $this->give($this->cng, 'party:'.$karim->id)->assertSessionHasNoErrors();
        $row = $this->open();

        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.asset_holders.index'))->assertOk()->assertSee('করিম মিয়া')->assertDontSee(route('panel.asset_holders.back_form', $row));
        $this->get(route('panel.asset_holders.create'))->assertForbidden();
        $this->post(route('panel.asset_holders.back', $row), ['at' => '2026-12-22T11:00'])->assertForbidden();

        ['business' => $other, 'user' => $user] = $this->signInOwner('retail');
        $this->partsOn($other, 'M33');
        $theirs = $this->asset('vehicle', 'অন্যের ট্রাক', $other);
        $this->get(route('panel.asset_holders.index'))->assertOk()->assertDontSee('সবুজ CNG')->assertDontSee('করিম মিয়া');

        foreach ([['asset', $this->cng], ['paper', $row], ['back_form', $row], ['person', ['party', $karim->id]]] as [$page, $to]) {
            $this->get(route('panel.asset_holders.'.$page, $to))->assertNotFound();
        }

        $this->post(route('panel.asset_holders.back', $row), ['at' => '2026-12-22T11:00'])->assertNotFound();
        $this->post(route('panel.asset_holders.store'), ['asset_id' => $this->cng->id, 'person' => 'party:'.$karim->id, 'at' => '2026-12-22T11:00'])->assertNotFound();
        $this->give($theirs, 'party:'.$karim->id)->assertSessionHasErrors('person');

        try {
            Holders::give($theirs, ['person' => 'party:'.$karim->id, 'at' => now(), 'current' => null, 'state' => null, 'value' => null, 'note' => null, 'duty_seen' => false], (string) $user->id);
            $this->fail('A person of another business was taken.');
        } catch (AssetCareException $e) {
            $this->assertSame('person', $e->reason);
        }

        $this->assertSame([], Readings::of($theirs));
    }
}
