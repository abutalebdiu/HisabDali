<?php

namespace App\Modules\HotelAgents\Tests;

use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\Voucher;
use App\Modules\ConProjects\Tests\WalksPages;
use App\Modules\HotelAgents\Support\Agents;
use App\Modules\HotelBills\Support\StayMoney;
use App\Modules\HotelStays\Tests\HotelSetup;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M69.05 The commission of an agent stands among the common expenses with sum and day; whose it is and for which booking only for who may see agents. Added by hand (batch 51). */
class AgentNamesTest extends TestCase
{
    use HotelSetup;
    use RefreshDatabase;
    use WalksPages;

    public function test_the_common_pages_name_no_agent_to_who_may_not_see_agents(): void
    {
        $this->setUpHotel();
        $agent = Agents::save($this->hotel, null, ['party_name' => 'Agent One', 'party_mobile' => '+8801799887755', 'percent' => '10', 'base' => 'rooms', 'taker' => 'agent', 'state' => 'open'], $this->by);
        $this->clock('2026-12-27 14:00');
        $stay = $this->inHouse(['arrive_on' => '2026-12-27', 'leave_on' => '2026-12-29', 'agent_id' => (string) $agent->id, 'agent_ref' => 'REF-77']);
        $this->clock('2026-12-29 11:00');
        StayMoney::checkOut($stay, ['form_key' => (string) Str::uuid(), 'agent' => '6000'], $this->by);
        $expense = Voucher::query()->where('voucher_type', 'expense')->sole();
        $entry = JournalEntry::query()->where('posting_rule', 'hotel_commission.v1')->sole();
        $links = [route('panel.expenses.index', [], false), route('panel.expenses.index', ['q' => 'কমিশন'], false), route('panel.expenses.show', $expense, false), route('panel.vouchers.index', ['type' => 'expense'], false), route('panel.vouchers.show', $expense, false), route('panel.journal.index', [], false),
            route('panel.journal.show', $entry, false), '/panel/reports/expense?group_by=party', '/panel/reports/expense?group_by=voucher', '/panel/reports/expense?group_by=account', '/panel/cashbook'];
        $this->assertNotSame([], $this->pagesThatName($links, ['Agent One'], 8));

        $role = Role::query()->withoutGlobalScope('business')->where('business_id', $this->hotel->getKey())->where('key', 'manager')->firstOrFail();
        $role->syncPermissions(array_values(array_diff(Permissions::templates()['manager'], ['service.hotel.agent.view', 'service.hotel.agent.manage'])));
        $this->signInStaff($this->hotel, 'manager');
        // The pickers of a filter still hold the agent as a person of the business; he is not tied to a sum there.
        $named = array_filter($links, function (string $link) {
            $html = (string) $this->get($link)->assertOk()->getContent();

            return str_contains((string) preg_replace('#<option\b.*?</option>#s', '', $html), 'Agent One');
        });
        $this->assertSame([], array_values($named));
        $this->get(route('panel.expenses.show', $expense))->assertSee('৬০০')->assertSee(__('payroll.hidden_person'));
        $this->get(route('panel.vouchers.index', ['type' => 'expense', 'q' => 'কমিশন']))->assertOk()->assertDontSee((string) $expense->number);
        $this->get(route('panel.expenses.index', ['party_id' => (string) $agent->party_id, 'party' => (string) $agent->party_id]))->assertOk()->assertDontSee((string) $expense->number);

        $this->travel(1)->hours();
        // Batch 51: nor does the phone get whose it is, neither with the voucher nor with the entry.
        $changes = $this->getJson(route('panel.api_sync_pull', ['entities' => 'voucher,ledger_entry', 'limit' => 500]))->assertOk()->json('changes');
        // What the agent owes the hotel is an ordinary due; his commission is not told.
        $phone = (string) json_encode([collect($changes['voucher'])->firstWhere('id', (string) $expense->id), collect($changes['ledger_entry'])->firstWhere('id', (string) $entry->id)], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString((string) $expense->number, $phone);
        foreach ([(string) $agent->party_id, 'Agent One', 'REF-77'] as $not) {
            $this->assertStringNotContainsString($not, $phone);
        }
        foreach ([route('panel.parties.show', $agent->party_id), route('panel.dues.show', $agent->party_id), route('panel.vouchers.print', $expense)] as $link) {
            $html = (string) $this->get($link)->getContent();
            $this->assertFalse(str_contains($html, 'Agent One') && str_contains($html, (string) $expense->number), $link);
        }
    }
}
