<?php

namespace App\Modules\HotelAgents\Tests;

use App\Models\Voucher;
use App\Modules\HotelAgents\Database\Seeders\HotelAgentDemo;
use App\Modules\HotelAgents\Models\HotelAgent;
use App\Modules\HotelAgents\Models\HotelAgentStay;
use App\Modules\HotelAgents\Support\AgentBook;
use App\Modules\HotelAgents\Support\Agents;
use App\Modules\HotelBills\Support\StayMoney;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Tests\HotelSetup;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M69.05 The pages of agents: Bangla digits, who sees what, another business, English, paper, the demo. Started from "php artisan hisab:crud hotel_agents", then written by hand (batch 41). */
class HotelAgentPagesTest extends TestCase
{
    use HotelSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHotel();
    }

    private function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(hotel_agents|reports|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }

    private function agent(): HotelAgent
    {
        return Agents::save($this->hotel, null, ['party_name' => 'Agent One', 'party_mobile' => '+8801799887755', 'percent' => '10', 'base' => 'rooms', 'taker' => 'agent', 'state' => 'open'], $this->by);
    }

    /** Two nights billed, the agent took the money. */
    private function left(HotelAgent $agent): HotelStay
    {
        $this->clock('2026-12-27 14:00');
        $stay = $this->inHouse(['arrive_on' => '2026-12-27', 'leave_on' => '2026-12-29', 'agent_id' => (string) $agent->id, 'agent_ref' => 'REF-77']);
        $this->clock('2026-12-29 11:00');

        return StayMoney::checkOut($stay, ['form_key' => (string) Str::uuid(), 'agent' => '6000'], $this->by);
    }

    public function test_an_agent_is_written_in_bangla_changed_and_deleted(): void
    {
        $this->clean($this->get(route('panel.hotel_agents.index')))->assertSee('এখনো কোনো এজেন্ট নেই');
        $this->clean($this->get(route('panel.hotel_agents.create')));
        $data = ['party_name' => 'ঘুরি ট্রাভেল', 'party_mobile' => '০১৭১২৩৪৫৬৭৮', 'percent' => '১২.৫', 'base' => 'rooms', 'taker' => 'hotel', 'state' => 'open'];
        $this->post(route('panel.hotel_agents.store'), ['party_name' => ''] + $data)->assertSessionHasErrors('party_id');
        $this->post(route('panel.hotel_agents.store'), ['percent' => '১০১'] + $data)->assertSessionHasErrors('percent');
        $this->post(route('panel.hotel_agents.store'), ['note' => 'কল ০১৭১২৩৪৫৬৭৮'] + $data)->assertSessionHasErrors('note');
        $this->post(route('panel.hotel_agents.store'), $data)->assertSessionHasNoErrors();
        $agent = HotelAgent::query()->with('party')->sole();
        $this->assertSame([1250, '+8801712345678'], [$agent->permyriad, $agent->party->mobile]);
        $this->assertEqualsCanonicalizing(['customer', 'supplier'], array_values(array_intersect($agent->party->roleKeys(), ['customer', 'supplier', 'worker'])));
        $this->post(route('panel.hotel_agents.store'), ['party_id' => (string) $agent->party_id, 'party_name' => ''] + $data)->assertSessionHasErrors('party_id');
        $this->clean($this->get(route('panel.hotel_agents.edit', $agent)))->assertSee('১২.৫');
        $this->put(route('panel.hotel_agents.update', $agent), ['percent' => '', 'state' => 'closed'] + $data)->assertSessionHasNoErrors();
        $this->assertSame([null, 'closed'], [$agent->fresh()->permyriad, $agent->fresh()->state]);
        $this->clean($this->get(route('panel.hotel_agents.show', $agent)))->assertSee('কমিশন ঠিক হয়নি')->assertDontSee('৫৬৭৮');
        $this->delete(route('panel.hotel_agents.destroy', $agent))->assertSessionHasNoErrors();
        $this->assertSame(0, HotelAgent::query()->count());
    }

    public function test_settling_on_the_page_and_the_statement(): void
    {
        $agent = $this->agent();
        $stay = $this->left($agent);
        $page = $this->clean($this->get(route('panel.hotel_agents.show', $agent)));
        $page->assertSee('৳৬,০০০.০০')->assertSee('৳৬০০.০০')->assertSee('৳৫,৪০০.০০')->assertSee('REF-77')->assertDontSee('করিম');
        $form = ['form_key' => (string) Str::uuid(), 'stays' => [(string) $stay->id], 'got' => '৫,০০০', 'account_id' => $this->cash, 'day' => '২০২৬-১২-২৯'];
        $this->post(route('panel.hotel_agents.settle', $agent), ['stays' => []] + $form)->assertSessionHasErrors('stays');
        $this->post(route('panel.hotel_agents.settle', $agent), ['got' => '৫৪০১'] + $form)->assertSessionHasErrors('got');
        $this->post(route('panel.hotel_agents.settle', $agent), $form)->assertSessionHasNoErrors();
        $this->assertStringContainsString('আরও ৳৪০০.০০ পাওনা', (string) session('success'));
        $this->post(route('panel.hotel_agents.settle', $agent), $form)->assertSessionHasNoErrors();
        $this->assertSame(40000, AgentBook::account($this->hotel, $agent)['net']);
        $this->clean($this->get(route('panel.hotel_agents.statement', $agent)))->assertSee('৳৪০০.০০');
        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.hotel_agents.statement', [$agent, 'export' => $format]))->assertOk();
        }
    }

    public function test_the_booking_shows_its_agent_and_its_terms_are_changed_there(): void
    {
        $agent = $this->agent();
        $this->clean($this->get(route('panel.hotel_stays.create')))->assertSee('Agent One');
        $stay = $this->left($agent);
        $this->clean($this->get(route('panel.hotel_stays.show', $stay)))->assertSee('Agent One')->assertSee('৳৬০০.০০')->assertSee(route('panel.hotel_agents.agree', $stay), false);
        $terms = ['percent' => '১০', 'base' => 'rooms', 'taker' => 'agent'];
        $this->post(route('panel.hotel_agents.agree', $stay), $terms + ['commission' => '৫০০'])->assertSessionHasErrors('word');
        $this->post(route('panel.hotel_agents.agree', $stay), $terms + ['commission' => '৫০০', 'word' => 'ফোনে কথা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(50000, AgentBook::account($this->hotel, $agent)['owed']);
        // The guest owes nothing now, so nothing more can be with the agent.
        $this->post(route('panel.hotel_agents.guest_paid', $stay), ['form_key' => (string) Str::uuid(), 'agent' => '১'])->assertSessionHasErrors('agent');

        $this->only(['service.hotel.booking.view', 'service.hotel.bill.view']);
        $this->clean($this->get(route('panel.hotel_stays.show', $stay)))->assertDontSee('৳৫০০.০০')->assertDontSee('hotel_agents/', false);
        $this->only(['service.hotel.agent.view']);
        $this->clean($this->get(route('panel.hotel_agents.show', $agent)))->assertDontSee(route('panel.hotel_agents.settle', $agent), false);
        $this->post(route('panel.hotel_agents.settle', $agent), [])->assertForbidden();
        $this->post(route('panel.hotel_agents.agree', $stay), $terms)->assertForbidden();
        $this->get(route('panel.hotel_agents.edit', $agent))->assertForbidden();
        $this->only(['service.hotel.booking.view']);
        $this->get(route('panel.hotel_agents.index'))->assertForbidden();
    }

    public function test_another_hotel_english_no_number_and_the_closed_books(): void
    {
        $agent = $this->agent();
        $agent->forceFill(['note' => 'Agreed in May'])->save();
        $stay = $this->left($agent);
        $urls = [route('panel.hotel_agents.index'), route('panel.hotel_agents.show', $agent), route('panel.hotel_agents.edit', $agent), route('panel.hotel_agents.create'), route('panel.hotel_agents.statement', $agent)];

        foreach ($urls as $url) {
            $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
            $html = str_replace([$this->hotel->name, 'করিম সাহেব', 'নগদ', '০১২৩৪৫৬৭৮৯', '০-৯'], '', (string) preg_replace('/<(script|style|header|aside|footer)\b.*?<\/\1>/su', '', $html));
            $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
            $this->assertStringNotContainsString('799887755', $html, $url);
        }

        Agents::forget($this->by);
        $this->assertSame('Agreed in May', $agent->fresh()->note); // the hotel is open
        DB::table('businesses')->where('id', $this->hotel->id)->update(['status' => 'closed']);
        Agents::forget($this->by);
        $this->assertNull($agent->fresh()->note);

        $this->signInOwner('hotel');
        foreach (['show', 'statement', 'edit'] as $route) {
            $this->assertContains($this->get(route('panel.hotel_agents.'.$route, $agent))->status(), [403, 404]);
        }
        $this->assertContains($this->post(route('panel.hotel_agents.agree', $stay), ['percent' => '1', 'base' => 'rooms', 'taker' => 'hotel'])->status(), [403, 404]);
    }

    public function test_the_demo_stands_once(): void
    {
        HotelAgentDemo::fill($this->hotel, $this->by);
        HotelAgentDemo::fill($this->hotel, $this->by);
        $of = AgentBook::account($this->hotel, $agent = HotelAgent::query()->with('party')->sole());
        $this->assertSame([2, 600000, 60000], [count($of['rows']), $of['due'], $of['owed']]);
        $this->assertSame(0, Party::query()->whereKey($agent->party_id)->whereNotNull('mobile')->count());
        // The tables were rolled back and made again: the papers are not written twice.
        DB::table('hotel_stays')->update(['agent_id' => null]);
        HotelAgentStay::query()->delete();
        HotelAgent::query()->delete();
        HotelAgentDemo::fill($this->hotel, $this->by);
        $this->assertSame([1, 1], [HotelAgent::query()->count(), Voucher::query()->where('voucher_type', 'hotel_agent_due')->count()]);
    }
}
