<?php

namespace App\Modules\MosquePublic\Tests;

use App\Models\User;
use App\Modules\CommunityPeople\Database\Seeders\MosqueDemoSeeder;
use App\Modules\CommunityPeople\Tests\MosqueSetup;
use App\Modules\MosquePublic\Models\MosquePublicAccount;
use App\Modules\MosquePublic\Support\PublicAccounts;
use App\Modules\MosquePublic\Support\PublicPage;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M48.06 The demo mosque: two published months behind its QR code, marked as invented, in step with its books. Added by hand (batch 30). */
class PublicDemoTest extends TestCase
{
    use MosqueSetup;
    use RefreshDatabase;

    public function test_two_months_are_published_once(): void
    {
        $this->setUpMosque();
        CurrentBusiness::clear();
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(MosqueDemoSeeder::class);
        $this->seed(MosqueDemoSeeder::class);
        $mosque = MosqueDemoSeeder::business();
        $rows = MosquePublicAccount::query()->withoutGlobalScope('business')->where('business_id', $mosque->id)->get();
        $this->assertSame(['2026-10', '2026-11'], $rows->where('state', 'published')->map->ym()->sort()->values()->all());
        $this->assertCount(2, $rows);
        // Nothing was entered in these months after they were published.
        $this->assertTrue($rows->every(fn ($row) => PublicAccounts::matches($mosque, $row)));

        $this->flushSession();
        auth()->guard('web')->logout();
        $this->get(route('qr.accounts', PublicPage::code($mosque)->token))->assertOk()->assertSee('নমুনা হিসাব')->assertSee('নমুনা: আলহাজ্ব শফিকুর রহমান')->assertDontSee('রওশন আরা')->assertDontSee('8801911');
    }
}
