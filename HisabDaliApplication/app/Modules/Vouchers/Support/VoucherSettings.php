<?php

namespace App\Modules\Vouchers\Support;

/**
 * Voucher settings from config('hisabdali.vouchers.*'), with the batch-4
 * defaults below used until that block is added to config/hisabdali.php
 * (see the batch report, CONFIG). Code reads them only through here.
 */
final class VoucherSettings
{
    public const DEFAULTS = [
        // voucher_type => class implementing VoucherType (M13.12). Each owner writes its class.
        'types' => [
            'opening_balance' => \App\Modules\Vouchers\Support\Types\OpeningBalanceType::class,
            'account_transfer' => \App\Modules\Vouchers\Support\Types\AccountTransferType::class,
            'owner_money' => \App\Modules\Vouchers\Support\Types\OwnerMoneyType::class,
            'inter_business' => \App\Modules\Vouchers\Support\Types\InterBusinessType::class,
            'purchase' => \App\Modules\Purchases\Support\Types\PurchaseType::class,
            'purchase_return' => \App\Modules\Purchases\Support\Types\PurchaseReturnType::class,
            'supplier_payment' => \App\Modules\Purchases\Support\Types\SupplierPaymentType::class,
            'sale' => \App\Modules\Sales\Support\Types\SaleType::class,
            'sale_return' => \App\Modules\Sales\Support\Types\SaleReturnType::class,
            'collection' => \App\Modules\Sales\Support\Types\CollectionType::class,
            'expense' => \App\Modules\IncomeExpense\Support\Types\ExpenseType::class,
            'income' => \App\Modules\IncomeExpense\Support\Types\IncomeType::class,
            'cash_count' => \App\Modules\Cashbook\Support\Types\CashCountType::class,
            'loan_received' => \App\Modules\Loans\Support\Types\LoanReceivedType::class,
            'loan_repayment' => \App\Modules\Loans\Support\Types\LoanRepaymentType::class,
            'loan_given' => \App\Modules\Loans\Support\Types\LoanGivenType::class,
            'loan_collected' => \App\Modules\Loans\Support\Types\LoanCollectedType::class,
        ],
        // Number prefix per type (§3.0.10, BR-M13.12-01). Unique across types.
        'prefixes' => [
            'opening_balance' => 'OB',
            'account_transfer' => 'TR',
            'owner_money' => 'OM',
            'inter_business' => 'IB',
            'purchase' => 'PU',
            'purchase_return' => 'PR',
            'supplier_payment' => 'SP',
            'sale' => 'SL',
            'sale_return' => 'SR',
            'collection' => 'CL',
            'expense' => 'EX',
            'income' => 'IN',
            'cash_count' => 'CA',
            'loan_received' => 'LR',
            'loan_repayment' => 'LP',
            'loan_given' => 'LG',
            'loan_collected' => 'LC',
        ],
        // Owner money keeps the SRS prefixes of its two directions (OC put in, OD taken out).
        'owner_money_prefixes' => ['in' => 'OC', 'out' => 'OD'],
        // Device code of web and server entries (SRV0) and the digits of the sequence.
        'web_device_code' => 'SRV0',
        'sequence_digits' => 4,
        // Reason to reverse (BR-POST-03, MSG-M13.11-04).
        'reason' => [10, 250],
        // Lines on one voucher (ledger.max_lines_per_entry 500 keeps one for the balancing line).
        'max_lines' => 499,
        // Voucher list (PG-W16).
        'per_page' => 25,
        // Default list period: this month (days back from today when no dates are given).
        'list_default_days' => 31,
        // Who may reverse: holders of core.ledger.voucher.reverse; with owner_only_reverse on, only the owner.
        // Business setting reversal_needs_owner_approval (FR-M13.12-15) also limits reversal to the owner
        // until approval requests are built.
        'owner_only_reverse' => false,
        // Opening balances: accounts allowed on a row (BR-M13.08-01, payment accounts always).
        'opening_party_codes' => ['1100', '1110', '2010', '2020'],
        'opening_rows_max' => 60,
        // View key per type: the voucher list shows only the types whose key the member holds (FR-M13.12-19).
        // Types missing here need core.ledger.account.view.
        'view_keys' => [
            'opening_balance' => 'core.ledger.opening.view',
            'account_transfer' => 'core.ledger.transfer.view',
            'owner_money' => 'core.ledger.owner_money.view',
            'inter_business' => 'core.ledger.inter_business.view',
            'purchase' => 'core.purchase.purchase.view',
            'purchase_return' => 'core.purchase.purchase.view',
            'supplier_payment' => 'core.purchase.purchase.view',
            'sale' => 'core.sales.sale.view',
            'sale_return' => 'core.sales.sale.view',
            'collection' => 'core.sales.collection.view',
            'expense' => 'core.ledger.expense.view',
            'income' => 'core.ledger.income.view',
            'cash_count' => 'core.ledger.ledger.view',
            'loan_received' => 'core.ledger.loan.view',
            'loan_repayment' => 'core.ledger.loan.view',
            'loan_given' => 'core.ledger.loan.view',
            'loan_collected' => 'core.ledger.loan.view',
        ],
        // Types only the owner sees in full (FR-M13.09-03); their reversal needs this key too.
        'owner_types' => ['owner_money' => 'core.ledger.owner_money.reverse', 'inter_business' => 'core.ledger.inter_business.reverse',
            // Batch 22 (M38.04): taken back by who may write it.
            'daily_waiver' => 'transport.collection.waiver.create', 'daily_write_off' => 'transport.collection.write_off.create',
            // Batch 26 (M13.19).
            'zakat_paid' => 'core.ledger.zakat.pay',
            // Batch 26 (M79.10).
            'staff_tax_deposit' => 'hr.fund.pay', 'staff_fund_in' => 'hr.fund.pay', 'staff_fund_out' => 'hr.fund.pay', 'gratuity_set' => 'hr.fund.pay',
            // Batch 25 (M33.05).
            'asset_cost' => 'core.asset.depreciation.manage', 'depreciation' => 'core.asset.depreciation.post', 'asset_disposal' => 'core.asset.depreciation.post',
            // Batch 26 (M42.04).
            'salon_commission' => 'service.salon.commission.manage', 'salon_commission_paid' => 'service.salon.commission.pay',
            // Batch 26 (M40.04).
            'charge_bill' => 'transport.charging.log.reverse',
            // Batch 24 (M37.06).
            'incident_cost' => 'transport.vehicle.incident.manage', 'incident_share' => 'transport.vehicle.incident.charge', 'incident_recovery' => 'transport.vehicle.incident.manage',
            // Batch 26 (M40.03).
            'bus_day' => 'transport.city_bus.sheet.close', 'bus_share' => 'transport.city_bus.share.manage', 'bus_owner_pay' => 'transport.city_bus.share.pay',
            // Batch 24 (M39.04).
            'trip_freight' => 'transport.trip.money.reverse', 'trip_receipt' => 'transport.trip.money.reverse', 'trip_reduction' => 'transport.trip.money.reverse',
            // Batch 25 (M30.02).
            'party_set_off' => 'core.ledger.loan.reverse', // batch 35
            'advance_back' => 'core.sales.collection.reverse', 'supplier_bonus' => 'core.purchase.purchase.reverse', // batch 36
            'mill_run' => 'agri.rice_mill.mill.manage', 'lender_money' => 'agri.rice_mill.advance.manage', // batch 37
            'tailor_wage' => 'commerce.tailoring.wage.manage', 'tailor_wage_pay' => 'commerce.tailoring.wage.manage', // batch 38
            'mfs_entry' => 'commerce.mfs_agent.entry.manage', 'mfs_commission' => 'commerce.mfs_agent.commission.manage', 'recharge_load' => 'commerce.mfs_agent.entry.manage', // batch 39
            'bake_run' => 'commerce.bakery.batch.manage', 'baker_wage' => 'commerce.bakery.wage.manage', 'baker_wage_pay' => 'commerce.bakery.wage.manage', 'event_use' => 'service.events.cost.record', // batch 40
            'gear_deposit' => 'service.events.hire.manage', 'gear_deposit_back' => 'service.events.hire.manage', 'hotel_agent_due' => 'service.hotel.agent.manage', 'factory_run' => 'commerce.factory.order.manage', // batch 41
            'factory_wage' => 'commerce.factory.wage.manage', 'factory_wage_pay' => 'commerce.factory.wage.manage', 'furniture_wage' => 'commerce.furniture.wage.manage', 'furniture_wage_pay' => 'commerce.furniture.wage.manage', 'brick_wage' => 'commerce.brick.wage.manage', 'brick_wage_pay' => 'commerce.brick.wage.manage', 'brick_dadon_off' => 'commerce.brick.dadon.manage', 'brick_use' => 'commerce.brick.cost.record', 'furniture_run' => 'commerce.furniture.make.manage', 'furniture_use' => 'commerce.furniture.make.manage', // batch 42
            'brick_worth' => 'commerce.brick.stock.manage', // batch 44
            'brick_stock' => 'commerce.brick.stock.manage', 'school_fee' => 'education.school.fee.manage', 'coaching_fee' => 'education.coaching.fee.manage', 'school_wage' => 'education.school.pay.manage', 'school_wage_pay' => 'education.school.pay.manage', 'school_gift' => 'education.school.gift.manage', // batch 43
            'tutor_fee' => 'education.tutor.fee.manage', 'coaching_pay' => 'education.coaching.pay.manage', 'coaching_pay_out' => 'education.coaching.pay.manage', 'chamber_fee' => 'health.chamber.fee.manage', 'chamber_wage' => 'health.chamber.pay.manage', 'chamber_wage_pay' => 'health.chamber.pay.manage', // batch 44
            'diag_receipt' => 'health.diagnostic.bill.manage', 'diag_refund' => 'health.diagnostic.bill.manage', 'diag_reagent' => 'health.diagnostic.reagent.record', 'referral_fee' => 'health.diagnostic.referrer.manage', 'referral_fee_pay' => 'health.diagnostic.referrer.manage', // batch 45
            'dish_use' => 'service.restaurant.market.record', 'med_return' => 'commerce.pharmacy.return.record', 'med_return_end' => 'commerce.pharmacy.return.record', // batch 46
            'garage_wage' => 'service.garage.wage.manage', 'garage_wage_pay' => 'service.garage.wage.manage', 'hatch_use' => 'agri.fishery.hatchery.record', // batch 47
            'livestock_purchase' => 'agri.livestock.money.reverse', 'livestock_sale' => 'agri.livestock.money.reverse', 'livestock_home_use' => 'agri.livestock.money.reverse',
            'service_plan' => 'commerce.service.plan.manage', 'service_plan_pay' => 'commerce.service.plan.manage', 'service_plan_visit' => 'commerce.service.plan.manage', 'service_plan_end' => 'commerce.service.plan.manage', // batch 48 (M81.16)
            // Batch 26 (M42.03).
            'salon_package' => 'service.salon.package.manage', 'salon_package_use' => 'service.salon.package.manage', 'salon_package_end' => 'service.salon.package.manage', 'salon_package_back' => 'service.salon.package.manage', 'salon_card' => 'service.salon.package.manage', 'salon_card_back' => 'service.salon.package.manage',
            // Batch 27 (M43.05; M44.03, M44.04).
            'laundry_claim' => 'service.laundry.claim.manage', 'laundry_refund' => 'core.sales.collection.reverse',
            'travel_receipt' => 'service.travel.money.manage', 'travel_refund' => 'service.travel.money.manage', 'travel_income' => 'service.travel.money.manage',
            'air_ticket' => 'service.travel.ticket.manage', 'air_ticket_refund' => 'service.travel.ticket.manage',
            // Batch 28 (M44.05; M45.04, M45.05).
            'travel_cost' => 'service.travel.cost.manage', 'travel_cost_done' => 'service.travel.cost.manage', 'travel_cost_back' => 'service.travel.cost.manage',
            'con_material' => 'service.contractor.material.manage', 'con_bill' => 'service.contractor.money.manage', 'con_receipt' => 'service.contractor.money.manage', 'con_security' => 'service.contractor.money.manage', 'con_settle' => 'service.contractor.money.manage',
            // Batch 29 (M46.04, M46.05; M47.02 to M47.04).
            'press_use' => 'service.press.stock.manage', 'press_outside' => 'service.press.outside.bill', 'free_invoice' => 'service.freelance.money.manage', 'free_receipt' => 'service.freelance.money.manage', 'free_withdraw' => 'service.freelance.money.manage', 'free_wallet' => 'service.freelance.money.manage', 'free_team' => 'service.freelance.team.manage', 'free_team_pay' => 'service.freelance.team.manage',
            // Batch 30 (M48.02 to M48.05; M49.01, M49.02).
            'mosque_donation' => 'community.mosque.donation.manage', 'fund_move' => 'community.mosque.fund.manage', 'mosque_wage' => 'community.mosque.pay.manage', 'mosque_wage_pay' => 'community.mosque.pay.manage', 'coop_join' => 'community.association.share.manage', 'coop_share_back' => 'community.association.share.manage', 'coop_saving' => 'community.association.saving.manage', 'coop_saving_back' => 'community.association.saving.manage', 'coop_loan_let' => 'community.association.loan.manage',
            // Batch 31 (M49.05, M50.02, M51.01, M51.02).
            'coop_profit' => 'community.association.profit.manage', 'coop_profit_pay' => 'community.association.profit.manage', 'flat_charge' => 'community.building.charge.manage', 'club_gift' => 'community.club.gift.manage',
            // Batch 32 (M52.03, M52.04, M53.02).
            'home_saving' => 'home.personal.saving.manage', 'home_saving_back' => 'home.personal.saving.manage', 'loan_let_off' => 'home.personal.lending.manage', 'family_cost' => 'home.family.spend.manage', 'family_give' => 'home.family.spend.manage',
            // Batch 33 (M54).
            'mess_give' => 'home.mess.cost.manage', 'mess_own_cost' => 'home.mess.cost.manage', 'mess_back' => 'home.mess.account.manage', 'mess_share' => 'home.mess.account.manage', 'mess_start' => 'home.mess.account.manage',
            // Batch 34 (M55).
            'rent_bill' => 'home.rent.bill.manage', 'rent_take' => 'home.rent.bill.manage', 'rent_advance' => 'home.rent.advance.manage', 'rent_advance_back' => 'home.rent.advance.manage', 'rent_back' => 'home.rent.advance.manage', 'rent_set_off' => 'home.rent.advance.manage', 'rent_let_off' => 'home.rent.bill.manage', 'rent_start' => 'home.rent.advance.manage', 'rent_move' => 'home.rent.advance.manage',
            // Batch 50 (M07.03).
            'wage_advance' => 'agri.labor.advance.reverse', 'advance_return' => 'agri.labor.advance.reverse', 'wage_payment' => 'agri.labor.wage.reverse',
            // Batch 24 (M39.03).
            'rental_receipt' => 'transport.rental.money.reverse', 'rental_deposit' => 'transport.rental.money.reverse', 'rental_invoice' => 'transport.rental.money.reverse', 'rental_deposit_back' => 'transport.rental.money.reverse', 'rental_refund' => 'transport.rental.money.reverse'],
        // Key that shows the ledger entry on the voucher page (FR-M13.12-21).
        'ledger_view_key' => 'core.ledger.ledger.view',
        // Modules that keep a record next to their vouchers and follow a reversal (VoucherKeeper, batch 21).
        // Told of every voucher when it is written (VoucherWatcher, batch 38).
        'watchers' => [\App\Modules\PettyCash\Support\LowWatcher::class, \App\Modules\DishUses\Support\UseWatcher::class, \App\Modules\RestMarket\Support\MarketKeeper::class, \App\Modules\BrickGoods\Support\WorthKeeper::class, \App\Modules\EduMessages\Support\ReceiptSms::class, \App\Modules\HotelAgents\Support\AgentWatcher::class, \App\Modules\MfsFloats\Support\LowWatcher::class, \App\Modules\SiteCredits\Support\SiteWatcher::class, \App\Modules\Serials\Support\SerialWatcher::class, \App\Modules\UsedPhones\Support\UsedKeeper::class, \App\Modules\SalePlans\Support\PlanKeeper::class],
        'keepers' => [\App\Modules\PettyCash\Support\LowWatcher::class, \App\Modules\Labour\Support\WageKeeper::class, \App\Modules\ServicePlans\Support\ContractKeeper::class, \App\Modules\FishPonds\Support\LeaseKeeper::class, \App\Modules\Hatchery\Support\HatchKeeper::class, \App\Modules\GarageBills\Support\GarageKeeper::class, \App\Modules\MedReturns\Support\ReturnKeeper::class, \App\Modules\DishUses\Support\UseKeeper::class, \App\Modules\RestMarket\Support\MarketKeeper::class, \App\Modules\RestBills\Support\RestBillKeeper::class, \App\Modules\VetVisits\Support\VisitKeeper::class, \App\Modules\DiagReferrers\Support\ReferralKeeper::class, \App\Modules\DiagReagents\Support\UseKeeper::class, \App\Modules\DiagBills\Support\DiagBillKeeper::class, \App\Modules\BrickGoods\Support\SortingKeeper::class, \App\Modules\EduFees\Support\FeeKeeper::class, \App\Modules\ChamberFees\Support\VisitFeeKeeper::class, \App\Modules\EduPay\Support\PayKeeper::class, \App\Modules\WorkWages\Support\WageKeeper::class, \App\Modules\BrickGoods\Support\WorthKeeper::class, \App\Modules\FurnitureMakes\Support\MakeKeeper::class, \App\Modules\BrickDadons\Support\DadonKeeper::class, \App\Modules\FurnitureOrders\Support\FurnitureKeeper::class, \App\Modules\FactoryOrders\Support\RunKeeper::class, \App\Modules\HotelAgents\Support\AgentWatcher::class, \App\Modules\HotelBills\Support\StayKeeper::class, \App\Modules\SchoolOrders\Support\SchoolKeeper::class, \App\Modules\BakeOrders\Support\BakeOrderKeeper::class, \App\Modules\FactoryBuyers\Support\BuyerKeeper::class, \App\Modules\EventMoney\Support\EventKeeper::class, \App\Modules\GearHires\Support\HireKeeper::class, \App\Modules\BakeBatches\Support\BatchKeeper::class, \App\Modules\MfsFloats\Support\LowWatcher::class, \App\Modules\MfsEntries\Support\EntryKeeper::class, \App\Modules\SiteDeliveries\Support\DeliveryKeeper::class, \App\Modules\Repairs\Support\RepairKeeper::class, \App\Modules\UsedPhones\Support\UsedKeeper::class, \App\Modules\SalePlans\Support\PlanKeeper::class, \App\Modules\TailorWages\Support\WageKeeper::class, \App\Modules\BakerWages\Support\WageKeeper::class, \App\Modules\Serials\Support\SerialKeeper::class, \App\Modules\SackAdvances\Support\LenderKeeper::class, \App\Modules\ColdRents\Support\RentKeeper::class, \App\Modules\RentBills\Support\RentBillKeeper::class, \App\Modules\RentMoney\Support\RentKeeper::class, \App\Modules\MessMoney\Support\MoneyKeeper::class, \App\Modules\HomeSavings\Support\SavingKeeper::class, \App\Modules\FlatCharges\Support\ChargeKeeper::class, \App\Modules\PressStock\Support\UseKeeper::class, \App\Modules\MillRuns\Support\RunKeeper::class, \App\Modules\PressOutside\Support\OutsideKeeper::class, \App\Modules\FreeInvoices\Support\InvoiceKeeper::class, \App\Modules\ConBills\Support\BillKeeper::class, \App\Modules\FreeTeam\Support\TeamKeeper::class, \App\Modules\MosquePay\Support\PayKeeper::class, \App\Modules\CoopMembers\Support\ShareKeeper::class, \App\Modules\CoopProfit\Support\ProfitKeeper::class, \App\Modules\ConMaterials\Support\MaterialKeeper::class, \App\Modules\Quotations\Support\QuotationKeeper::class, \App\Modules\LaundryBills\Support\LaundryKeeper::class, \App\Modules\LaundryClaims\Support\ClaimKeeper::class, \App\Modules\TailorOrders\Support\TailorKeeper::class, \App\Modules\StaffFunds\Support\StaffFundKeeper::class, \App\Modules\SalonCommission\Support\CommissionKeeper::class, \App\Modules\SalonSupplies\Support\SupplyKeeper::class, \App\Modules\Depreciation\Support\DepreciationKeeper::class, \App\Modules\FuelLogs\Support\FuelKeeper::class, \App\Modules\ChargingGarage\Support\ChargingKeeper::class, \App\Modules\VehicleCosts\Support\JobKeeper::class, \App\Modules\Instalments\Support\Instalments::class, \App\Modules\Loans\Support\LoanKeeper::class, \App\Modules\DailyDeposits\Support\DailyKeeper::class, \App\Modules\VehicleIncidents\Support\IncidentKeeper::class, \App\Modules\ServiceBooks\Support\BooksKeeper::class, \App\Modules\Trips\Support\TripKeeper::class, \App\Modules\AirTickets\Support\TicketKeeper::class, \App\Modules\CityBus\Support\BusKeeper::class, \App\Modules\Rentals\Support\RentalKeeper::class, \App\Modules\TravelBookings\Support\BookingKeeper::class, \App\Modules\TravelCosts\Support\CostKeeper::class, \App\Modules\Livestock\Support\RecordKeeper::class, \App\Modules\LivestockBooks\Support\TradeKeeper::class, \App\Modules\BuyerAdvances\Support\AdvanceKeeper::class, \App\Modules\SetOffs\Support\SetOffKeeper::class, \App\Modules\SalonBills\Support\SalonBillKeeper::class, \App\Modules\CoopSavings\Support\SavingKeeper::class, \App\Modules\FreeMoney\Support\WalletKeeper::class, \App\Modules\Funds\Support\FundKeeper::class],
        // Accounts the types post to (Part 1 §5.6 codes).
        'accounts' => [
            'opening_equity' => '3030',
            'owner_capital' => '3010',
            'owner_drawings' => '3020',
            'inter_business' => '3040',
            'charges' => '5220',
        ],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.vouchers.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** Class of a voucher type, or null when unknown. */
    public static function typeClass(string $key): ?string
    {
        $map = config('hisabdali.vouchers.types');
        $map = is_array($map) ? $map + self::DEFAULTS['types'] : self::DEFAULTS['types'];

        return $map[$key] ?? null;
    }

    /** @return list<string> every known type key */
    public static function typeKeys(): array
    {
        $map = config('hisabdali.vouchers.types');

        return array_keys(is_array($map) ? $map + self::DEFAULTS['types'] : self::DEFAULTS['types']);
    }

    public static function prefix(string $type): string
    {
        return (string) (self::get('prefixes.'.$type) ?? strtoupper(substr($type, 0, 2)));
    }

    public static function account(string $key): string
    {
        return (string) self::get('accounts.'.$key);
    }
}
