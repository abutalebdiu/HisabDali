<?php

namespace App\Modules\Disputes\Tests;

use App\Models\User;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Complaints\Support\ComplaintSettings;
use App\Modules\Disputes\Models\Dispute;
use App\Modules\Disputes\Support\DisputeSettings;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OnlinePayments\Tests\OnlinePaymentTestSetup;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The seller of OnlinePaymentTestSetup with 10% commission, one buyer with an
 * account, and short ways to a dispute. Five kilos cost ৳550 and ৳50
 * delivery: ৳600, commission ৳55. Added by hand (batch 16).
 */
trait DisputeTestSetup
{
    use OnlinePaymentTestSetup {
        setUp as setUpPayments;
        tearDown as tearDownPayments;
    }

    private User $buyer;

    protected function setUp(): void
    {
        $this->setUpPayments();
        ComplaintSettings::fake();
        DisputeSettings::fake();
        Storage::fake(config('filesystems.default'));
        Storage::fake('local');
        $this->rule('10');
        $this->buyer = User::factory()->create(['district' => null, 'upazila' => null, 'mobile' => '01755667788']);
    }

    protected function tearDown(): void
    {
        ComplaintSettings::fake(null);
        DisputeSettings::fake(null);
        $this->tearDownPayments();
    }

    /** Paid online and with the buyer; the money is at the company. */
    private function online(): SellerOrder
    {
        $this->asBuyer($this->buyer);
        $order = $this->part($this->pays($this->waiting()));

        return $this->bring($order);
    }

    /** Paid at the door. @param string|null $accountId null = the courier has the money */
    private function atDoor(?string $accountId = 'cash'): SellerOrder
    {
        $this->asBuyer($this->buyer);
        $this->add('5');
        $order = $this->place(600)->parts()->withoutGlobalScope('business')->sole();

        return $this->bring($order, $accountId === 'cash' ? $this->cash : $accountId);
    }

    private function bring(SellerOrder $order, ?string $accountId = null, bool $deliver = true): SellerOrder
    {
        SellerOrders::accept($this->business, $order, $this->ownerId);
        SellerOrders::pack($this->business, $order, $this->ownerId);
        $order = SellerOrders::handOver($this->business, $order, ['carrier_kind' => 'courier', 'carrier_name' => 'পথিক কুরিয়ার'], $this->ownerId);

        return $deliver ? SellerOrders::delivered($this->business, $order, $accountId, $this->ownerId, ['holder' => 'carrier']) : $order;
    }

    /** The money went to the seller already. */
    private function sentOn(SellerOrder $order): SellerOrder
    {
        $this->travel(4)->days();
        Holds::release($this->hold($order), 'BK-1', now('Asia/Dhaka')->toDateString(), null);

        return $order->refresh();
    }

    /** The buyer wanted so many kilos to go back and the seller said no. */
    private function refused(SellerOrder $order, int $kg = 2): OrderReturn
    {
        $return = OrderReturns::ask($order, [$this->lineOf($order) => $kg * 1000], 'damaged', 'পোকা ধরা', (string) $this->buyer->id);

        return OrderReturns::refuse($return, 'পণ্য ঠিক ছিল', $this->ownerId);
    }

    /** A complaint HisabDali looks at. */
    private function complained(SellerOrder $order, string $kind = 'less'): Complaint
    {
        return Complaints::askHelp(Complaints::openForOrder($order->fresh(), $kind, 'ওজনে আধা কেজি কম', [], (string) $this->buyer->id), (string) $this->buyer->id);
    }

    private function lineOf(SellerOrder $order): string
    {
        return (string) $order->lines()->withoutGlobalScopes()->firstOrFail()->id;
    }

    /** The buyer's form. @param array<string, mixed> $over */
    private function askFor(SellerOrder $order, array $over = [])
    {
        $this->asBuyer($this->buyer);

        return $this->post(route('shop.order.dispute.store', [$order->shopOrder->number, $order->number]), array_replace(['wants' => 'all', 'body' => 'অর্ধেক ডাল পোকা ধরা'], $over));
    }

    private function dispute(SellerOrder $order, array $over = []): Dispute
    {
        $this->askFor($order, $over)->assertSessionHasNoErrors()->assertRedirect();

        return $this->newest();
    }

    private function newest(): Dispute
    {
        return Dispute::query()->orderByDesc('number')->firstOrFail();
    }

    /** The seller answers, so that HisabDali can decide. */
    private function answered(Dispute $dispute): Dispute
    {
        $this->asSeller();
        $this->post(route('panel.disputes.write', $dispute->number), ['body' => 'ওজন ঠিক ছিল'])->assertSessionHasNoErrors()->assertSessionHas('success');

        return $dispute->refresh();
    }

    /** @param array<string, mixed> $over */
    private function decide(Dispute $dispute, string $decision, array $over = [])
    {
        return $this->post(route('admin.disputes.decide', $dispute->number), $over + ['decision' => $decision, 'note' => 'ছবি দেখে ঠিক করা হয়েছে']);
    }

    private function heading(): string
    {
        return (string) array_key_first(CategoryVouchers::categoryOptions('expense'));
    }

    /** The seller gives the money back. @param array<string, mixed> $over */
    private function giveBack(Dispute $dispute, array $over = [])
    {
        $this->asSeller();

        return $this->post(route('panel.disputes.paid', $dispute->number), $over + ['account_id' => $this->cash, 'category_id' => $this->heading(), 'paid_on' => now('Asia/Dhaka')->toDateString(), 'paid_how' => 'bkash', 'paid_ref' => 'BK৭৭AA']);
    }

    private function heard(string $userId, string $type): int
    {
        return DB::table('notifications')->where('user_id', $userId)->where('type', $type)->where('channel', 'in_app')->count();
    }
}
