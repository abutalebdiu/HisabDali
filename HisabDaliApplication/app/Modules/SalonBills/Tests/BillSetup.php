<?php

namespace App\Modules\SalonBills\Tests;

use App\Models\BusinessModule;
use App\Models\Unit;
use App\Models\Voucher;
use App\Models\ProductCategory;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonPackages\Models\SalonCard;
use App\Modules\SalonPackages\Models\SalonPackage;
use App\Modules\SalonPackages\Models\SalonPlan;
use App\Modules\SalonPackages\Support\Cards;
use App\Modules\SalonPackages\Support\Packages;
use App\Modules\SalonPackages\Support\Plans;
use App\Modules\SalonServices\Tests\SalonSetup;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vat\Models\VatRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M42.03 The salon of SalonSetup with POS on, a shampoo (10 in the store, cost ৳150, price ৳250), and short ways to sell. Added by hand (batch 26). */
trait BillSetup
{
    use SalonSetup;

    protected Item $shampoo;

    protected string $cash;

    protected string $userId;

    protected function setUpBills(): void
    {
        $this->setUpSalon();
        BusinessBooks::setUp($this->salon);
        BusinessModule::query()->updateOrCreate(['business_id' => $this->salon->getKey(), 'module' => 'M14'], ['enabled' => true]);
        $this->userId = (string) $this->salonOwner->getKey();
        $piece = (string) Unit::query()->where('key', 'piece')->value('id');
        $this->shampoo = new Item;
        $this->shampoo->forceFill([
            'business_id' => $this->salon->getKey(), 'item_type' => 'goods', 'name' => 'শ্যাম্পু', 'name_en' => 'Shampoo', 'code' => 'SH001', 'category_id' => ProductCategory::query()->value('id'),
            'base_unit_id' => $piece, 'buy_price' => 150, 'sell_price' => 250, 'track_stock' => true, 'status' => Item::ACTIVE,
        ])->save();
        OpeningStock::create($this->salon, [['item_id' => $this->shampoo->id, 'store_id' => Stores::ensureDefault($this->salon)->id, 'qty' => '10', 'unit_id' => $piece, 'rate' => '150']], '2026-12-22', userId: $this->userId);
        $this->cash = (string) SalesBook::cashAccountId($this->salon);
    }

    /** @param array<string, mixed> $over */
    protected function bill(array $services, array $over = []): SalonBill
    {
        return Bills::create($this->salon, $over + ['form_key' => (string) Str::uuid(), 'services' => $services, 'payments' => [['account_id' => $this->cash, 'amount' => null]], 'auto_pay' => true], $this->userId);
    }

    /** "10 facials for ৳8,000, 6 months" unless told otherwise. @param array<string, mixed> $over */
    protected function packagePlan(array $over = []): SalonPlan
    {
        return Plans::save($this->salon, null, $over + ['kind' => 'package', 'name' => '১০টা ফেসিয়াল', 'name_en' => '10 facials', 'price_paisa' => 800000, 'months' => 6, 'back_percent' => 100, 'services' => [(string) $this->facial->getKey() => 10]], $this->userId);
    }

    protected function cardPlan(array $over = []): SalonPlan
    {
        return Plans::save($this->salon, null, $over + ['kind' => 'card', 'name' => 'সোনালি কার্ড', 'name_en' => 'Gold card', 'price_paisa' => 100000, 'months' => 12, 'services_bp' => 1000, 'goods_bp' => 500], $this->userId);
    }

    protected function soldPackage(?SalonPlan $plan = null, array $over = []): SalonPackage
    {
        return Packages::sell($this->salon, $plan ?? $this->packagePlan(), $this->salma, $over + $this->paidAll(), $this->userId)['package'];
    }

    protected function soldCard(?SalonPlan $plan = null, array $over = []): SalonCard
    {
        return Cards::sell($this->salon, $plan ?? $this->cardPlan(), $this->salma, $over + $this->paidAll(), $this->userId)['card'];
    }

    /** @return array<string, mixed> */
    protected function paidAll(): array
    {
        return ['form_key' => (string) Str::uuid(), 'payments' => [['account_id' => $this->cash, 'amount' => null]], 'auto_pay' => true];
    }

    /** 15% on everything, on top of the prices or inside of them. */
    protected function vatOn(bool $inclusive): void
    {
        $this->put(route('panel.vat.settings_update'), ['registration' => 'registered', 'bin' => '000-123-456-0101', 'enabled' => '1', 'prices_include_vat' => $inclusive ? '1' : '0', 'purchase_vat' => '0', 'default_rate_id' => '', 'signer_name' => 'রহিমা', 'signer_title' => 'মালিক'])->assertSessionHasNoErrors();
        $this->salon->refresh();
        VatRate::query()->withoutGlobalScope('business')->where('business_id', $this->salon->getKey())->where('kind', 'standard')->sole();
    }

    /** Debits less credits of an account of the salon, of one party when given. */
    protected function balance(string $code, ?string $partyId = null): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->salon->getKey())->where('accounts.code', $code)
            ->when($partyId, fn ($q) => $q->where('ledger_lines.party_id', $partyId))->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
    }

    protected function voucherOf(string $type): ?Voucher
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $this->salon->getKey())->where('voucher_type', $type)->latest('created_at')->first();
    }
}
