<?php

namespace App\Modules\Sync\Support;

use App\Models\Account;
use App\Models\Activity;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Document;
use App\Models\EntityType;
use App\Models\FieldDefinition;
use App\Models\JournalEntry;
use App\Models\Membership;
use App\Models\Operation;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\UnitConversion;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Assets\Support\AssetTypes;
use App\Modules\Cashbook\Models\CashCount;
use App\Modules\CropCycles\Models\CropTaskTemplate;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Items\Models\Item;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use App\Modules\Loans\Models\Loan;
use App\Modules\Lots\Models\Lot;
use App\Modules\Machinery\Models\MachineUse;
use App\Modules\Meters\Models\Meter;
use App\Modules\Meters\Models\MeterReading;
use App\Modules\Operations\Support\OperationSettings;
use App\Modules\Operations\Support\Operations;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Models\ItemCost;
use App\Modules\Stock\Models\StockBalance;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Sync\Support\Writers\ActivityWriter;
use App\Modules\Sync\Support\Writers\AssetWriter;
use App\Modules\Sync\Support\Writers\HarvestWriter;
use App\Modules\Sync\Support\Writers\ItemWriter;
use App\Modules\Sync\Support\Writers\LocationProposalWriter;
use App\Modules\Sync\Support\Writers\MeterReadingWriter;
use App\Modules\Sync\Support\Writers\OperationWriter;
use App\Modules\Sync\Support\Writers\PartyWriter;
use App\Modules\Sync\Support\Writers\StockLocationWriter;
use App\Modules\Sync\Support\Writers\SyncWriter;
use App\Modules\Sync\Support\Writers\VoucherWriter;
use App\Modules\Villages\Models\VillageProposal;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Modules\Modules;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * M25.05 BR-M25.05-01 (with the additions of Part 3b, 4b, 5a): which
 * entities the phone syncs, and how each maps to a model, a module, a view
 * key, the actions a phone may push and the writer that applies them
 * through the owning module's service. Added by hand.
 *
 * THE SYNC CONTRACT keys (Agent D reads these):
 *   'model'  => Eloquent class,   'writer' => class-string of a SyncWriter (null = pull only),
 *   'pull'   => bool,             'push'   => bool (any action),   'module' => plan code 'Mxx' or null.
 * Extra keys used here:
 *   'module_key' core.party · 'table' · 'view' key | list (any of) | null (any member)
 *   'actions' [action => permission key | null] (create, update, archive, delete, reverse, transition)
 *   'cursor' column for the change feed (updated_at) · 'history' date column for the 400-day window
 *   'scope' business (business_id) | self (the businesses row) | global_or_business | proposer
 *   'columns' list sent (null = every attribute) · 'hidden' columns never sent · 'with' relations
 *   'filter' fn(Builder, Business, User, list<string> keys) narrows rows (voucher types the role sees)
 *   'history_filter' fn(Builder, string from) replaces the plain history rule
 *   'module_for' / 'permission_for' fn(array data, string action, ?Model) for types with their own module or keys
 *   'tier' download order (0 config, 1 masters, 2 balances and open work, 3 history) · 'schema' payload version
 *
 * FR-M25.05-01 wants each module's manifest to declare its entities. Until
 * modules carry one, the list below stands in; a module may add or replace
 * entries in app/Modules/<Folder>/sync.php (return ['entities' => [...]]),
 * and config('hisabdali.sync.entities') wins over both.
 */
final class SyncEntities
{
    public const ACTIONS = ['create', 'update', 'archive', 'delete', 'reverse', 'transition'];

    /** A voucher type of two modules: the second one, with its view key (batch 31: funds of a building). */
    private const ALSO = ['fund_move' => ['community.building', 'community.building.fund.view']];

