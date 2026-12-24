<?php

namespace App\Modules\HomeReports\Tests;

use App\Models\Business;
use App\Modules\Home\Tests\HomeSetup;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M13.06, M52.06 The own book of a person stands apart from the businesses in the combined view. Hand-written (batch 32). */
class CombinedHomeTest extends TestCase
{
    use HomeSetup;
    use RefreshDatabase;

    public function test_a_home_is_never_added_into_the_profit_of_businesses(): void
    {
        $this->setUpHome();
        $this->homeEntry('income', '4030', 40000_00, '2026-12-05', '1020');
        $this->homeEntry('expense', '5130', 12345_00, '2026-12-10', '1020');
        $shop = $this->shop();
        Posting::post($shop, '2026-12-11', ['1010' => ['debit' => 7000_00], '4010' => ['credit' => 7000_00]], $shop);

        $page = $this->get(route('panel.profit_loss.combined', ['period' => 'this_fy']))->assertOk();
        $page->assertSee('নিজের ও পরিবারের হিসাব')->assertSeeInOrder(['নমুনা দোকান', 'নমুনা নিজের হিসাব', 'বাকি থাকল', '৳২৭,৬৫৫']);
        $this->assertSame([1, 7000_00, ['নমুনা দোকান'], ['নমুনা নিজের হিসাব']], [$page->viewData('ownedCount'), $page->viewData('total')['profit'],
            array_map(fn ($r) => $r['business']->name, $page->viewData('rows')), array_map(fn ($r) => $r['business']->name, $page->viewData('homes'))]);

        $this->withSession(['locale' => 'en'])->get(route('panel.profit_loss.combined'))->assertOk()->assertSee('Own and family books')->assertDontSee('profit_loss.combined');
    }

    private function shop(): Business
    {
        $shop = BusinessSetup::create($this->homeOwner, ['name' => 'নমুনা দোকান', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        BusinessBooks::setUp($shop);

        return $shop;
    }
}
