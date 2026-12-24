<?php

namespace App\Modules\MosqueDonations\Tests;

use App\Models\BusinessModule;
use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Modules\MosqueDonations\Support\Donations;
use App\Modules\MosquePay\Support\Pays;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\RegularDues\Support\DuePlans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M48.02, M48.03 Every page of the panel, opened by a manager who may see
 * neither the donors nor the pay: no name of a donor or member, no mobile,
 * no words of a gift or of a payment. The change log is left out: it says
 * who was put on a list, without any sum. Added by hand (batch 30).
 */
class PrivateMattersTest extends TestCase
{
    use DonationSetup;
    use RefreshDatabase;

    private const WITHOUT = ['community.mosque.member.view', 'community.mosque.member.manage', 'community.mosque.donor.view', 'community.mosque.donor.manage', 'community.mosque.donation.view', 'community.mosque.donation.record', 'community.mosque.donation.manage', 'community.mosque.pay.view', 'community.mosque.pay.manage', 'hr.salary.view'];

    private const WORDS = ['শফিকুর', 'আব্দুল করিম', '1711000921', '1711000901', '০৯২১', '০৯০১', 'গোপন কথা', 'ঘরভাড়ার জন্য'];

    public function test_no_page_tells_who_gave_or_what_the_imam_gets(): void
    {
        $this->setUpDonations();

        foreach (['M09', 'M10', 'M11', 'M12', 'M13', 'M14', 'M22', 'M23', 'M33', 'M34', 'M35', 'M36', 'M41'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $this->mosque->getKey(), 'module' => $module], ['enabled' => true]);
        }

        DuePlans::start($this->mosque, DuePlans::SUBSCRIPTION, $this->member, 20000, 'monthly', '2026-10-01', $this->mosqueUserId);
        $this->gift(50000, 'gift', null, ['words' => 'গোপন কথা', 'fund_id' => (string) $this->fundOf('building', 'নির্মাণ')->getKey()]);
        $this->gift(200, 'subscription', $this->member);
        Donations::reverse($this->gift(999), 'ভুল করে লেখা হয়েছিল', $this->mosqueUserId);
        $imam = Staff::add($this->mosque, ['name' => 'মাওলানা আব্দুল হক', 'post' => 'imam', 'from' => '2025-01-01', 'monthly' => 1234500, 'rate_from' => '2025-01-01'], $this->mosqueUserId);
        $id = (string) $imam->getKey();
        Wages::write($this->mosque, '2026-11', [$id => ['seen' => 1234500]], ['day' => '2026-11-30', 'key' => (string) Str::uuid()], $this->mosqueUserId);
        Pays::pay($this->mosque, [$id => 1111100], ['account_id' => $this->cash, 'day' => '2026-12-22', 'key' => (string) Str::uuid(), 'note' => 'ঘরভাড়ার জন্য'], $this->mosqueUserId);
        $this->asMosqueStaff('manager', self::WITHOUT);

        $rows = [
            'account' => DB::table('accounts')->where('business_id', $this->mosque->getKey())->whereIn('code', ['1010', '4971', '4972', '5140', '2020', '1100'])->pluck('id')->all(),
            'party' => [(string) $this->donor->getKey(), (string) $this->member->getKey(), (string) $imam->party_id], 'voucher' => Voucher::query()->pluck('id')->all(), 'entry' => JournalEntry::query()->pluck('id')->all(), 'fund' => ['general'],
        ];
        [$told, $opened] = [[], 0];

        foreach (Route::getRoutes() as $route) {
            $names = $route->parameterNames();

            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'panel') || str_starts_with((string) $route->getName(), 'panel.audit_log.') || count($names) > 1) {
                continue;
            }

            foreach ($names === [] ? [''] : ($rows[$names[0]] ?? []) as $key) {
                $url = '/'.str_replace($names === [] ? '{}' : ['{'.$names[0].'}', '{'.$names[0].'?}'], (string) $key, $route->uri());
                $page = $this->get($url);
                $this->assertLessThan(500, $page->getStatusCode(), $url);
                $page->getStatusCode() === 200 && $opened++;
                $html = $page->getStatusCode() === 200 ? (string) $page->getContent() : '';

                foreach (self::WORDS as $word) {
                    str_contains($html, $word) && $told[] = $word.' on '.$url;
                }
            }
        }

        $this->assertSame([], $told);
        $this->assertGreaterThan(100, $opened);
    }
}
