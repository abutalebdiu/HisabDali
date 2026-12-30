<?php

namespace Database\Seeders;

use App\Modules\BusinessTypes\Database\Seeders\BusinessTypeSeeder;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\Locations\Database\Seeders\LocationSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\Policies\Database\Seeders\HelpArticleSeeder;
use App\Modules\Policies\Database\Seeders\PolicyDocumentSeeder;
use App\Modules\Templates\Database\Seeders\NotificationTemplateSeeder;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    // Model events stay on: many models fill their search key and business in "saving" and "creating".

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $this->call(UnitSeeder::class);
        $this->call(\App\Modules\AccountHeads\Database\Seeders\AccountHeadsSeeder::class);
        // Batch 26 (M79.10): the years of salary tax, not confirmed by anybody yet.
        $this->call(\App\Modules\StaffFunds\Database\Seeders\SalaryTaxYearSeeder::class);
        $this->call(UnitConversionSeeder::class);
        $this->call(ProductCategorySeeder::class);
        $this->call(\App\Modules\Sellers\Database\Seeders\ModerationRuleSeeder::class);
        $this->call(\App\Modules\Delivery\Database\Seeders\DeliveryClassSeeder::class);
        // Batch 17 (M19.04): courier companies, without prices.
        $this->call(\App\Modules\Couriers\Database\Seeders\CourierSeeder::class);
        $this->call(LocationSeeder::class);
        $this->call(CropSeeder::class);
        // M80.01 (batch 19): after the product categories, some of which it is linked to.
        $this->call(\App\Modules\Classifieds\Database\Seeders\AdCategorySeeder::class);
        $this->call(\App\Modules\AdReview\Database\Seeders\AdRejectReasonSeeder::class);
        // M81.01 (batch 22): kinds of service and services, without prices.
        $this->call(\App\Modules\ServiceCatalog\Database\Seeders\ServiceCatalogSeeder::class);
        // M29.01 (batch 25): what is priced, without prices.
        $this->call(\App\Modules\MarketPrices\Database\Seeders\PriceSubjectSeeder::class);
        $this->call(PlatformModuleSeeder::class);
        $this->call(\App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder::class);
        $this->call(\App\Modules\Assets\Database\Seeders\AssetTypeSeeder::class);
        $this->call(\App\Modules\CropCycles\Database\Seeders\CropTaskTemplateSeeder::class);
        $this->call(BusinessTypeSeeder::class);
        $this->call(NotificationTemplateSeeder::class);
        $this->call(\App\Modules\Notifications\Database\Seeders\NotificationTemplatesSeeder::class);
        $this->call(PolicyDocumentSeeder::class);
        $this->call(HelpArticleSeeder::class);
        $this->call(\App\Modules\Help\Database\Seeders\HelpSeeder::class);
        $this->call(\App\Modules\AppVersions\Database\Seeders\AppVersionSeeder::class);
        $this->call(\App\Modules\DataRetention\Database\Seeders\DataClassSeeder::class);
        $this->call(\App\Modules\SmsPacks\Database\Seeders\SmsPackSeeder::class);
        $this->call(\App\Modules\Ai\Database\Seeders\AiSeeder::class);

        // Sample owner, staff and admins for trying the panels (password "hisab1234").
        if (app()->environment('local')) {
            $this->call(PortalDemoSeeder::class);
            $this->call(\App\Modules\Villages\Database\Seeders\VillageProposalSeeder::class);
            $this->call(\App\Modules\AdminUsers\Database\Seeders\AdminUsersDemoSeeder::class);
            $this->call(\App\Modules\AdminBusinesses\Database\Seeders\AdminBusinessesDemoSeeder::class);
            $this->call(\App\Modules\AuditLog\Database\Seeders\AuditLogDemoSeeder::class);
            $this->call(\App\Modules\Ledger\Database\Seeders\LedgerDemoSeeder::class);
            $this->call(\App\Modules\AccountSecurity\Database\Seeders\AccountSecuritySeeder::class);
            $this->call(\App\Modules\AccountSecurity\Database\Seeders\DeviceProtectionSeeder::class);
            $this->call(\App\Modules\NumberChange\Database\Seeders\NumberChangeSeeder::class);
            $this->call(\App\Modules\Privacy\Database\Seeders\PrivacySeeder::class);
            // Batch 3: the farm "রহিম খামার" with plots, stock, a crop cycle, workers, machines and a harvest.
            $this->call(\App\Modules\Farm\Database\Seeders\FarmDemoSeeder::class);
            $this->call(\App\Modules\Stock\Database\Seeders\StockDemoSeeder::class);
            $this->call(\App\Modules\CropCycles\Database\Seeders\CropCycleDemoSeeder::class);
            $this->call(\App\Modules\Labour\Database\Seeders\LabourDemoSeeder::class);
            $this->call(\App\Modules\Machinery\Database\Seeders\MachineryDemoSeeder::class);
            $this->call(\App\Modules\Harvests\Database\Seeders\HarvestDemoSeeder::class);
            $this->call(\App\Modules\MarketPrices\Database\Seeders\MarketPriceDemoSeeder::class);
            // Batch 18: employees and attendance of the farm (M79).
            $this->call(\App\Modules\Hr\Database\Seeders\HrDemoSeeder::class);
            // Batch 4 (MS2): vouchers, money accounts, buying, selling, income and expense, loans.
            $this->call(\App\Modules\Vouchers\Database\Seeders\VoucherDemoSeeder::class);
            $this->call(\App\Modules\Cashbook\Database\Seeders\CashbookDemoSeeder::class);
            $this->call(\App\Modules\Purchases\Database\Seeders\PurchaseDemoSeeder::class);
            $this->call(\App\Modules\Sales\Database\Seeders\SalesDemoSeeder::class);
            $this->call(\App\Modules\IncomeExpense\Database\Seeders\IncomeExpenseDemoSeeder::class);
            $this->call(\App\Modules\Loans\Database\Seeders\LoanDemoSeeder::class);
            // Batch 5 (MS3): SMS, parties' credit and reminders, bills, petty cash, imports.
            $this->call(\App\Modules\Sms\Database\Seeders\SmsDemoSeeder::class);
            $this->call(\App\Modules\SmsPacks\Database\Seeders\SmsPackDemoSeeder::class);
            $this->call(\App\Modules\SmsPurchases\Database\Seeders\SmsPurchaseDemoSeeder::class);
            $this->call(\App\Modules\Parties\Database\Seeders\PartiesDemoSeeder::class);
            $this->call(\App\Modules\RecurringBills\Database\Seeders\RecurringBillDemoSeeder::class);
            $this->call(\App\Modules\Meters\Database\Seeders\MeterDemoSeeder::class);
            $this->call(\App\Modules\PettyCash\Database\Seeders\PettyCashDemoSeeder::class);
            $this->call(\App\Modules\Imports\Database\Seeders\ImportDemoSeeder::class);
            $this->call(\App\Modules\Billing\Database\Seeders\BillingDemoSeeder::class);
            $this->call(\App\Modules\LocationReports\Database\Seeders\LocationStatsSeeder::class);
            // Batch 7 (MS4/MS5): lots, notifications, system health, data copies, a breach drill, AI drafts.
            $this->call(\App\Modules\Lots\Database\Seeders\LotDemoSeeder::class);
            $this->call(\App\Modules\Notifications\Database\Seeders\NotificationsDemoSeeder::class);
            $this->call(\App\Modules\SystemHealth\Database\Seeders\SystemHealthSeeder::class);
            $this->call(\App\Modules\DataExports\Database\Seeders\DataExportSeeder::class);
            $this->call(\App\Modules\Breaches\Database\Seeders\BreachSeeder::class);
            $this->call(\App\Modules\AiDrafts\Database\Seeders\AiDraftsDemoSeeder::class);
            // Batch 8: a second business and role for রহিম, input use, other crop use, a sync conflict.
            $this->call(\App\Modules\Profile\Database\Seeders\ProfileDemoSeeder::class);
            $this->call(\App\Modules\InputUse\Database\Seeders\InputUseDemoSeeder::class);
            // Batch 25 (M33.05): two machines of the demo farm with their cost and depreciation.
            $this->call(\App\Modules\Depreciation\Database\Seeders\DepreciationDemoSeeder::class);
            $this->call(\App\Modules\CropUses\Database\Seeders\CropUseDemoSeeder::class);
            $this->call(\App\Modules\Sync\Database\Seeders\SyncDemoSeeder::class);
            // Batch 18: QR codes of রহিম খামার, a machine and a harvest lot.
            $this->call(\App\Modules\QrCodes\Database\Seeders\QrCodeDemoSeeder::class);
            // Batch 25: three sample entries of the farm knowledge, without doses (M27.03).
            $this->call(\App\Modules\FarmKnowledge\Database\Seeders\KnowledgeDemoSeeder::class);
            // Batch 25: two sample questions of রহিম খামার to a farm expert (M27.04).
            $this->call(\App\Modules\FarmCases\Database\Seeders\FarmCaseDemoSeeder::class);
            // Batch 25: made-up weather for রহিম খামার (M28.01).
            $this->call(\App\Modules\Weather\Database\Seeders\WeatherDemoSeeder::class);
            // Batch 25: cows, chickens and a pond of রহিম খামার with their money (M30.02).
            $this->call(\App\Modules\LivestockBooks\Database\Seeders\LivestockDemoSeeder::class);
            // Batch 21: vehicles, drivers, duties and papers of "রহিম পরিবহন" (M37).
            $this->call(\App\Modules\Vehicles\Database\Seeders\TransportDemoSeeder::class);
            // Batch 25 (M40.02): fuel of the pickup and a CNG of that business.
            $this->call(\App\Modules\FuelLogs\Database\Seeders\FuelDemoSeeder::class);
            // Batch 26 (M40.03): a city bus of that business with nine days of sheets and another owner.
            $this->call(\App\Modules\CityBus\Database\Seeders\CityBusDemoSeeder::class);
            // Batch 26 (M40.04): a small charging garage of that business.
            $this->call(\App\Modules\ChargingGarage\Database\Seeders\ChargingDemoSeeder::class);
            // Batch 26: services, staff and the rest of "রহিমা বিউটি পার্লার" (M42).
            $this->call(\App\Modules\SalonServices\Database\Seeders\SalonDemoSeeder::class);
            // Batch 27: clothes, prices and orders of "পরিষ্কার লন্ড্রি" (M43).
            $this->call(\App\Modules\LaundryPrices\Database\Seeders\LaundryDemoSeeder::class);
            // Batch 27: packages, a group and travellers of "নূর ট্রাভেলস" (M44).
            $this->call(\App\Modules\TravelPackages\Database\Seeders\TravelDemoSeeder::class);
            // Batch 28: two projects of "ভরসা কনস্ট্রাকশন" (M45).
            $this->call(\App\Modules\ConProjects\Database\Seeders\ContractorDemoSeeder::class);
            // Batch 28: rates, an estimate and jobs of "রঙিন প্রেস" (M46).
            $this->call(\App\Modules\PressRates\Database\Seeders\PressDemoSeeder::class);
            // Batch 29: clients, projects and hours of "নকশা আইটি" (M47).
            $this->call(\App\Modules\FreeProjects\Database\Seeders\FreelancerDemoSeeder::class);
            // Batch 29: members, donors and committees of "নমুনা জামে মসজিদ" (M48).
            $this->call(\App\Modules\CommunityPeople\Database\Seeders\MosqueDemoSeeder::class);
            // Batch 30: members, shares and savings of "নমুনা সঞ্চয় সমিতি" (M49).
            $this->call(\App\Modules\CoopMembers\Database\Seeders\CoopDemoSeeder::class);
            // Batch 31: flats, owners and charges of "নমুনা ফ্ল্যাট মালিক সমিতি" (M50).
            $this->call(\App\Modules\Flats\Database\Seeders\BuildingDemoSeeder::class);
            // Batch 31: members, subscriptions, gifts, a grant and two projects of "নমুনা ক্লাব ও পাঠাগার" (M51).
            $this->call(\App\Modules\ClubPeople\Database\Seeders\ClubDemoSeeder::class);
            // Batch 32: "নমুনা নিজের হিসাব" (M52): entries, accounts, a budget, savings, lending and a tax list.
            $this->call(\App\Modules\Home\Database\Seeders\HomeDemoSeeder::class);
            // Batch 32: "নমুনা পরিবার" (M53): members, common and own costs, money given.
            $this->call(\App\Modules\Family\Database\Seeders\FamilyDemoSeeder::class);
            // Batch 33: "নমুনা মেস" (M54): members, rooms, a manager, and the meals and money of two months.
            $this->call(\App\Modules\Mess\Database\Seeders\MessDemoSeeder::class);
            // Batch 33: "নমুনা বাড়িওয়ালা" (M55): two houses, seven units, tenants of now and one who left.
            $this->call(\App\Modules\Tenants\Database\Seeders\RentDemoSeeder::class);
            // Batch 34: "নমুনা সহকারী" (M56): bills, papers, special days and tasks of one person.
            $this->call(\App\Modules\MyBills\Database\Seeders\MyDemoSeeder::class);
            // Batch 35: "নমুনা ডেইরি খামার" (M58): four cows, two calves, twenty days of milk.
            $this->call(\App\Modules\DairyCows\Database\Seeders\DairyDemoSeeder::class);
            // Batch 35: "নমুনা পোল্ট্রি খামার" (M57): two running flocks and one that is sold.
            $this->call(\App\Modules\PoultryFlocks\Database\Seeders\PoultryDemoSeeder::class);
            // Batch 47: "নমুনা মৎস্য খামার" (M85): four ponds, one on a lease, three cycles with feed and sample weights, sales at an arot, a round of a hatchery.
            $this->call(\App\Modules\FishCycles\Database\Seeders\FishDemoSeeder::class);
            // Batch 36: "নমুনা গরু মোটাতাজাকরণ" (M59): five bulls of one lot, three weighings, feed, one sold and one booked.
            $this->call(\App\Modules\FatCattle\Database\Seeders\FatDemoSeeder::class);
            // Batch 36: "নমুনা ফিড ও ভেট দোকান" (M60): goods of two companies by lot, dues and a target, farmers on credit.
            $this->call(\App\Modules\FeedGoods\Database\Seeders\FeedShopDemoSeeder::class);
            // Batch 37: "নমুনা রাইস মিল ও হিমাগার" (M61): paddy bought, dried and milled, costs, sacks of farmers in two rooms.
            $this->call(\App\Modules\MillRuns\Database\Seeders\RiceMillDemoSeeder::class);
            // Batch 37: "নমুনা কাপড় ও টেইলার্স" (M62): two goods with sizes, stock, a sale, and orders of the tailor.
            $this->call(\App\Modules\ClothGoods\Database\Seeders\ClothShopDemoSeeder::class);
            // Batch 38: "নমুনা মোবাইল কর্নার" (M63): phones with invented IMEIs, two sales with their warranty, one of them at a service centre; repairs, used phones and instalments.
            $this->call(\App\Modules\PhoneGoods\Database\Seeders\PhoneShopDemoSeeder::class);
            // Batch 38: "নমুনা হার্ডওয়্যার ও বিল্ডার্স" (M64): rod, cement, bricks and sand, two customers with three sites, a straight delivery and one from the store.
            $this->call(\App\Modules\BuildGoods\Database\Seeders\HardwareDemoSeeder::class);
            // Batch 39: "নমুনা মোবাইল ব্যাংকিং পয়েন্ট" (M65): three floats, two recharge balances and the drawer, two days of entries, one day matched; then commission and recharge.
            $this->call(\App\Modules\MfsFloats\Database\Seeders\MfsAgentDemoSeeder::class);
            // Batch 41: "নমুনা বালতি কারখানা" (M70): raw materials bought, two products and a part with their lists, three production orders.
            $this->call(\App\Modules\FactoryGoods\Database\Seeders\FactoryDemoSeeder::class);
            // Batch 42: "নমুনা ফার্নিচার ঘর" (M71): logs measured and bought, one sawing, showroom pieces; then quotes and orders, wages of the makers.
            $this->call(\App\Modules\FurnitureGoods\Database\Seeders\FurnitureDemoSeeder::class);
            // Batch 43: "নমুনা আইডিয়াল মাদ্রাসা ও স্কুল" (M73): five classes, 14 students with guardians and consents, fees, a lillah fund, donations, costs, pay; "নমুনা কোচিং সেন্টার" (M74): three batches with a timetable, two teachers, nine students, fees.
            $this->call(\App\Modules\EduBatches\Database\Seeders\SchoolDemoSeeder::class);
            $this->call(\App\Modules\EduBatches\Database\Seeders\CoachingDemoSeeder::class);
            // Batch 44: "নমুনা গৃহশিক্ষক" (M75): three places, four students, two months of fees with one owed, two weeks in the book of days.
            $this->call(\App\Modules\EduTutor\Database\Seeders\TutorDemoSeeder::class);
            // Batch 44: "নমুনা ডাক্তারের চেম্বার" (M76), without HR and with no name of a patient: hours, two weeks of serials by number, fees, rent, one assistant with a month of pay.
            $this->call(\App\Modules\ChamberFees\Database\Seeders\ChamberDemoSeeder::class);
            // Batch 45 (M76.04): a doctor with two chambers.
            $this->call(\App\Modules\ChamberPlaces\Database\Seeders\PlaceDemoSeeder::class);
            // Batch 45 (M77): a diagnostic centre by numbers of bills, both gates shut.
            $this->call(\App\Modules\DiagBills\Database\Seeders\DiagDemoSeeder::class);
            // Batch 47 (M84): "নমুনা গ্যারেজ": six vehicles, eight job cards in different steps, a part from outside that is owed, two mechanics with a commission.
            $this->call(\App\Modules\GarageBills\Database\Seeders\GarageDemoSeeder::class);
            // Batch 46 (M82): "নমুনা ভাতের হোটেল": a menu with half and full, recipes, six tables, the market, a week of orders and bills.
            $this->call(\App\Modules\RestBills\Database\Seeders\RestDemoSeeder::class);
            // Batch 46 (M83): "নমুনা ফার্মেসি": twelve invented medicines with batches, purchases with a due, two weeks of sales, returns to the company.
            $this->call(\App\Modules\MedReturns\Database\Seeders\PharmacyDemoSeeder::class);
            // Batch 45 (M78): "নমুনা পশু চিকিৎসালয়": animals, two weeks of visits with their bills, medicine and vaccines.
            $this->call(\App\Modules\VetVisits\Database\Seeders\VetDemoSeeder::class);
            // Batch 42: "নমুনা ইটভাটা" (M72), without HR: a closed and a running season, raw bricks, two rounds, coal and soil; then sardars, money ahead and wages.
            $this->call(\App\Modules\BrickSeasons\Database\Seeders\BrickDemoSeeder::class);
            // Batch 41: "নমুনা গেস্ট হাউস" (M69): nine rooms, bookings, a guest book, food on a room, bills of guests who left, an online agent.
            $this->call(\App\Modules\HotelBills\Database\Seeders\HotelDemoSeeder::class);
            // Batch 40: "নমুনা মিষ্টি ও বেকারি" (M67): raw materials, six goods with recipes, two days baked and sold, one waste; then orders, goods to shops, wages.
            $this->call(\App\Modules\BakeGoods\Database\Seeders\BakeryDemoSeeder::class);
            // Batch 40: "নমুনা কমিউনিটি সেন্টার ও ক্যাটারিং" (M68): two halls, three shifts, packages, four bookings with their money, then costs.
            $this->call(\App\Modules\EventBookings\Database\Seeders\CateringDemoSeeder::class);
            // Batch 39: "নমুনা লাইব্রেরি ও স্টেশনারি" (M66): books with an old and a new edition, small goods, purchases, sales, quick keys; then orders of schools.
            $this->call(\App\Modules\BookGoods\Database\Seeders\BookShopDemoSeeder::class);
            // Batch 22: providers of services (M81.02), one of them a business of রহিম.
            $this->call(\App\Modules\ServiceProviders\Database\Seeders\ServiceProviderDemoSeeder::class);
            // Batch 22: a booking in each state at the first of them (M81.04).
            $this->call(\App\Modules\ServiceBookings\Database\Seeders\ServiceBookingDemoSeeder::class);
            // M81.16 (batch 48): an office of its buyers, with two places and somebody who may only ask.
            $this->call(\App\Modules\ServiceOffices\Database\Seeders\ServiceOfficeDemoSeeder::class);
            // M81.13 (batch 24): a free visit under the warranty, and a list of goods.
            $this->call(\App\Modules\ServiceWarranty\Database\Seeders\ServiceWarrantyDemoSeeder::class);
            // M81.16 (batch 48): a yearly package, a contract that runs and one that waits.
            $this->call(\App\Modules\ServicePlans\Database\Seeders\ServicePlanDemoSeeder::class);
        }
    }
}