    /** Voucher types: module, view key, create key (null = not pushed), reverse key. */
    public const VOUCHER_TYPES = [
        'sale' => ['core.sales', 'core.sales.sale.view', 'core.sales.sale.create', 'core.sales.sale.reverse'],
        'sale_return' => ['core.sales', 'core.sales.sale.view', 'core.sales.sale_return.create', 'core.sales.sale_return.reverse'],
        'collection' => ['core.sales', 'core.sales.collection.view', 'core.sales.collection.create', 'core.sales.collection.reverse'],
        'purchase' => ['core.purchase', 'core.purchase.purchase.view', 'core.purchase.purchase.create', 'core.purchase.purchase.reverse'],
        'purchase_return' => ['core.purchase', 'core.purchase.purchase.view', null, 'core.purchase.return.reverse'],
        'supplier_payment' => ['core.purchase', 'core.purchase.purchase.view', 'core.purchase.supplier_payment.create', 'core.purchase.supplier_payment.reverse'],
        'expense' => ['core.ledger', 'core.ledger.expense.view', 'core.ledger.expense.create', 'core.ledger.expense.reverse'],
        'income' => ['core.ledger', 'core.ledger.income.view', 'core.ledger.income.create', 'core.ledger.income.reverse'],
        'account_transfer' => ['core.ledger', 'core.ledger.transfer.view', 'core.ledger.transfer.create', 'core.ledger.voucher.reverse'],
        'opening_balance' => ['core.ledger', 'core.ledger.opening.view', null, 'core.ledger.voucher.reverse'],
        'owner_money' => ['core.ledger', 'core.ledger.owner_money.view', 'core.ledger.owner_money.create', 'core.ledger.owner_money.reverse'],
        'inter_business' => ['core.ledger', 'core.ledger.inter_business.view', null, null],
        'cash_count' => ['core.ledger', 'core.ledger.ledger.view', null, null],
        'loan_received' => ['core.ledger', 'core.ledger.loan.view', null, null],
        'loan_repayment' => ['core.ledger', 'core.ledger.loan.view', null, null],
        'loan_given' => ['core.ledger', 'core.ledger.loan.view', null, null],
        'loan_collected' => ['core.ledger', 'core.ledger.loan.view', null, null],
        // M38 (batch 21): the phone reads them, writing a deposit from it comes later.
        'daily_due' => ['transport.collection', 'transport.collection.deposit.view', null, null],
        'daily_deposit' => ['transport.collection', 'transport.collection.deposit.view', null, null],
        // Batch 22 (M38.04): a driver let off, or his dues given up.
        'daily_waiver' => ['transport.collection', 'transport.collection.deposit.view', null, null],
        'daily_write_off' => ['transport.collection', 'transport.collection.deposit.view', null, null],
        // Batch 26 (M13.19): zakat, written on the web only.
        'zakat_paid' => ['core.ledger', 'core.ledger.zakat.view', null, null],
        // Batch 24 (M37.06): accidents and fines, written on the web only.
        'incident_cost' => ['transport.vehicle', 'transport.vehicle.incident.view', null, null],
        'incident_share' => ['transport.vehicle', 'transport.vehicle.incident.view', null, null],
        'incident_recovery' => ['transport.vehicle', 'transport.vehicle.incident.view', null, null],
        // Batch 24 (M37.05): parts out of the stock put into a vehicle.
        'vehicle_parts' => ['transport.vehicle', 'transport.vehicle.cost.view', null, null],
        // Batch 25 (M40.02): fuel out of the stock into a vehicle.
        'vehicle_fuel' => ['transport.fleet', 'transport.fleet.fuel.view', null, null],
        // Batch 26 (M40.04): bills of the charging garage, written on the web only.
        'charge_bill' => ['transport.charging', 'transport.charging.log.view', null, null],
        // Batch 25 (M30.02): feed and medicine out of the stock for animals, written on the web only.
        // Batch 26 (M42.04, M42.05): written on the web only.
        'salon_commission' => ['service.salon', 'service.salon.commission.view', null, null],
        'salon_commission_paid' => ['service.salon', 'service.salon.commission.view', null, null],
        'salon_use' => ['service.salon', 'service.salon.supply.view', null, null],
        'party_set_off' => ['core.ledger', 'core.ledger.loan.view', null, null], // batch 35: written on the web only
        'advance_back' => ['core.sales', 'core.sales.collection.view', null, null], // batch 36: these two too
        'supplier_bonus' => ['core.purchase', 'core.purchase.purchase.view', null, null],
        'mill_run' => ['agri.rice_mill', 'agri.rice_mill.mill.view', null, null], // batch 37: these two too
        'lender_money' => ['agri.rice_mill', 'agri.rice_mill.advance.view', null, null],
        'tailor_wage' => ['commerce.tailoring', 'commerce.tailoring.wage.view', null, null], // batch 38
        'tailor_wage_pay' => ['commerce.tailoring', 'commerce.tailoring.wage.view', null, null],
        'mfs_entry' => ['commerce.mfs_agent', 'commerce.mfs_agent.commission.view', null, null], // batch 39; its lines tell the commission
        'mfs_commission' => ['commerce.mfs_agent', 'commerce.mfs_agent.commission.view', null, null],
        'recharge_load' => ['commerce.mfs_agent', 'commerce.mfs_agent.commission.view', null, null],
        'bake_run' => ['commerce.bakery', 'commerce.bakery.recipe.view', null, null], // batch 40
        'baker_wage' => ['commerce.bakery', 'commerce.bakery.wage.view', null, null],
        'baker_wage_pay' => ['commerce.bakery', 'commerce.bakery.wage.view', null, null],
        'event_use' => ['service.events', 'service.events.cost.view', null, null],
        'gear_deposit' => ['service.events', 'service.events.hire.view', null, null], // batch 41
        'gear_deposit_back' => ['service.events', 'service.events.hire.view', null, null],
        'hotel_agent_due' => ['service.hotel', 'service.hotel.agent.view', null, null],
        'factory_run' => ['commerce.factory', 'commerce.factory.bom.view', null, null],
        'factory_wage' => ['commerce.factory', 'commerce.factory.wage.view', null, null], // batch 42
        'factory_wage_pay' => ['commerce.factory', 'commerce.factory.wage.view', null, null],
        'furniture_wage' => ['commerce.furniture', 'commerce.furniture.wage.view', null, null],
        'furniture_wage_pay' => ['commerce.furniture', 'commerce.furniture.wage.view', null, null],
        'brick_wage' => ['commerce.brick', 'commerce.brick.wage.view', null, null],
        'brick_wage_pay' => ['commerce.brick', 'commerce.brick.wage.view', null, null],
        'brick_dadon_off' => ['commerce.brick', 'commerce.brick.dadon.view', null, null],
        'brick_use' => ['commerce.brick', 'commerce.brick.cost.view', null, null],
        'furniture_run' => ['commerce.furniture', 'commerce.furniture.cost.view', null, null],
        'furniture_use' => ['commerce.furniture', 'commerce.furniture.cost.view', null, null],
        'brick_stock' => ['commerce.brick', 'commerce.brick.cost.view', null, null], // batch 43
        'brick_worth' => ['commerce.brick', 'commerce.brick.cost.view', null, null], // batch 44
        'school_fee' => ['education.school', 'education.school.fee.view', null, null],
        'coaching_fee' => ['education.coaching', 'education.coaching.fee.view', null, null],
        'school_wage' => ['education.school', 'education.school.pay.view', null, null],
        'school_wage_pay' => ['education.school', 'education.school.pay.view', null, null],
        'school_gift' => ['education.school', 'education.school.gift.view', null, null],
        'tutor_fee' => ['education.tutor', 'education.tutor.fee.view', null, null], // batch 44
        'coaching_pay' => ['education.coaching', 'education.coaching.pay.view', null, null],
        'coaching_pay_out' => ['education.coaching', 'education.coaching.pay.view', null, null],
        'chamber_fee' => ['health.chamber', 'health.chamber.fee.view', null, null],
        'chamber_wage' => ['health.chamber', 'health.chamber.pay.view', null, null],
        'chamber_wage_pay' => ['health.chamber', 'health.chamber.pay.view', null, null],
        'diag_receipt' => ['health.diagnostic', 'health.diagnostic.bill.view', null, null], // batch 45
        'diag_refund' => ['health.diagnostic', 'health.diagnostic.bill.view', null, null],
        'diag_reagent' => ['health.diagnostic', 'health.diagnostic.reagent.view', null, null],
        'referral_fee' => ['health.diagnostic', 'health.diagnostic.referrer.view', null, null],
        'referral_fee_pay' => ['health.diagnostic', 'health.diagnostic.referrer.view', null, null],
        'dish_use' => ['service.restaurant', 'service.restaurant.recipe.view', null, null], // batch 46
        'garage_wage' => ['service.garage', 'service.garage.wage.view', null, null], // batch 47
        'garage_wage_pay' => ['service.garage', 'service.garage.wage.view', null, null],
        'hatch_use' => ['agri.fishery', 'agri.fishery.hatchery.view', null, null],
        'med_return' => ['commerce.pharmacy', 'commerce.pharmacy.return.view', null, null],
        'med_return_end' => ['commerce.pharmacy', 'commerce.pharmacy.return.view', null, null],
        'livestock_use' => ['agri.livestock', 'agri.livestock.unit.view', null, null],
        'livestock_purchase' => ['agri.livestock', 'agri.livestock.profit.view', null, null],
        'livestock_sale' => ['agri.livestock', 'agri.livestock.profit.view', null, null],
        'livestock_home_use' => ['agri.livestock', 'agri.livestock.profit.view', null, null],
        // Batch 23 (M81.11): the fee of a service bill, what is let off, and the fee handed on; written on the web only.
        'service_fee' => ['commerce.service', 'commerce.service.money.view', null, null],
        'service_let_off' => ['commerce.service', 'commerce.service.money.view', null, null],
        'service_fee_paid' => ['commerce.service', 'commerce.service.money.view', null, null],
        // Batch 26 (M42.03): packages and cards of a salon, written on the web only.
        'salon_package' => ['service.salon', 'service.salon.package.view', null, null],
        'salon_package_use' => ['service.salon', 'service.salon.package.view', null, null],
        'salon_package_end' => ['service.salon', 'service.salon.package.view', null, null],
        'salon_package_back' => ['service.salon', 'service.salon.package.view', null, null],
        // Batch 48 (M81.16): yearly contracts of services.
        'service_plan' => ['commerce.service', 'commerce.service.plan.view', null, null],
        'service_plan_pay' => ['commerce.service', 'commerce.service.plan.view', null, null],
        'service_plan_visit' => ['commerce.service', 'commerce.service.plan.view', null, null],
        'service_plan_end' => ['commerce.service', 'commerce.service.plan.view', null, null],
        // Batch 50 (M07.03): money between a farm and its workers, written on the web only.
        'wage_advance' => ['agri.labor', 'agri.labor.wage.view', null, null],
        'advance_return' => ['agri.labor', 'agri.labor.wage.view', null, null],
        'wage_payment' => ['agri.labor', 'agri.labor.wage.view', null, null],
        'salon_card' => ['service.salon', 'service.salon.package.view', null, null],
        'salon_card_back' => ['service.salon', 'service.salon.package.view', null, null],
        // Batch 27 (M43.05; M44.03, M44.04): written on the web only.
        'laundry_claim' => ['service.laundry', 'service.laundry.claim.view', null, null],
        'laundry_refund' => ['service.laundry', 'service.laundry.bill.view', null, null],
        'travel_receipt' => ['service.travel', 'service.travel.booking.view', null, null],
        'travel_refund' => ['service.travel', 'service.travel.booking.view', null, null],
        'travel_income' => ['service.travel', 'service.travel.booking.view', null, null],
        'air_ticket' => ['service.travel', 'service.travel.ticket.cost', null, null],
        'air_ticket_refund' => ['service.travel', 'service.travel.ticket.cost', null, null],
        // Batch 28 (M44.05; M45.04, M45.05): written on the web only.
        'travel_cost' => ['service.travel', 'service.travel.cost.view', null, null],
        'travel_cost_done' => ['service.travel', 'service.travel.cost.view', null, null],
        'travel_cost_back' => ['service.travel', 'service.travel.cost.view', null, null],
        'con_material' => ['service.contractor', 'service.contractor.material.view', null, null],
        'con_bill' => ['service.contractor', 'service.contractor.bill.view', null, null],
        'con_receipt' => ['service.contractor', 'service.contractor.bill.view', null, null],
        'con_security' => ['service.contractor', 'service.contractor.bill.view', null, null],
        'con_settle' => ['service.contractor', 'service.contractor.bill.view', null, null],
        // Batch 29 (M46.04, M46.05; M47.02 to M47.04): written on the web only.
        'press_use' => ['service.press', 'service.press.estimate.cost', null, null],
        'press_outside' => ['service.press', 'service.press.outside.bill', null, null],
        'free_invoice' => ['service.freelance', 'service.freelance.invoice.view', null, null],
        'free_receipt' => ['service.freelance', 'service.freelance.invoice.view', null, null],
        'free_withdraw' => ['service.freelance', 'service.freelance.wallet.view', null, null],
        'free_wallet' => ['service.freelance', 'service.freelance.wallet.view', null, null],
        'free_team' => ['service.freelance', 'service.freelance.team.view', null, null],
        'free_team_pay' => ['service.freelance', 'service.freelance.team.view', null, null],
        // Batch 30 (M48.02 to M48.05; M49.01, M49.02): written on the web only.
        'mosque_donation' => ['community.mosque', 'community.mosque.donation.view', null, null],
        'fund_move' => ['community.mosque', 'community.mosque.fund.view', null, null],
        'mosque_wage' => ['community.mosque', 'community.mosque.pay.view', null, null],
        'mosque_wage_pay' => ['community.mosque', 'community.mosque.pay.view', null, null],
        'coop_join' => ['community.association', 'community.association.member.view', null, null],
        'coop_share_back' => ['community.association', 'community.association.member.view', null, null],
        'coop_saving' => ['community.association', 'community.association.saving.view', null, null],
        'coop_saving_back' => ['community.association', 'community.association.saving.view', null, null],
        'coop_loan_let' => ['community.association', 'community.association.loan.view', null, null],
        // Batch 31 (M49.05, M50.02, M51.01, M51.02): written on the web only.
        'coop_profit' => ['community.association', 'community.association.profit.view', null, null],
        'coop_profit_pay' => ['community.association', 'community.association.profit.view', null, null],
        'flat_charge' => ['community.building', 'community.building.charge.view', null, null],
        'club_gift' => ['community.club', 'community.club.gift.view', null, null],
        // Batch 32 (M52.03, M52.04, M53.02): written on the web only.
        'home_saving' => ['home.personal', 'home.personal.saving.view', null, null],
        'home_saving_back' => ['home.personal', 'home.personal.saving.view', null, null],
        'loan_let_off' => ['home.personal', 'home.personal.lending.view', null, null],
        // With the books (home.personal.money.view): who sees only the own costs of a family holds home.family.spend.view too.
        'family_cost' => ['home.family', 'home.personal.money.view', null, null],
        'family_give' => ['home.family', 'home.personal.money.view', null, null],
        // Batch 33 (M54): written on the web only.
        'mess_give' => ['home.mess', 'home.mess.cost.view', null, null],
        'mess_own_cost' => ['home.mess', 'home.mess.cost.view', null, null],
        'mess_back' => ['home.mess', 'home.mess.account.view', null, null],
        'mess_share' => ['home.mess', 'home.mess.account.view', null, null],
        'mess_start' => ['home.mess', 'home.mess.account.view', null, null],
        // Batch 34 (M55): written on the web only.
        'rent_bill' => ['home.rent', 'home.rent.bill.view', null, null],
        'rent_take' => ['home.rent', 'home.rent.bill.view', null, null],
        'rent_advance' => ['home.rent', 'home.rent.advance.view', null, null],
        'rent_advance_back' => ['home.rent', 'home.rent.advance.view', null, null],
        'rent_set_off' => ['home.rent', 'home.rent.advance.view', null, null],
        'rent_let_off' => ['home.rent', 'home.rent.bill.view', null, null],
        'rent_back' => ['home.rent', 'home.rent.advance.view', null, null],
        'rent_start' => ['home.rent', 'home.rent.advance.view', null, null],
        'rent_move' => ['home.rent', 'home.rent.advance.view', null, null],
        // Batch 24 (M39.03): the money of rented vehicles, written on the web only.
        'rental_receipt' => ['transport.rental', 'transport.rental.booking.view', null, null],
        'rental_deposit' => ['transport.rental', 'transport.rental.booking.view', null, null],
        'rental_invoice' => ['transport.rental', 'transport.rental.booking.view', null, null],
        'rental_deposit_back' => ['transport.rental', 'transport.rental.booking.view', null, null],
        'rental_refund' => ['transport.rental', 'transport.rental.booking.view', null, null],
        // Batch 26 (M40.03): the day of a city bus and its owners, written on the web only.
        'bus_day' => ['transport.city_bus', 'transport.city_bus.sheet.view', null, null],
        'bus_share' => ['transport.city_bus', 'transport.city_bus.share.view', null, null],
        'bus_owner_pay' => ['transport.city_bus', 'transport.city_bus.share.view', null, null],
        // Batch 24 (M39.04): the money of trips, written on the web only.
        'trip_freight' => ['transport.trip', 'transport.trip.trip.view', null, null],
        'trip_receipt' => ['transport.trip', 'transport.trip.trip.view', null, null],
        'trip_reduction' => ['transport.trip', 'transport.trip.trip.view', null, null],
        // Batch 25 (M33.05): the cost of assets, their depreciation, and assets sold or given up; written on the web only.
        'asset_cost' => ['core.asset', 'core.asset.depreciation.view', null, null],
        'depreciation' => ['core.asset', 'core.asset.depreciation.view', null, null],
        'asset_disposal' => ['core.asset', 'core.asset.depreciation.view', null, null],
        'asset_purchase' => ['core.ledger', 'core.ledger.instalment.view', null, null],
        'asset_instalment' => ['core.ledger', 'core.ledger.instalment.view', null, null],
    ];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $all = null;

