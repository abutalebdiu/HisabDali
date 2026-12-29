<?php

namespace App\Modules\Funds\Tests;

use App\Models\AuditLog;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\SchoolGifts\Tests\SchoolSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73.05 Funds of a school or madrasa; committees, meetings, people and works of M48 to M51 stay shut. Added by hand (batch 43). */
class SchoolFundsTest extends TestCase
{
    use RefreshDatabase;
    use SchoolSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchool();
    }

    public function test_a_madrasa_keeps_lillah_boarding_apart(): void
    {
        $this->assertSame([Fund::LILLAH, Fund::ORPHAN, Fund::ZAKAT, Fund::BUILDING, Fund::OTHER], Funds::kinds($this->school));
        $this->complete($this->get(route('panel.funds.index')))->assertSee('আলাদা তহবিল')->assertSee('লিল্লাহ বোর্ডিং')->assertSee('এতিমখানা')->assertDontSee('ফান্ড')->assertDontSee('মসজিদ');
        $this->complete($this->get(route('panel.funds.create', ['kind' => 'lillah'])))->assertSee('একজন আলেমের কাছে নিশ্চিত')->assertDontSee('ফান্ড');
        $this->post(route('panel.funds.store'), ['name' => 'লিল্লাহ বোর্ডিং', 'kind' => 'lillah', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post(route('panel.funds.store'), ['name' => 'রিজার্ভ', 'kind' => 'reserve', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('kind');
        $fund = Fund::query()->sole();
        $this->assertTrue($fund->closed);
        $this->assertContains('education.school.fund.created', AuditLog::query()->withoutGlobalScopes()->pluck('event')->all());
        // Money that was there at the start goes in; out of it only once it was opened with a reason.
        $move = fn (?Fund $from, ?Fund $to, string $sum) => $this->from(route('panel.funds.move'))->post(route('panel.funds.move.store'), ['from_fund' => $from?->getKey() ?? '', 'to_fund' => $to?->getKey() ?? '', 'amount' => $sum, 'day' => '2026-12-28', 'why' => 'শুরুর টাকা', 'form_key' => (string) Str::uuid()]);
        $this->complete($this->get(route('panel.funds.move')))->assertDontSee('ফান্ড');
        $move(null, $fund, '৩০০০')->assertSessionHasNoErrors();
        $move($fund, null, '100')->assertSessionHasErrors('from_fund');
        $this->assertSame(3000_00, Funds::money((string) $this->school->getKey(), (string) $fund->getKey()));
        $this->complete($this->get(route('panel.funds.show', $fund)))->assertSee('অন্য তহবিল থেকে এসেছে');
        $this->complete($this->get(route('panel.funds.statement', $fund)))->assertDontSee('ফান্ড');
        $this->complete($this->get(route('panel.funds.report')));
        // The name somebody gave a fund stays as it was written.
        $own = $this->fund(Fund::OTHER, 'স্মৃতি ফান্ড');
        $this->get(route('panel.funds.show', $own))->assertSee('স্মৃতি ফান্ড');
        $this->post(route('panel.funds.active', $own), ['active' => '0'])->assertSessionHas('success', 'স্মৃতি ফান্ড তুলে রাখা হয়েছে।');
    }

    public function test_only_who_has_the_key_of_a_school_opens_them(): void
    {
        $fund = $this->fund();
        $this->asStaff('viewer');
        $this->get(route('panel.funds.index'))->assertForbidden();
        $this->asStaff('viewer', with: ['education.school.fund.view']);
        $this->complete($this->get(route('panel.funds.show', $fund)));
        $this->get(route('panel.funds.create'))->assertForbidden();
        // The key of a mosque opens nothing here.
        $this->asStaff('viewer', ['education.school.fund.view'], ['community.mosque.fund.view']);
        $this->get(route('panel.funds.index'))->assertForbidden();
        $this->signInOwner('school');
        $this->get(route('panel.funds.show', $fund))->assertNotFound();
    }

    public function test_committees_meetings_people_and_works_do_not_open(): void
    {
        $this->assertFalse(CommunityAccess::on($this->school));
        $this->assertSame([], CommunityAccess::keys('committee.view'));
        $this->assertSame(['education.school.fund.view'], CommunityAccess::keys('fund.view', Funds::MODULES));
        $seen = 0;

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();

            if (in_array('GET', $route->methods(), true) && $route->parameterNames() === [] && preg_match('/^panel\.(committees|meetings|mosque_|club_|building_|flat|coop_)/', $name)) {
                $this->get(route($name))->assertRedirect();
                $seen++;
            }
        }

        $this->assertGreaterThan(20, $seen);
    }

    public function test_the_kind_goes_back(): void
    {
        $fund = $this->fund();
        $migration = require base_path('app/Modules/Funds/Database/Migrations/2027_01_17_125100_funds_of_a_lillah_boarding.php');
        $migration->down();
        $this->assertSame('other', DB::table('funds')->where('id', $fund->getKey())->value('kind'));
        $migration->up();
        DB::table('funds')->where('id', $fund->getKey())->update(['kind' => 'lillah']);
        $this->assertSame('lillah', $fund->refresh()->kind);
    }
}
