<?php

namespace App\Modules\Agents\Tests;

use App\Models\User;
use App\Modules\Agents\Support\AgentJobs;
use App\Modules\Agents\Support\AgentMoney;
use App\Modules\Agents\Support\Agents;
use App\Modules\Agents\Support\AgentSettings;
use App\Modules\Cod\Support\CodRecords;
use App\Modules\Disputes\Tests\DisputeTestSetup;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** M19.06, M19.07 An order the buyer paid online: the agent takes no money, the provider pays the seller, the seller owes the fee. Added by hand (batch 17). */
class AgentOnlineOrderTest extends TestCase
{
    use DisputeTestSetup, RefreshDatabase;

    public function test_nothing_is_taken_at_the_door_and_the_fee_is_due(): void
    {
        AgentSettings::fake(['enabled' => 1]);
        $user = User::factory()->create();
        $zones = array_map(fn ($u) => ['district' => 'dhaka', 'upazila' => $u, 'unions' => []], ['সাভার', 'ধামরাই']);
        $agent = Agents::apply($user, ['name' => 'সোহেল রানা', 'nid' => '1234567890', 'birth_date' => '1995-04-10', 'relative_name' => 'রহিমা', 'relative_mobile' => '+8801811223344', 'transport' => 'van', 'days' => ['sat'], 'from_time' => '09:00', 'to_time' => '18:00', 'note' => null],
            $zones, array_map(fn () => UploadedFile::fake()->image('a.jpg', 30, 30), array_flip(['photo', 'nid_front', 'nid_back'])));
        $agent = Agents::approve($agent, $zones, 100000, 2, $this->ownerId);

        $this->asBuyer($this->buyer);
        $order = $this->part($this->pays($this->waiting()));
        SellerOrders::accept($this->business, $order, $this->ownerId);
        SellerOrders::pack($this->business, $order, $this->ownerId);
        $job = AgentJobs::take($agent, AgentJobs::offer($this->business, $order->refresh(), null, $this->ownerId));
        $this->assertSame(0, $job->collect_paisa);
        $job = AgentJobs::fetched($agent, $job, (string) $job->fetch_code, (string) $user->id);
        $this->asBuyer($user);
        $this->get(route('agent.jobs.show', $job))->assertOk()->assertSee('কিছু নেবেন না');
        $this->post(route('agent.jobs.delivered', $job), ['photo' => UploadedFile::fake()->image('door.jpg', 30, 30)])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame([SellerOrder::DELIVERED, true, null, 0, 'due'], [$order->state, $order->isPaid(), CodRecords::of($order), AgentMoney::held($agent)->count(), $job->refresh()->fee_state]);
        AgentSettings::fake(null);
    }
}