    /** @return array<string, array<string, mixed>> entity => definition (normalized, contract keys included) */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $entities = self::defaults();

        foreach (Modules::all() as $path) {
            $file = $path.DIRECTORY_SEPARATOR.'sync.php';

            if (is_file($file)) {
                try {
                    $declared = require $file;
                    foreach ((array) ($declared['entities'] ?? []) as $key => $definition) {
                        $entities[$key] = (array) $definition + ($entities[$key] ?? []);
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        foreach ((array) SyncSettings::get('entities') as $key => $definition) {
            $entities[$key] = (array) $definition + ($entities[$key] ?? []);
        }

        foreach ((array) SyncSettings::get('disabled_entities') as $key) {
            unset($entities[$key]);
        }

        $out = [];
        foreach ($entities as $key => $definition) {
            if (isset($definition['model']) && class_exists((string) $definition['model'])) {
                $out[(string) $key] = self::normalize((string) $key, $definition);
            }
        }

        uasort($out, fn ($a, $b) => $a['tier'] <=> $b['tier']);

        return self::$all = $out;
    }

    public static function get(string $entity): ?array
    {
        return self::all()[$entity] ?? null;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function flush(): void
    {
        self::$all = null;
    }

    /** The writer of an entity, ready to call: $writer($op, $business, $user, $data, $clientUuid, $record). */
    public static function writer(string $entity): ?SyncWriter
    {
        $class = self::get($entity)['writer'] ?? null;

        return is_string($class) && class_exists($class) ? app($class) : null;
    }

    /**
     * Module key that owns one record or payload (voucher type, asset type,
     * operation type), else the entity's module key.
     */
    public static function moduleFor(string $entity, array $data = [], ?string $action = null): ?string
    {
        $def = self::get($entity);

        if ($def === null) {
            return null;
        }

        if (is_callable($def['module_for'] ?? null)) {
            $found = ($def['module_for'])($data, $action);
            if (is_string($found) && $found !== '') {
                return $found;
            }
        }

        return $def['module_key'];
    }

    /**
     * Permission key(s) a push action needs: null = any member; false = the
     * action is not pushed for this entity or type.
     *
     * @return string|list<string>|null|false
     */
    public static function permissionFor(string $entity, string $action, array $data = []): string|array|null|false
    {
        $def = self::get($entity);

        if ($def === null || ! array_key_exists($action, $def['actions'])) {
            return false;
        }

        if (is_callable($def['permission_for'] ?? null)) {
            return ($def['permission_for'])($data, $action);
        }

        return $def['actions'][$action];
    }

    /** Entity definition with every key filled in. */
    private static function normalize(string $key, array $d): array
    {
        $actions = (array) ($d['actions'] ?? []);
        $model = (string) $d['model'];
        $moduleKey = $d['module_key'] ?? null;

        return [
            'entity' => $key,
            'model' => $model,
            'writer' => $d['writer'] ?? null,
            'pull' => (bool) ($d['pull'] ?? true),
            'push' => $actions !== [] && ! empty($d['writer']),
            'module' => $moduleKey ? \App\Modules\Reports\Support\ModuleSwitch::code((string) $moduleKey) : null,
            'module_key' => $moduleKey,
            'table' => $d['table'] ?? (new $model)->getTable(),
            'view' => $d['view'] ?? null,
            'actions' => $actions,
            'cursor' => $d['cursor'] ?? 'updated_at',
            'history' => $d['history'] ?? null,
            'history_filter' => $d['history_filter'] ?? null,
            'scope' => $d['scope'] ?? 'business',
            'columns' => $d['columns'] ?? null,
            'hidden' => array_values(array_unique([...((array) ($d['hidden'] ?? [])), 'client_hash'])),
            'with' => (array) ($d['with'] ?? []),
            'filter' => $d['filter'] ?? null,
            'module_for' => $d['module_for'] ?? null,
            'permission_for' => $d['permission_for'] ?? null,
            'present' => $d['present'] ?? null,
            'tier' => (int) ($d['tier'] ?? 1),
            'schema' => (int) ($d['schema'] ?? 1),
        ] + $d; // other keys pass through (conflict_class, merge_groups … read by ConflictRule)
    }

    /** The built-in list (stand-in for the module manifests). */
    private static function defaults(): array
    {
        return [
            // Tier 0: what the phone needs before any screen opens.
            'business_config' => [
                'model' => Business::class, 'module_key' => 'core.business', 'scope' => 'self', 'tier' => 0,
                'columns' => ['id', 'name', 'type', 'district', 'upazila', 'address', 'status', 'settings', 'trial_ends_on', 'lock_date', 'fiscal_start_month', 'updated_at'],
            ],
            'member' => [
                'model' => Membership::class, 'module_key' => 'core.business', 'tier' => 0,
                'columns' => ['id', 'business_id', 'user_id', 'role_id', 'name', 'status', 'joined_at', 'removed_at', 'updated_at'],
                // Batch 32 (M53.01): in a family, who may not open the list of its members gets the own row alone.
                'filter' => fn ($q, Business $b, User $u, array $keys) => \App\Modules\Family\Support\Family::on($b) && ! in_array('home.family.member.view', $keys, true) ? $q->where('user_id', $u->getKey()) : $q,
            ],
            'entity_type' => ['model' => EntityType::class, 'module_key' => 'core.registry', 'scope' => 'global_or_business', 'tier' => 0],
            'field_definition' => ['model' => FieldDefinition::class, 'module_key' => 'core.registry', 'scope' => 'global_or_business', 'tier' => 0],

            // Tier 1: masters, pulled in full.
            'account' => ['model' => Account::class, 'module_key' => 'core.ledger', 'view' => 'core.ledger.account.view', 'tier' => 1],
            'party' => [
                'model' => Party::class, 'module_key' => 'core.party', 'view' => 'core.party.party.view', 'tier' => 1,
                'with' => ['allRoles'], 'writer' => PartyWriter::class,
                // Batch 29 (M48.01): that somebody belongs to a mosque or gives to it goes only to the phone of whoever may see that list.
                'filter' => fn (Builder $q, Business $b, User $u, array $keys) => $q->shown($keys, $b)->afterQuery(fn ($rows) => $rows->each(fn ($p) => $p instanceof Party && $p->relationLoaded('allRoles') && $p->setRelation('allRoles', $p->allRoles->whereNotIn('role_key', Party::hiddenRoles($keys, $b))->values()))),
                'actions' => ['create' => 'core.party.party.create', 'update' => 'core.party.party.update', 'archive' => 'core.party.party.update'],
            ],
            'item' => [
                'model' => Item::class, 'module_key' => 'core.master', 'tier' => 1, 'writer' => ItemWriter::class,
                'actions' => ['create' => 'core.inventory.item.create', 'update' => 'core.inventory.item.update', 'archive' => 'core.inventory.item.update'],
            ],
            'unit_conversion' => ['model' => UnitConversion::class, 'module_key' => 'core.master', 'scope' => 'global_or_business', 'tier' => 1],
            'location_proposal' => [
                'model' => VillageProposal::class, 'module_key' => 'core.location', 'scope' => 'proposer', 'tier' => 1,
                'writer' => LocationProposalWriter::class, 'actions' => ['create' => null],
            ],
            'stock_location' => [
                'model' => StockLocation::class, 'module_key' => 'core.inventory', 'view' => 'core.inventory.stock.view', 'tier' => 1,
                'writer' => StockLocationWriter::class,
                'actions' => ['create' => 'core.inventory.stock.store', 'update' => 'core.inventory.stock.store', 'archive' => 'core.inventory.stock.store'],
            ],
            'asset' => [
                'model' => Asset::class, 'module_key' => 'core.asset', 'tier' => 1, 'writer' => AssetWriter::class,
                'view' => self::assetKeys('view'),
                'filter' => fn (Builder $q, Business $b, User $u, array $keys) => $q->whereIn('asset_type', self::assetTypesSeen($b, $keys)),
                'module_for' => fn (array $data) => isset($data['asset_type']) ? SyncGate::moduleOfKey(self::assetKey((string) $data['asset_type'], 'view')) : null,
                'permission_for' => fn (array $data, string $action) => isset($data['asset_type'])
                    ? self::assetKey((string) $data['asset_type'], match ($action) { 'create' => 'create', 'delete' => 'delete', default => 'update' })
                    : false,
                'actions' => ['create' => null, 'update' => null, 'archive' => null, 'delete' => null],
            ],
            'worker' => ['model' => Worker::class, 'module_key' => 'agri.labor', 'view' => 'agri.labor.worker.view', 'tier' => 1],
            'meter' => ['model' => Meter::class, 'module_key' => 'core.ledger', 'view' => 'core.ledger.meter.view', 'tier' => 1],
            'crop_task_template' => [
                'model' => CropTaskTemplate::class, 'module_key' => 'agri.crop_cycle', 'view' => 'agri.crop_cycle.schedule.view',
                'scope' => 'global_or_business', 'with' => ['lines'], 'tier' => 1,
            ],
            'lot' => ['model' => Lot::class, 'module_key' => 'core.inventory', 'view' => 'core.inventory.lot.view', 'tier' => 1],

            // Tier 2: balances and open work, pulled in full.
            'stock_balance' => ['model' => StockBalance::class, 'module_key' => 'core.inventory', 'view' => 'core.inventory.stock.view', 'tier' => 2],
            'item_cost' => ['model' => ItemCost::class, 'module_key' => 'core.inventory', 'view' => 'core.inventory.stock.view', 'tier' => 2],
            'operation' => [
                'model' => Operation::class, 'module_key' => 'core.operation', 'tier' => 2, 'writer' => OperationWriter::class,
                'view' => self::operationKeys('view'),
                'filter' => fn (Builder $q, Business $b, User $u, array $keys) => $q->whereIn('operation_type', self::operationTypesSeen($b, $keys))
                    ->whereNotIn('id', self::hiddenLoanOperations($b, $u, $keys)),
                // Open ones in full, closed ones for the history window (BR-M25.05-01).
                'history_filter' => fn (Builder $q, string $from) => $q->where(fn ($w) => $w
                    ->whereNotIn('status', self::finalOperationStatuses())
                    ->orWhere('updated_at', '>=', $from)),
                'module_for' => fn (array $data) => SyncGate::moduleOfKey(Operations::permissionPrefix((string) ($data['operation_type'] ?? Operation::CROP_CYCLE))),
                'permission_for' => fn (array $data, string $action) => match ($action) {
                    'create' => Operations::permissionPrefix((string) ($data['operation_type'] ?? Operation::CROP_CYCLE)).'.create',
                    // update or update_own (the writer checks OwnEdit, MSG-M41.02-08).
                    'update' => array_map(fn ($k) => Operations::permissionPrefix((string) ($data['operation_type'] ?? Operation::CROP_CYCLE)).'.'.$k, ['update', 'update_own']),
                    'delete' => Operations::permissionPrefix((string) ($data['operation_type'] ?? Operation::CROP_CYCLE)).'.delete',
                    // The step's own key is checked by the writer (StatusFlow::permissionFor).
                    'transition' => Operations::permissionPrefix((string) ($data['operation_type'] ?? Operation::CROP_CYCLE)).'.view',
                    default => false,
                },
                'actions' => ['create' => null, 'update' => null, 'transition' => null, 'delete' => null],
            ],
            'schedule' => [
                'model' => Schedule::class, 'module_key' => 'core.operation', 'tier' => 2,
                'view' => ['agri.crop_cycle.schedule.view', 'core.operation.reminder.view'],
                // Batch 21: what a driver has to bring is nobody's task and not for everybody who sees reminders.
                'filter' => fn (Builder $q, Business $b, User $u, array $keys) => $q->whereNotIn('schedule_type', self::hiddenSchedules($keys)),
            ],
            'schedule_occurrence' => [
                'model' => ScheduleOccurrence::class, 'module_key' => 'core.operation', 'tier' => 2,
                'view' => ['agri.crop_cycle.schedule.view', 'core.operation.reminder.view'],
                'filter' => fn (Builder $q, Business $b, User $u, array $keys) => $q->whereNotIn('schedule_id', \Illuminate\Support\Facades\DB::table('schedules')->where('business_id', $b->getKey())->whereIn('schedule_type', self::hiddenSchedules($keys))->select('id')),
                'history_filter' => fn (Builder $q, string $from) => $q->where(fn ($w) => $w->where('status', 'pending')->orWhere('due_on', '>=', $from)),
            ],
            'document' => [
                'model' => Document::class, 'module_key' => 'core.document', 'view' => 'core.document.document.view', 'tier' => 2,
                // Metadata only; the file is fetched online when opened (BR-M25.05-01).
                'hidden' => ['file_path', 'purged_at'],
                // Batch 18 (M79.01): papers of an employee only for who may see employees.
                // Batch 27 (M44.02): the same for papers of a traveller.
                // Batch 34 (M56.02): pictures of the own papers never go to the phone.
                // Batch 50: nor do photos of an entry; each has the walls of its own record.
                'filter' => fn (Builder $q, Business $b, User $u, array $keys) => SyncGate::isOwner($b, $u) ? $q->whereNotIn('documentable_type', ['my_paper', ...\App\Modules\Documents\Support\RecordPhotos::TYPES]) : $q->whereNotIn('documentable_type', ['my_paper', ...\App\Modules\Documents\Support\RecordPhotos::TYPES])
                    ->when(! in_array('hr.employee.view', $keys, true), fn ($w) => $w->where('documentable_type', '!=', 'employee'))
                    ->when(! in_array('service.travel.traveller.view', $keys, true), fn ($w) => $w->where('documentable_type', '!=', 'traveller'))
                    // Batch 34 (M55.01, M55.02): papers of a tenant, and the agreement among them.
                    ->tap(fn ($w) => \App\Modules\Documents\Support\DocumentVisibility::limitParties($w, fn (string $key) => in_array($key, $keys, true), (string) $b->getKey())),
            ],
            // Batch 30 (M49.03): what an association lent to a member only for who may see such loans; the same for the operation and the vouchers of it. Batch 42 (M72.03): so is money given ahead at a brick kiln.
            'loan' => ['model' => Loan::class, 'module_key' => 'core.ledger', 'view' => 'core.ledger.loan.view', 'tier' => 2,
                'filter' => fn (Builder $q, Business $b, User $u, array $keys) => $q->whereNotIn('operation_id', self::hiddenLoanOperations($b, $u, $keys))],

            // Tier 3: history, the last sync.history_days days.
            'voucher' => [
                'model' => Voucher::class, 'module_key' => 'core.ledger', 'tier' => 3, 'history' => 'voucher_date',
                'with' => ['lines'], 'writer' => VoucherWriter::class,
                'view' => self::voucherViewKeys(),
                'filter' => fn (Builder $q, Business $b, User $u, array $keys) => $q->whereIn('voucher_type', self::voucherTypesSeen($b, $keys))
                    ->where(fn ($o) => $o->whereNull('operation_id')->orWhereNotIn('operation_id', self::hiddenLoanOperations($b, $u, $keys)))
                    // Batch 51: whose commission an expense is, as on the pages (SalaryVeil::MARKS).
                    ->when(! SyncGate::isOwner($b, $u), fn ($o) => $o->afterQuery(fn ($rows) => $rows->each(fn ($v) => $v instanceof Voucher && \App\Modules\Operations\Support\OthersWork::voucher(\App\Modules\Payroll\Support\SalaryVeil::voucherAway($v))))),
                'module_for' => fn (array $data) => self::VOUCHER_TYPES[(string) ($data['voucher_type'] ?? '')][0] ?? null,
                'permission_for' => fn (array $data, string $action) => self::voucherKey((string) ($data['voucher_type'] ?? ''), $action),
                'actions' => ['create' => null, 'reverse' => null],
            ],
            'ledger_entry' => [
                'model' => JournalEntry::class, 'module_key' => 'core.ledger', 'view' => 'core.ledger.ledger.view', 'tier' => 3,
                'cursor' => 'posted_at', 'history' => 'entry_date', 'with' => ['lines'],
                // FR-M13.09-04 stand-in: owner money and inter-business entries reach only the owner.
                // Batch 30: whose pay, gift, saving or loan it is only for who may see it (SalaryVeil), as on the pages of the books.
                'filter' => fn (Builder $q, Business $b, User $u, array $keys) => SyncGate::isOwner($b, $u) ? $q
                    : $q->afterQuery(fn ($rows) => $rows->each(fn ($e) => $e instanceof JournalEntry && $e->relationLoaded('lines') && \App\Modules\Operations\Support\OthersWork::entry(\App\Modules\Payroll\Support\SalaryVeil::entry($e))->lines->each(fn ($line) => \App\Modules\Payroll\Support\SalaryVeil::line($line, $e->posting_rule))))->where(fn ($w) => $w->whereNull('voucher_id')->orWhereNotIn('voucher_id', Voucher::withoutGlobalScopes()
                        ->select('id')->where('business_id', $b->getKey())->whereIn('voucher_type', ['owner_money', 'inter_business']))),
            ],
            'stock_movement' => [
                'model' => StockMovement::class, 'module_key' => 'core.inventory', 'view' => 'core.inventory.stock.view', 'tier' => 3,
                'cursor' => 'created_at', 'history' => 'occurred_on',
            ],
            'activity' => [
                'model' => Activity::class, 'module_key' => 'agri.crop_cycle', 'view' => 'agri.crop_cycle.activity.view', 'tier' => 3,
                'history' => 'done_on', 'writer' => ActivityWriter::class,
                // Batch 24 (M37.06): accidents and fines are no field work.
                'filter' => fn (Builder $q, Business $b, User $u, array $keys) => $q->whereNotIn('activity_type', Activity::OWN_PAGES),
                'actions' => ['create' => 'agri.crop_cycle.activity.create', 'update' => ['agri.crop_cycle.activity.update', 'agri.crop_cycle.activity.update_own'], 'transition' => 'agri.crop_cycle.activity.reverse'],
            ],
            'harvest' => [
                'model' => Harvest::class, 'module_key' => 'agri.harvest', 'view' => 'agri.harvest.harvest.view', 'tier' => 3,
                'history' => 'harvested_on', 'writer' => HarvestWriter::class,
                'actions' => ['create' => 'agri.harvest.harvest.create', 'reverse' => 'agri.harvest.harvest.reverse'],
            ],
            'attendance' => [
                'model' => Attendance::class, 'module_key' => 'agri.labor', 'view' => 'agri.labor.attendance.view', 'tier' => 3, 'history' => 'worked_on',
            ],
            'wage_payment' => [
                'model' => WagePayment::class, 'module_key' => 'agri.labor', 'view' => 'agri.labor.wage.view', 'tier' => 3, 'history' => 'paid_on',
            ],
            'machine_use' => [
                'model' => MachineUse::class, 'module_key' => 'agri.labor', 'view' => 'agri.labor.machine_use.view', 'tier' => 3, 'history' => 'used_on',
            ],
            'meter_reading' => [
                'model' => MeterReading::class, 'module_key' => 'core.ledger', 'view' => 'core.ledger.meter.view', 'tier' => 3,
                'history' => 'reading_on', 'writer' => MeterReadingWriter::class,
                'actions' => ['create' => 'core.ledger.meter.reading', 'delete' => 'core.ledger.meter.update'],
            ],
            'cash_count' => [
                'model' => CashCount::class, 'module_key' => 'core.ledger', 'view' => 'core.ledger.ledger.view', 'tier' => 3, 'history' => 'counted_on',
            ],
        ];
    }

    // ---------------------------------------------------------------- voucher types

    /** @return list<string> every view key of a voucher type (any one lets the entity through). */
    public static function voucherViewKeys(): array
    {
        $keys = [...array_column(self::VOUCHER_TYPES, 1), ...array_column(self::ALSO, 1)];

        foreach (self::voucherTypeKeys() as $type) {
            $keys[] = VoucherAccess::viewKey($type);
        }

        return array_values(array_unique($keys));
    }

    /** @return list<string> */
    private static function voucherTypeKeys(): array
    {
        try {
            return VoucherSettings::typeKeys();
        } catch (Throwable) {
            return array_keys(self::VOUCHER_TYPES);
        }
    }

    /** Voucher types the person sees, with their module on (FR-M25.05-05). @return list<string> */
    public static function voucherTypesSeen(Business $b, array $keys): array
    {
        $seen = [];

        foreach (array_unique([...array_keys(self::VOUCHER_TYPES), ...self::voucherTypeKeys()]) as $type) {
            $module = self::VOUCHER_TYPES[$type][0] ?? 'core.ledger';
            $view = self::VOUCHER_TYPES[$type][1] ?? VoucherAccess::viewKey($type);

            if ((in_array($view, $keys, true) && SyncGate::moduleOn($b, $module)) || (isset(self::ALSO[$type]) && in_array(self::ALSO[$type][1], $keys, true) && SyncGate::moduleOn($b, self::ALSO[$type][0]))) {
                $seen[] = $type;
            }
        }

        return $seen;
    }

    /** Key a voucher push needs: create or reverse key of the type; false when the type is not pushed. */
    public static function voucherKey(string $type, string $action): string|false
    {
        $row = self::VOUCHER_TYPES[$type] ?? null;

        $key = match ($action) {
            'create' => $row[2] ?? null,
            'reverse' => $row[3] ?? null,
            default => null,
        };

        return $key ?? false;
    }

    /** Dates that are nobody's task; batch 40 (M68.01): the day of an event has the title of the booking, so only for who sees bookings. @param list<string> $keys @return list<string> */
    private static function hiddenSchedules(array $keys): array
    {
        return [...\App\Modules\Operations\Support\ScheduleLinks::quiet(), ...(in_array('service.events.booking.view', $keys, true) ? [] : ['event_day'])];
    }

    // ---------------------------------------------------------------- asset and operation types

    private static function assetTypes(): array
    {
        try {
            return array_keys(AssetTypes::all());
        } catch (Throwable) {
            return [];
        }
    }

    public static function assetKey(string $type, string $action): string
    {
        try {
            return AssetTypes::permission($type, $action);
        } catch (Throwable) {
            return 'core.asset.asset.'.$action;
        }
    }

    /** @return list<string> */
    private static function assetKeys(string $action): array
    {
        return array_values(array_unique(['core.asset.asset.'.$action, ...array_map(fn ($t) => self::assetKey((string) $t, $action), self::assetTypes())]));
    }

    /** @return list<string> asset types the person sees, with their module on */
    public static function assetTypesSeen(Business $b, array $keys): array
    {
        return array_values(array_filter(self::assetTypes(), function ($type) use ($b, $keys) {
            $key = self::assetKey((string) $type, 'view');

            return in_array($key, $keys, true) && SyncGate::moduleOn($b, SyncGate::moduleOfKey($key));
        }));
    }

    /** @return list<string> */
    private static function operationKeys(string $action): array
    {
        return array_values(array_unique(array_map(fn ($t) => Operations::permissionPrefix($t).'.'.$action, Operation::TYPES)));
    }

    /** @return list<string> operation types the person sees, with their module on */
    public static function operationTypesSeen(Business $b, array $keys): array
    {
        return array_values(array_filter(Operation::TYPES, function ($type) use ($b, $keys) {
            $prefix = Operations::permissionPrefix($type);

            return in_array($prefix.'.view', $keys, true) && SyncGate::moduleOn($b, SyncGate::moduleOfKey($prefix));
        }));
    }

    /** @return list<string> */
    private static function finalOperationStatuses(): array
    {
        try {
            return (array) OperationSettings::finalStatuses();
        } catch (Throwable) {
            return ['completed', 'abandoned', 'cancelled', 'closed'];
        }
    }

    /** The loans this member may not see: of an association to its members (batch 30, M49.03), given ahead at a brick kiln (batch 42, M72.03). The owner sees all. @param list<string> $keys */
    private static function hiddenLoanOperations(Business $business, User $user, array $keys): \Illuminate\Database\Query\Builder
    {
        $kept = SyncGate::isOwner($business, $user) ? [] : array_keys(array_diff(['charge_account' => 'community.association.loan.view', 'kept_by' => 'commerce.brick.dadon.view'], $keys));

        return \Illuminate\Support\Facades\DB::table('loans')->where('business_id', $business->getKey())
            ->where(fn ($q) => $kept === [] ? $q->whereRaw('false') : array_map(fn (string $column) => $q->orWhereNotNull($column), $kept))->select('operation_id');
    }
}
