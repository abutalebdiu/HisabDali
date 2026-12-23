<?php

namespace App\Modules\Zakat\Tests;

use App\Models\AuditLog;
use App\Modules\Zakat\Models\ZakatReminder;
use App\Modules\Zakat\Models\ZakatSheet;
use App\Modules\Zakat\Support\Reminders;
use App\Modules\Zakat\Support\ZakatSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M13.19 The yearly reminder, and the admin's page about the method. Added by hand (batch 26). */
class ReminderTest extends TestCase
{
    use RefreshDatabase;
    use ZakatSetup;

    public function test_the_day_is_proposed_a_lunar_year_later_and_told_once_to_that_person_only(): void
    {
        $this->signInStaff($this->business, 'manager');
        $this->actingAs($this->user);
        $this->freshAccess();
        // 354 days after today.
        $this->get(route('panel.zakat.index'))->assertOk()->assertSee('value="2027-12-11"', false)->assertSee('এখন বন্ধ আছে');
        $this->put(route('panel.zakat.reminder'), ['kind' => 'personal', 'remind_on' => '2026-12-22'])->assertSessionHasErrors('remind_on');
        $this->put(route('panel.zakat.reminder'), ['kind' => 'personal', 'remind_on' => ''])->assertSessionHasErrors('remind_on');
        $this->put(route('panel.zakat.reminder'), ['kind' => 'personal', 'remind_on' => '2027-01-05'])->assertSessionHasNoErrors();
        $this->put(route('panel.zakat.reminder'), ['kind' => 'business', 'remind_on' => '2027-01-04'])->assertSessionHasNoErrors();
        $this->put(route('panel.zakat.reminder'), ['kind' => 'business', 'remind_on' => '2027-01-05'])->assertSessionHasNoErrors();
        $this->assertSame(2, ZakatReminder::query()->count());
        $this->assertSame(0, Reminders::run());

        Carbon::setTestNow(Carbon::parse('2027-01-05 09:15', 'Asia/Dhaka'));
        $this->assertSame(1, min(1, Reminders::run()));
        $this->assertSame(0, Reminders::run());
        $told = DB::table('notifications')->where('type', 'zakat.due')->where('channel', 'in_app')->get();
        $this->assertSame([2, [(string) $this->user->getKey()]], [$told->count(), $told->pluck('user_id')->map(strval(...))->unique()->values()->all()]);
        $this->assertStringContainsString('পরীক্ষার দোকান', $told->pluck('body')->implode(' '));
        $this->assertDoesNotMatchRegularExpression('/৳/u', $told->pluck('body')->implode(' '));
        // The next one a lunar year later, until it is switched off.
        $this->assertSame(['2027-12-25'], ZakatReminder::query()->get()->map(fn ($r) => $r->on_day->toDateString())->unique()->values()->all());
        $this->put(route('panel.zakat.reminder'), ['kind' => 'personal', 'off' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, ZakatReminder::query()->count());
    }

    public function test_somebody_who_left_the_business_hears_nothing_of_it(): void
    {
        Reminders::set($this->user, $this->business, '2026-12-23');
        DB::table('memberships')->where('user_id', $this->user->getKey())->update(['status' => 'removed']);
        Carbon::setTestNow(Carbon::parse('2026-12-24 09:15', 'Asia/Dhaka'));
        $this->assertSame(0, Reminders::run());
        $this->assertSame(0, DB::table('notifications')->where('type', 'zakat.due')->count());
    }

    public function test_the_admin_writes_who_confirmed_the_method_and_how_a_sheet_starts(): void
    {
        $owner = $this->user;
        $form = ['scholar' => 'মুফতি নমুনা', 'checked_on' => '2026-12-20', 'words' => 'নিজের আলেমকে দেখিয়ে নিন', 'nisab' => 'gold', 'rate' => 'solar', 'stock' => 'cost', 'dues' => 'all', 'debts' => 'now'];
        $this->signInAdmin();
        $this->get(route('admin.zakat.settings'))->assertOk()->assertSee('এখনো কোনো আলেমের নাম লেখা নেই')->assertDontSee('>zakat.', false);
        $this->put(route('admin.zakat.settings.save'), ['checked_on' => ''] + $form)->assertSessionHasErrors('checked_on');
        $this->put(route('admin.zakat.settings.save'), ['nisab' => 'tin'] + $form)->assertSessionHasErrors('nisab');
        $this->put(route('admin.zakat.settings.save'), $form)->assertSessionHasNoErrors();
        $this->assertTrue(AuditLog::query()->withoutGlobalScopes()->where('event', 'platform.zakat.settings.updated')->exists());
        ZakatSettings::flush();
        $this->assertSame(['name' => 'মুফতি নমুনা', 'day' => '2026-12-20'], ZakatSettings::checked());

        $this->actingAs($owner);
        $this->freshAccess();
        $this->openBusinessAs($owner, $this->business);
        $sheet = $this->sheet();
        $this->assertSame(['gold', 'solar', 'cost', 'all', 'now'], array_values($sheet->content()['choices']));
        $this->get(route('panel.zakat.show', $sheet))->assertOk()->assertSee('মুফতি নমুনা')->assertSee('নিজের আলেমকে দেখিয়ে নিন')->assertDontSee('এখনো কোনো আলেম দিয়ে');
        $this->saveForm($sheet, ['do' => 'finish', 'prices' => ['gold' => ['taka' => '100']]])->assertSessionHasNoErrors();

        // A finished sheet keeps what was true on its day.
        ZakatSettings::save(['scholar' => null, 'checked_on' => null]);
        $this->get(route('panel.zakat.show', $sheet))->assertSee('মুফতি নমুনা');
        $this->assertSame('final', ZakatSheet::query()->sole()->state);
    }

    public function test_an_admin_without_the_right_changes_nothing(): void
    {
        $this->signInAdmin(['support']);
        $this->put(route('admin.zakat.settings.save'), [])->assertForbidden();
    }
}
