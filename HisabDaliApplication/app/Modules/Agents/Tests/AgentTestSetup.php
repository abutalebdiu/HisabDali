<?php

namespace App\Modules\Agents\Tests;

use App\Models\User;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Models\AgentSettlement;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Agents\Support\AgentJobs;
use App\Modules\Agents\Support\Agents;
use App\Modules\Agents\Support\AgentSettings;
use App\Modules\CodRemits\Support\CodRemitSettings;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * The seller of ShopOrderTestSetup (Savar) with agents switched on, and short
 * ways to an approved agent of Savar and Dhamrai and to an order they carry.
 * Fees: ৳40 inside Savar, ৳60 to Dhamrai. Five kilos cost ৳550 and ৳50
 * delivery: ৳600. Added by hand (batch 17).
 */
trait AgentTestSetup
{
    use ShopOrderTestSetup {
        setUp as setUpShop;
        tearDown as tearDownShop;
    }

    protected function setUp(): void
    {
        $this->setUpShop();
        Http::preventStrayRequests();
        Storage::fake(config('filesystems.default'));
        Storage::fake('local');
        AgentSettings::fake(['enabled' => 1]);
        CodRemitSettings::fake();
        CommissionSettings::fake(['enabled' => false]);
    }

    protected function tearDown(): void
    {
        AgentSettings::fake(null);
        CodRemitSettings::fake(null);
        CommissionSettings::fake(null);
        $this->travelBack();
        $this->tearDownShop();
    }

    /** Codes at the door on, as in real life. */
    private function withDoorCode(): void
    {
        ShopRules::fake(['door_code' => true]);
    }

    private function picture(string $name = 'photo.jpg', int $w = 40): UploadedFile
    {
        return UploadedFile::fake()->image($name, $w, 30);
    }

    /** What /agent/apply sends, with Bangla digits. @param array<string, mixed> $over */
    private function application(array $over = []): array
    {
        return array_replace([
            'name' => 'সোহেল রানা', 'nid' => '১২৩৪ ৫৬৭ ৮৯০', 'birth_date' => '1995-04-10', 'relative_name' => 'রহিমা বেগম', 'relative_mobile' => '০১৮১১-২২৩৩৪৪', 'transport' => 'motorcycle', 'days' => ['sat', 'sun', 'mon'],
            'from_time' => '০৯:০০', 'to_time' => '18:00', 'district' => 'dhaka', 'zones' => [['upazila' => 'সাভার', 'unions' => ''], ['upazila' => 'ধামরাই', 'unions' => '']], 'note' => 'আগে কুরিয়ারে কাজ করেছি', 'agree' => '1',
            'papers' => ['photo' => $this->picture('me.jpg'), 'nid_front' => $this->picture('front.jpg', 50), 'nid_back' => $this->picture('back.jpg', 60)],
        ], $over);
    }

    /** An approved agent. @param array<string, mixed> $over cash (taka), jobs, transport, zones [upazila => unions] */
    private function agent(string $name = 'সোহেল রানা', array $over = []): DeliveryAgent
    {
        $user = User::factory()->create(['name' => $name]);
        $zones = [];

        foreach ($over['zones'] ?? ['সাভার' => [], 'ধামরাই' => []] as $upazila => $unions) {
            $zones[] = ['district' => 'dhaka', 'upazila' => $upazila, 'unions' => $unions];
        }

        $agent = Agents::apply($user, [
            'name' => $name, 'nid' => (string) random_int(1000000000, 9999999999), 'birth_date' => '1995-04-10', 'relative_name' => 'রহিমা বেগম', 'relative_mobile' => '+8801811223344', 'transport' => $over['transport'] ?? 'motorcycle',
            'days' => ['sat', 'sun'], 'from_time' => '09:00', 'to_time' => '18:00', 'note' => null,
        ], $zones, ['photo' => $this->picture(), 'nid_front' => $this->picture(), 'nid_back' => $this->picture()]);

        return Agents::approve($agent, $zones, ($over['cash'] ?? 5000) * 100, $over['jobs'] ?? 5, (string) User::factory()->create()->id);
    }

    /** The agent on their phone; no business is open. */
    private function asAgent(DeliveryAgent $agent): void
    {
        $this->asBuyer(User::query()->findOrFail($agent->user_id));
    }

    /** Packed and waiting. @param array<string, mixed> $buyer */
    private function packed(int $kg = 5, array $buyer = []): SellerOrder
    {
        $order = $this->order($kg, ['buyer' => array_replace(['name' => 'করিম মিয়া', 'mobile' => '01712345678', 'district' => 'dhaka', 'upazila' => 'ধামরাই', 'address' => 'বাসা ৫, কলেজ রোড', 'note' => null], $buyer)]);
        SellerOrders::accept($this->business, $order, $this->ownerId);

        return SellerOrders::pack($this->business, $order, $this->ownerId);
    }

    /** Offered to this agent and taken. */
    private function taken(DeliveryAgent $agent, ?SellerOrder $order = null): AgentJob
    {
        return AgentJobs::take($agent, AgentJobs::offer($this->business, $order ?? $this->packed(), (string) $agent->id, $this->ownerId));
    }

    private function carried(DeliveryAgent $agent, ?SellerOrder $order = null): AgentJob
    {
        $job = $this->taken($agent, $order);

        return AgentJobs::fetched($agent, $job, (string) $job->fetch_code, (string) $agent->user_id);
    }

    /** With the buyer, the money with the agent. */
    private function brought(DeliveryAgent $agent, int $kg = 5): AgentJob
    {
        return AgentJobs::deliver($agent, $this->carried($agent, $this->packed($kg)), ['code' => null, 'why' => null], $this->picture(), (string) $agent->user_id);
    }

    private function settlement(): AgentSettlement
    {
        return AgentSettlement::query()->withoutGlobalScopes()->orderByDesc('number')->firstOrFail();
    }

    private function heading(): string
    {
        return (string) array_key_first(CategoryVouchers::categoryOptions('expense'));
    }

    /** Debit less credit, paisa. */
    private function books(string $accountId): int
    {
        return (int) DB::table('ledger_lines')->where('account_id', $accountId)->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n');
    }

    private function heard(string $userId, string $type): int
    {
        return DB::table('notifications')->where('user_id', $userId)->where('type', $type)->where('channel', 'in_app')->count();
    }
}
