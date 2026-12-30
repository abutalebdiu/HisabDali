<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Account delete after the 30-day wait (M01.05) and number change holds and approvals (M01.06).
Schedule::call(fn () => \App\Modules\AccountSecurity\Support\AccountDeletion::runDue())
    ->dailyAt('03:00')->timezone('Asia/Dhaka')->name('account-deletions')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\NumberChange\Support\MobileChange::applyDue())
    ->everyFifteenMinutes()->name('mobile-change-holds')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\NumberChange\Support\MobileChange::expireApprovals())
    ->dailyAt('03:30')->timezone('Asia/Dhaka')->name('recovery-approvals-expire');

// Batch 3: crop calendar tasks and reminders (M41.02), and the nightly stock-value check (M13.07).
Schedule::call(fn () => \App\Modules\Operations\Support\ScheduleJob::run())
    ->dailyAt('01:30')->timezone('Asia/Dhaka')->name('schedule-occurrences')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Operations\Support\ReminderJob::run())
    ->dailyAt('07:00')->timezone('Asia/Dhaka')->name('schedule-reminders')->withoutOverlapping();
Schedule::call(function () {
    \App\Models\Business::query()->where('type', 'farm')->each(function ($business) {
        $differences = \App\Modules\Stock\Support\Costing::reconcile($business);
        if ($differences !== []) {
            \Illuminate\Support\Facades\Log::warning('Stock value differs from the ledger', ['business_id' => $business->id, 'accounts' => $differences]);
        }
    });
})->dailyAt('02:30')->timezone('Asia/Dhaka')->name('stock-value-reconcile')->withoutOverlapping();

// Batch 5 (MS3): recurring bills, petty cash alerts, dues reminders, old SMS orders, import file purge.
Schedule::call(fn () => \App\Modules\Imports\Support\Importer::purgeFiles())->dailyAt('04:00')->timezone('Asia/Dhaka')->name('import-files-purge')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\RecurringBills\Support\BillScheduler::run())->dailyAt('06:00')->timezone('Asia/Dhaka')->name('recurring-bills')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\PettyCash\Support\PettyBoxes::runAlerts())->dailyAt('07:00')->timezone('Asia/Dhaka')->name('petty-cash-alerts')->withoutOverlapping();
// Added by hand (batch 9, M12.07): draft/sent quotations past their valid-until date become "expired".
Schedule::call(fn () => \App\Modules\Quotations\Support\Quotations::runDaily())->dailyAt('00:45')->timezone('Asia/Dhaka')->name('quotations-expire')->withoutOverlapping();
// Batch 9: cheque reminders (M13.15): N days before the cheque date and on the date (cheques.remind_days_before).
Schedule::call(fn () => \App\Modules\Cheques\Support\ChequeReminders::run())->dailyAt('07:15')->timezone('Asia/Dhaka')->name('cheque-reminders')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Parties\Support\DuesReminder::run(now('Asia/Dhaka')))->dailyAt('10:00')->timezone('Asia/Dhaka')->name('parties-dues-reminder')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\SmsPurchases\Support\SmsOrders::cancelStale())->dailyAt('03:00')->timezone('Asia/Dhaka')->name('sms-orders-cancel-stale')->withoutOverlapping();

// Batch 6: trial and fee status by date (M32.10; does nothing while the fee system is off) and area statistics (M23.04).
Schedule::call(fn () => \App\Modules\Billing\Support\Subscriptions::advance())->dailyAt('00:30')->timezone('Asia/Dhaka')->name('billing-subscriptions-advance')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\LocationReports\Support\LocationStatsJob::run())->dailyAt('02:00')->timezone('Asia/Dhaka')->name('report-location-stats')->withoutOverlapping();

// Batch 7: lot expiry and low stock (M09.03/M09.04), notifications (M22.02), monitoring and backups (M26.02/M26.03),
// data copies and breach clocks (M26.07/M26.08), AI logs and drafts (M36).
Schedule::call(fn () => \App\Modules\Lots\Support\StockAlerts::run())->dailyAt('07:00')->timezone('Asia/Dhaka')->name('stock-lot-alerts')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Notifications\Support\Notify::dispatchDue())->everyMinute()->name('notifications-push')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Notifications\Support\Notify::purgeOld())->dailyAt('03:30')->timezone('Asia/Dhaka')->name('notifications-purge')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\SystemHealth\Support\Evaluator::run())->everyMinute()->name('monitor-evaluate')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\SystemHealth\Support\BackupCheck::run())->everyFiveMinutes()->name('backup-check')->withoutOverlapping();
// Batch 49 (M26.02): the nightly backup, one an admin asked for, and the monthly restore test (off until HISAB_RESTORE_TEST). In the background: they take long and must not hold up the other jobs.
Schedule::command('hisab:backup --scheduled')->dailyAt(\App\Modules\SystemHealth\Support\Backups::time())->timezone('Asia/Dhaka')->when(fn () => \App\Modules\SystemHealth\Support\Backups::on())->name('backup-nightly')->withoutOverlapping(360)->runInBackground();
Schedule::command('hisab:backup --wanted')->everyMinute()->when(fn () => \App\Modules\SystemHealth\Support\Backups::wanted())->name('backup-wanted')->withoutOverlapping(360)->runInBackground();
Schedule::command('hisab:backup-restore-test')->dailyAt((string) \App\Modules\SystemHealth\Support\HealthSettings::get('backup.restore_time'))->timezone('Asia/Dhaka')->when(fn () => \App\Modules\SystemHealth\Support\RestoreRun::due())->name('backup-restore-test')->withoutOverlapping(360)->runInBackground();
Schedule::call(fn () => \App\Modules\SystemHealth\Support\AlertService::purgeOld())->dailyAt('04:30')->timezone('Asia/Dhaka')->name('system-alerts-purge')->withoutOverlapping();
// Batch 50 (M03.05): an import of places no queue worker took, and the files of old ones.
Schedule::command('hisab:locations-import --waiting')->everyMinute()->when(fn () => \App\Modules\Locations\Support\Import\PlaceImports::waiting())->name('location-imports-waiting')->withoutOverlapping(60)->runInBackground();
Schedule::call(fn () => \App\Modules\Locations\Support\Import\PlaceImports::purgeFiles())->dailyAt('04:10')->timezone('Asia/Dhaka')->name('location-import-files-purge')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\DataExports\Support\DataExports::purge())->everyTenMinutes()->name('data-exports-purge')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Breaches\Support\Breaches::reminders())->everyFifteenMinutes()->name('breach-deadline-reminders')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Breaches\Support\BreachNotices::runWaves())->everyMinute()->name('breach-notice-waves')->withoutOverlapping();
// Batch 18 (M22.05): messages to everybody in a place, a wave a minute; the lists of who got old ones go.
Schedule::call(fn () => \App\Modules\AreaMessages\Support\AreaSender::run())->everyMinute()->name('area-messages')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\AreaMessages\Support\AreaSender::purge())->dailyAt('03:35')->timezone('Asia/Dhaka')->name('area-messages-purge')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Ai\Support\AiLog::purgeText())->dailyAt('03:45')->timezone('Asia/Dhaka')->name('ai-log-purge')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\AiDrafts\Support\DraftJobs::closeStale())->hourly()->name('ai-draft-close')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\AiDrafts\Support\DraftJobs::quality())->dailyAt('02:30')->timezone('Asia/Dhaka')->name('ai-quality-daily')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\AiDrafts\Support\DraftJobs::retention())->dailyAt('03:00')->timezone('Asia/Dhaka')->name('ai-draft-retention')->withoutOverlapping();
// Batch 16: old questions about the books go (M36.04).
Schedule::call(fn () => \App\Modules\AiQuestions\Support\Questions::purge())->dailyAt('03:20')->timezone('Asia/Dhaka')->name('ai-questions-purge')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\AiDrafts\Support\ReviewSampler::run())->weeklyOn(1, '04:00')->timezone('Asia/Dhaka')->name('ai-review-sample')->withoutOverlapping();

// Batch 8: profile photos, offline sync housekeeping, party link expiry.
Schedule::call(fn () => \App\Modules\Profile\Support\ProfilePhotos::purge())->dailyAt('03:40')->timezone('Asia/Dhaka')->name('profile-photo-cleanup')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Sync\Support\Tombstones::prune())->dailyAt('03:10')->timezone('Asia/Dhaka')->name('sync-tombstones-prune')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Sync\Support\SyncHousekeeping::run())->dailyAt('03:15')->timezone('Asia/Dhaka')->name('sync-purge')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Sync\Support\SyncConflicts::remind())->hourly()->name('sync-conflict-reminders')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Parties\Support\PartyLinks::expireDue())->dailyAt('01:00')->timezone('Asia/Dhaka')->name('party-links-expire')->withoutOverlapping();

// Batch 10: licences past their last day end, and reminders 30, 7 and 1 days before (M15.02, sellers.licence_remind_days).
Schedule::call(fn () => \App\Modules\Sellers\Support\Licences::run())->dailyAt(\App\Modules\Sellers\Support\SellerSettings::get('job_time'))->timezone('Asia/Dhaka')->name('seller-licences')->withoutOverlapping();
// Batch 10: add-on use counted each night, and the fee invoices (M32.02, M32.03; both do nothing while the fee system is off).
Schedule::call(fn () => \App\Modules\Billing\Support\Meters::snapshot())->dailyAt(\App\Modules\Billing\Support\BillingSettings::get('count_time'))->timezone('Asia/Dhaka')->name('billing-meters-count')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Billing\Support\PlatformInvoices::run())->dailyAt(\App\Modules\Billing\Support\BillingSettings::get('invoice_time'))->timezone('Asia/Dhaka')->name('billing-invoices')->withoutOverlapping();
// Batch 11: the owner hears of the end of the trial, the extra time, the limit and a new price (M32.12, M32.06; nothing while the fee system is off).
Schedule::call(fn () => \App\Modules\Billing\Support\FeeReminders::run())->dailyAt(\App\Modules\Billing\Support\BillingSettings::get('remind_time'))->timezone('Asia/Dhaka')->name('billing-reminders')->withoutOverlapping();
// Batch 11: paper expiry reminders in the app, by push, and by e-mail or SMS where the owner switched them on (M34.02).
Schedule::call(fn () => \App\Modules\Documents\Support\ExpiryReminders::run())->dailyAt(\App\Modules\Documents\Support\DocumentSettings::get('job_time'))->timezone('Asia/Dhaka')->name('document-expiry-reminders')->withoutOverlapping();
// Batch 21 (M13.20): entries that came late into a closed year, one notice a day per business.
Schedule::call(fn () => \App\Modules\YearClose\Support\LateEntries::run())->dailyAt((string) \App\Modules\YearClose\Support\YearCloseSettings::get('job_time'))->timezone('Asia/Dhaka')->name('year-close-late')->withoutOverlapping();
// Batch 21 (M33.03): services of assets whose km or hours are reached before their day.
Schedule::call(fn () => \App\Modules\AssetCare\Support\ServiceNews::run())->dailyAt((string) \App\Modules\AssetCare\Support\AssetCareSettings::get('job_time'))->timezone('Asia/Dhaka')->name('asset-service-news')->withoutOverlapping();
// Batch 11 (M09.05): goods of unpaid online orders are let go when their time is up.
Schedule::call(fn () => \App\Modules\OnlineStock\Support\Reservations::expireDue())->everyFiveMinutes()->name('online-stock-expire')->withoutOverlapping();
// Batch 12 (M15.12): every live listing against its price lists, licences and the admin's rules; stock and price changes are followed at once.
Schedule::call(fn () => \App\Modules\Listings\Support\ListingRefresh::run())->dailyAt(\App\Modules\Listings\Support\ListingSettings::get('refresh_time'))->timezone('Asia/Dhaka')->name('listings-refresh')->withoutOverlapping();
// Batch 17 (M15.14): vehicles whose days in the shop end, and visits: reminders, no answer, old ones deleted.
Schedule::call(fn () => \App\Modules\BigListings\Support\BigTerms::run())->hourly()->name('big-listings')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\BigListings\Support\Viewings::run())->everyThirtyMinutes()->name('listing-viewings')->withoutOverlapping();
// Batch 19 (M80.02): drafts of ads nobody touched for a long time go with their pictures.
Schedule::call(fn () => \App\Modules\Classifieds\Support\Ads::run())->dailyAt((string) \App\Modules\Classifieds\Support\AdSettings::get('job_time'))->timezone('Asia/Dhaka')->name('ad-drafts-purge')->withoutOverlapping();
// Batch 22 (M80.13): pictures and numbers of identity checks go when their day has come.
Schedule::call(fn () => \App\Modules\IdentityChecks\Support\IdentityChecks::run())->dailyAt((string) \App\Modules\IdentityChecks\Support\IdentitySettings::get('job_time'))->timezone('Asia/Dhaka')->name('identity-purge')->withoutOverlapping();
// Batch 25 (M27.03): entries of the farm knowledge past their day are marked and lose their doses; the admins hear of what must be checked again.
Schedule::call(fn () => \App\Modules\FarmKnowledge\Support\Entries::run())->dailyAt((string) \App\Modules\FarmKnowledge\Support\KnowledgeSettings::get('job_time'))->timezone('Asia/Dhaka')->name('farm-knowledge')->withoutOverlapping();
// Batch 25 (M27.01, M27.04): pictures of crops past their days; questions to the farm expert that wait too long, ended by themselves, or whose outcome is asked.
Schedule::call(fn () => \App\Modules\CropPhotos\Support\PlantLooks::run())->dailyAt((string) \App\Modules\FarmCases\Support\CaseSettings::get('job_time'))->timezone('Asia/Dhaka')->name('crop-photos-purge')->withoutOverlapping();
// M80.17 (batch 48): what the AI proposed for ads goes after 90 days.
Schedule::call(fn () => \App\Modules\AdWriter\Support\AdDrafts::run())->dailyAt((string) \App\Modules\AdWriter\Support\AdWriterSettings::get('job_time'))->timezone('Asia/Dhaka')->name('ad-ai-drafts-purge')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\FarmCases\Support\CaseJobs::run())->hourlyAt(20)->name('farm-cases')->withoutOverlapping();
// Batch 23 (M81.10): pictures of providers' papers whose day has come; who needs a newer police clearance, or has little time left to catch up with the checks.
Schedule::call(fn () => \App\Modules\ServiceProviders\Support\ProviderChecks::run())->dailyAt((string) \App\Modules\ServiceProviders\Support\ProviderRules::get('job_time'))->timezone('Asia/Dhaka')->name('service-provider-checks')->withoutOverlapping();
// Batch 20 (M80.09, M80.11): ads whose days are over or nearly over, and what was paid to lift them.
Schedule::call(fn () => \App\Modules\AdBoosts\Support\AdLife::run())->everyTenMinutes()->name('ad-life')->withoutOverlapping();
// M80.18 (batch 48): safe deals: hours that are over, a word before they are, decisions that became final, and deals that stand still.
Schedule::call(fn () => \App\Modules\SafeDeals\Support\SafeDeals::run())->everyTenMinutes()->name('safe-deals')->withoutOverlapping();
// Batch 22 (M80.12): packages of ads: months that begin and end, ads that go up by themselves by day, reminders.
Schedule::call(fn () => \App\Modules\AdPackages\Support\AdPackages::run())->everyTenMinutes()->name('ad-packages')->withoutOverlapping();
// Batch 48 (M81.16): orders of memberships nobody paid, and memberships with few days left.
Schedule::call(fn () => \App\Modules\ServiceMembers\Support\MemberOrders::run())->dailyAt((string) \App\Modules\ServiceMembers\Support\MemberSettings::get('job_time'))->timezone('Asia/Dhaka')->name('service-members')->withoutOverlapping();
// Batch 24 (M80.15): new ads beside the searches people keep, and searches nobody opens any more.
Schedule::call(fn () => \App\Modules\AdSearches\Support\AdSearchNews::run())->everyFiveMinutes()->name('ad-searches')->withoutOverlapping();
// Batch 20 (M80): SMS about ads, each a switch of the admin and off at the start.
Schedule::call(fn () => \App\Modules\Classifieds\Support\AdSmsSender::run())->everyMinute()->name('ad-sms')->withoutOverlapping();
// Batch 20 (M80.05, M80.06): old talks about ads with their pictures, old looks at numbers, wishes for a call nobody answered.
Schedule::call(fn () => \App\Modules\AdChats\Support\AdChats::run())->dailyAt((string) \App\Modules\AdChats\Support\AdChatRules::get('job_time'))->timezone('Asia/Dhaka')->name('ad-chats-purge')->withoutOverlapping();
// Batch 23 (M35.04): messages from QR pages that ended by themselves, and those that ended long ago.
Schedule::call(fn () => \App\Modules\QrMessages\Support\QrMessages::run())->dailyAt((string) \App\Modules\QrMessages\Support\QrMessageSettings::get('job_time'))->timezone('Asia/Dhaka')->name('qr-messages-purge')->withoutOverlapping();
// Batch 20: messages from the website that were closed long ago.
Schedule::call(fn () => \App\Modules\SiteMessages\Support\SiteMessages::run())->dailyAt((string) \App\Modules\SiteMessages\Support\SiteMessages::setting('job_time'))->timezone('Asia/Dhaka')->name('site-messages-purge')->withoutOverlapping();
// Batch 18 (M21.03): products in front whose days are over, or that may not be shown any more.
Schedule::call(fn () => \App\Modules\Featured\Support\FeaturedListings::run())->hourly()->name('featured-listings')->withoutOverlapping();
// Batch 13 (M17.07): orders not answered, not sent or not delivered in time.
Schedule::call(fn () => \App\Modules\SellerOrders\Support\OrderDeadlines::run())->everyThirtyMinutes()->name('shop-order-deadlines')->withoutOverlapping();
// Batch 15 (M20.01): complaints the seller did not answer, past their time, or without the buyer's answer.
Schedule::call(fn () => \App\Modules\Complaints\Support\Complaints::run())->everyFifteenMinutes()->name('complaints')->withoutOverlapping();
// Batch 16 (M20.02): disputes nobody answered, decisions nobody appealed against, money sellers did not give back in time.
Schedule::call(fn () => \App\Modules\Disputes\Support\Disputes::run())->everyFifteenMinutes()->name('disputes')->withoutOverlapping();
// Batch 17 (M20.03): one reminder in the app to buyers who have the goods and wrote nothing. (M16.04): saved products that are cheaper or back.
Schedule::call(fn () => \App\Modules\ShopReviews\Support\Reviews::remind())->dailyAt((string) config('hisabdali.shop_reviews.job_time', '10:15'))->timezone('Asia/Dhaka')->name('review-reminders')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Wishlists\Support\WishlistNews::run())->hourly()->name('wishlist-news')->withoutOverlapping();
// Batch 17 (M16.05): price offers nobody answered, agreed prices nobody used.
// Batch 18: listing prices follow offers that began or ended (M21.02).
Schedule::call(fn () => \App\Modules\ShopOffers\Support\ShopOffers::run())->everyFiveMinutes()->name('shop-offers')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\PriceOffers\Support\PriceOffers::run())->everyFifteenMinutes()->name('price-offers')->withoutOverlapping();
// Batch 17 (M20.04): talks of buyers and shops nobody wrote in for a year go with their pictures.
Schedule::call(fn () => \App\Modules\ShopChats\Support\ShopChats::run())->dailyAt(\App\Modules\ShopChats\Support\ChatSettings::get('job_time'))->timezone('Asia/Dhaka')->name('shop-chats-purge')->withoutOverlapping();
// Batch 15 (M18.03): payments nobody came back from, and orders not paid in time.
Schedule::call(fn () => \App\Modules\OnlinePayments\Support\OnlinePayments::run())->everyFiveMinutes()->name('online-payments')->withoutOverlapping();
// Batch 16 (M26.09): the super admins hear that the payment security test soon ends; without it nobody can pay online.
Schedule::call(fn () => \App\Modules\PaymentSecurity\Support\PaymentSecurity::remind())->dailyAt(\App\Modules\PaymentSecurity\Support\SecuritySettings::get('job_time'))->timezone('Asia/Dhaka')->name('payment-security-remind')->withoutOverlapping();
// Batch 18 (M26.05): in production, looks again while a passed security review counts, and tells who has to do something.
Schedule::call(fn () => \App\Modules\LaunchReview\Support\LaunchReviews::daily())->dailyAt(\App\Modules\LaunchReview\Support\LaunchSettings::get('job_time'))->timezone('Asia/Dhaka')->name('launch-review')->withoutOverlapping();
// Batch 16 (M18.06): refunds asked for at a gateway, and those due where the admin lets them go by themselves.
Schedule::call(fn () => \App\Modules\OnlinePayments\Support\Refunds::run())->everyTenMinutes()->name('online-refunds')->withoutOverlapping();
// Batch 16 (M18.11): drafts of payouts to sellers; they move no money.
Schedule::call(fn () => \App\Modules\SellerPayouts\Support\Payouts::run())->dailyAt(\App\Modules\SellerPayouts\Support\PayoutSettings::get('job_time'))->timezone('Asia/Dhaka')->name('seller-payouts')->withoutOverlapping();
// Batch 17 (M19.06, M19.07): offers agents did not answer, goods they did not fetch, and money nobody confirmed yet.
Schedule::call(fn () => \App\Modules\Agents\Support\AgentJobs::run())->everyTenMinutes()->name('agent-jobs')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Agents\Support\AgentMoney::remind())->dailyAt('10:15')->timezone('Asia/Dhaka')->name('agent-money-remind')->withoutOverlapping();
// Batch 14 (M19.03): the buyer hears it a day before goods packed for pickup go back on sale.
Schedule::call(fn () => \App\Modules\Delivery\Support\PickupPlans::remind())->hourly()->name('pickup-reminders')->withoutOverlapping();
// Batch 14 (M18.12, M18.09): commission invoices of last month, a reminder before the last day, and sellers who owe too much.
Schedule::call(fn () => \App\Modules\Commission\Support\CommissionInvoices::run())->dailyAt(\App\Modules\Commission\Support\CommissionSettings::get('job_time'))->timezone('Asia/Dhaka')->name('commission-daily')->withoutOverlapping();
// Batch 15 (M22.04): SMS to buyers about their orders, written down when something happens; none at night.
Schedule::call(fn () => \App\Modules\OrderMessages\Support\OrderSmsSender::run())->everyMinute()->name('order-sms')->withoutOverlapping();
// Batch 17 (M19.04): where parcels are at couriers with a server, and those nobody heard of for too long.
Schedule::call(fn () => \App\Modules\Couriers\Support\Parcels::run())->everyTenMinutes()->name('courier-looks')->withoutOverlapping();
// Batch 21 (M38.01, M38.02): what drivers have to bring today, posted before the day begins; SMS about deposits, off until the business switches them on.
Schedule::call(fn () => \App\Modules\DailyDeposits\Support\DayBook::run())->dailyAt((string) \App\Modules\DailyDeposits\Support\DailySettings::get('job_time'))->timezone('Asia/Dhaka')->name('daily-deposits')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\DailyDeposits\Support\DepositSms::run())->everyMinute()->name('daily-deposit-sms')->withoutOverlapping();
// Batch 25 (M28.02): work of the crop calendar beside the weather, each business at its own hour of the evening, and a storm that comes up; SMS about it, off until the business switches them on; old alerts.
Schedule::call(fn () => \App\Modules\CropAlerts\Support\Alerts::run())->hourlyAt(12)->name('crop-alerts')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\CropAlerts\Support\AlertSms::run())->everyMinute()->name('crop-alert-sms')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\CropAlerts\Support\Alerts::purge())->dailyAt((string) \App\Modules\CropAlerts\Support\AlertSettings::get('job_time'))->timezone('Asia/Dhaka')->name('crop-alerts-purge')->withoutOverlapping();
// M42.02 (batch 26): one line in the morning about the bookings of the day; the class keeps to its hours and tells a day once.
Schedule::call(fn () => \App\Modules\Appointments\Support\VisitNews::run())->hourlyAt(5)->name('salon-day')->withoutOverlapping();
// M42.06 (batch 26): reminders to the customers of a salon by SMS, from 9 AM to 9 PM; at night who was told a year ago goes.
Schedule::call(fn () => \App\Modules\SalonReminders\Support\ReminderSms::run())->everyFiveMinutes()->name('salon-reminders')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\SalonReminders\Support\Reminders::purge())->dailyAt((string) \App\Modules\SalonReminders\Support\ReminderSettings::get('job_time'))->timezone('Asia/Dhaka')->name('salon-reminders-purge')->withoutOverlapping();
// M43.01 (batch 27): at night pictures of clothes that were given back some months ago go.
Schedule::call(fn () => \App\Modules\LaundryOrders\Support\Photos::purge())->dailyAt('03:15')->timezone('Asia/Dhaka')->name('laundry-photos-purge')->withoutOverlapping();
// M43.03 (batch 27): in the morning, how many orders of a laundry are due today and how many are late. M43.04: at night the address goes from old trips.
Schedule::call(fn () => \App\Modules\LaundryWork\Support\DayNews::run())->hourlyAt(7)->name('laundry-day')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\LaundryTrips\Support\Trips::purge())->dailyAt('03:25')->timezone('Asia/Dhaka')->name('laundry-trips-purge')->withoutOverlapping();
// M43.06 (batch 27): "your clothes are ready" by SMS, from 9 AM to 9 PM, off until the laundry switches it on; at night old rows go. M43.05: pictures of claims closed a year ago.
Schedule::call(fn () => \App\Modules\LaundrySms\Support\ReadySms::run())->everyFiveMinutes()->name('laundry-sms')->withoutOverlapping();
// Batch 30 (M49.04): the account of every member who agreed, by SMS once a month, where an association switched it on.
Schedule::call(fn () => \App\Modules\CoopPassbook\Support\Statements::run())->hourly()->name('coop-statements')->withoutOverlapping();
// Batch 31 (M50.05): once a month, only for buildings that switched it on.
Schedule::call(fn () => \App\Modules\FlatNotices\Support\Reminders::run())->hourly()->name('flat-dues')->withoutOverlapping();
// Batch 43 (M73.03): fees owed, by SMS once a month, and receipts of the last evening; only for schools and coaching centres that switched it on.
Schedule::call(fn () => \App\Modules\EduMessages\Support\DuesSms::run())->hourlyAt(6)->name('edu-dues')->withoutOverlapping();
// Batch 44 (M75.04): a tutor's gentle SMS on the fee date, and his own notice in the app that morning.
Schedule::call(fn () => \App\Modules\EduMessages\Support\FeeDaySms::run())->hourlyAt(7)->name('edu-fee-days')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\EduTutor\Support\FeeDayNotice::run())->dailyAt('07:30')->timezone('Asia/Dhaka')->name('tutor-fee-days')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\EduMessages\Support\ReceiptSms::run())->hourlyAt(8)->name('edu-receipts')->withoutOverlapping();
// Batch 44 (M74.03): who was not in a lesson, some minutes after the attendance was saved; only for coaching centres that switched it on.
Schedule::call(fn () => \App\Modules\EduDays\Support\AbsentSms::run())->everyFiveMinutes()->name('edu-absent')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\LaundrySms\Support\Told::purge())->dailyAt('03:30')->timezone('Asia/Dhaka')->name('laundry-sms-purge')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\LaundryClaims\Support\ClaimPhotos::purge())->dailyAt('03:35')->timezone('Asia/Dhaka')->name('laundry-claims-purge')->withoutOverlapping();
// Batch 37 (M62.02, M62.03): a tailor: "your clothes are ready" by SMS (off until the shop switches it on), trials and deliveries of the day in the morning; at night old rows, and measurements nobody needed for so long, go.
Schedule::call(fn () => \App\Modules\TailorSms\Support\ReadySms::run())->everyFiveMinutes()->name('tailor-sms')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\TailorWork\Support\DayNews::run())->hourlyAt(9)->name('tailor-day')->withoutOverlapping();
// M68.01 (batch 40): how many events there are today and in some days, one line in the morning; dates that were only held fall free when their last day is over.
Schedule::call(fn () => \App\Modules\EventBookings\Support\EventNews::run())->hourlyAt(23)->name('event-news')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\GearHires\Support\HireNews::run())->hourlyAt(24)->name('gear-hire-news')->withoutOverlapping(); // batch 41 (M68.05)
Schedule::call(fn () => \App\Modules\EventBookings\Support\Bookings::releaseOver())->dailyAt('00:20')->timezone('Asia/Dhaka')->name('event-holds')->withoutOverlapping();
// M67.03 (batch 40): orders for events that are needed today and tomorrow, one line in the morning.
Schedule::call(fn () => \App\Modules\BakeOrders\Support\OrderNews::run())->hourlyAt(27)->name('bake-order-news')->withoutOverlapping();
// M69.02 (batch 41): how many bookings of a hotel arrive and leave today, one line in the morning.
Schedule::call(fn () => \App\Modules\HotelStays\Support\HotelNews::run())->hourlyAt(21)->name('hotel-day')->withoutOverlapping();
// M69.03 (batch 41): form D of a foreign hotel guest that is not marked as sent, in the app; at night identity papers whose day has come go for good, also while the gate is shut.
Schedule::call(fn () => \App\Modules\HotelGuests\Support\FormNews::run())->hourlyAt(41)->name('hotel-form-d')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\HotelGuests\Support\GuestPapers::purge())->dailyAt('00:35')->timezone('Asia/Dhaka')->name('hotel-guest-papers')->withoutOverlapping();
// M50.06 (batch 51): lines of a gate book older than the days its building keeps them go for good, also while the book is off.
Schedule::call(fn () => \App\Modules\GateBook\Support\Visits::purge())->dailyAt('00:40')->timezone('Asia/Dhaka')->name('gate-visits-purge')->withoutOverlapping();

// M66.04 (batch 40): some days before the last day on which a publisher takes books back, one line in the morning.
Schedule::call(fn () => \App\Modules\BookSeasons\Support\ReturnNews::run())->hourlyAt(26)->name('publisher-return-news')->withoutOverlapping();
// M66.03 (batch 39): orders of schools that are needed soon or late, one line in the morning.
Schedule::call(fn () => \App\Modules\SchoolOrders\Support\SchoolNews::run())->hourlyAt(21)->name('school-order-news')->withoutOverlapping();
// Batch 42 (M71.01): in the morning how many orders for furniture are due today or late (a number only); the hours are in config furniture_orders.news_hours.
Schedule::call(fn () => \App\Modules\FurnitureOrders\Support\DueNews::run())->hourlyAt(31)->name('furniture-order-news')->withoutOverlapping();
// Batch 41 (M70.02): in the morning how many production orders of a factory are past their day (a number only); the hours are in config factory.news_hours.
Schedule::call(fn () => \App\Modules\FactoryOrders\Support\LateNews::run())->hourlyAt(29)->name('factory-late-news')->withoutOverlapping();
// Batch 42 (M70.05): in the morning how many deliveries to buyers are due today or late (a number only); the hours are in config factory_buyers.news_hours.
Schedule::call(fn () => \App\Modules\FactoryBuyers\Support\BuyerNews::run())->hourlyAt(33)->name('factory-buyer-news')->withoutOverlapping();
// Batch 40 (M67.02): in the morning how many goods of a bakery are past their days (a number only); the hours are in config bakery.news_hours.
Schedule::call(fn () => \App\Modules\BakeDays\Support\ShelfNews::run())->hourlyAt(24)->name('bakery-shelf-news')->withoutOverlapping();
// Batch 38 (M64.03): deliveries to sites that are due today or late, one line in the app in the morning.
Schedule::call(fn () => \App\Modules\SiteDeliveries\Support\DeliveryNews::run())->hourlyAt(16)->name('site-delivery-news')->withoutOverlapping();
// Batch 39 (M64.04): prices of companies planned for today are put on the goods; in the morning one line in the app says so.
Schedule::call(fn () => \App\Modules\PriceChanges\Support\ChangeNews::run())->hourlyAt(4)->name('price-changes')->withoutOverlapping();
// Batch 38 (M62.05): a season of a clothes shop begins tomorrow, or has ended: one line in the app.
Schedule::call(fn () => \App\Modules\EidSeasons\Support\SeasonNews::run())->hourlyAt(13)->name('eid-season-news')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\TailorSms\Support\Told::purge())->dailyAt('03:36')->timezone('Asia/Dhaka')->name('tailor-sms-purge')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\TailorMeasures\Support\Measures::purge())->dailyAt('03:38')->timezone('Asia/Dhaka')->name('tailor-measures-purge')->withoutOverlapping();
// Batch 38 (M63.03): repairs: "it is ready" by SMS (off until the shop switches it on), what is due in the morning; at night old rows go and the IMEI of tickets that were closed long ago is cut to its last four.
Schedule::call(fn () => \App\Modules\RepairSms\Support\ReadySms::run())->everyFiveMinutes()->name('repair-sms')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Repairs\Support\DayNews::run())->hourlyAt(11)->name('repair-day')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\RepairSms\Support\Told::purge())->dailyAt('03:41')->timezone('Asia/Dhaka')->name('repair-sms-purge')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Repairs\Support\Tickets::trim())->dailyAt('03:43')->timezone('Asia/Dhaka')->name('repair-imei-trim')->withoutOverlapping();
// Batch 22 (M38.03): the notice of the evening; each business has its own hour.
Schedule::call(fn () => \App\Modules\DailyDeposits\Support\EveningNews::run())->hourly()->name('daily-deposit-evening')->withoutOverlapping();
// Batch 25 (M29.02): news of followed prices, once an evening at the admin's hour.
Schedule::call(fn () => \App\Modules\PriceBoard\Support\WatchNews::hourly())->hourlyAt(5)->name('market-price-news')->withoutOverlapping();
// Batch 26 (M40.03): running buses without a sheet for yesterday, once a day at the business's own hour; in the app only.
Schedule::call(fn () => \App\Modules\CityBus\Support\BusWatch::run())->hourlyAt(20)->name('bus-sheet-missing')->withoutOverlapping();
// Batch 25 (M40.02): fuel of vehicles that is worth comparing once more; each business has its own hour, once a day.
Schedule::call(fn () => \App\Modules\FuelLogs\Support\FuelNews::run())->hourlyAt(12)->name('fuel-news')->withoutOverlapping();
// Batch 26 (M40.04): customers of a charging garage who pay by the month and have no bill yet; the class keeps to the day of each business and tells once a month.
Schedule::call(fn () => \App\Modules\ChargingGarage\Support\ChargingNews::run())->dailyAt((string) \App\Modules\ChargingGarage\Support\ChargingSettings::get('job_time'))->timezone('Asia/Dhaka')->name('charging-unbilled')->withoutOverlapping();
// Batch 24 (M39.01): rented vehicles that go out tomorrow, and those not back in time; in the app only.
Schedule::call(fn () => \App\Modules\Rentals\Support\RentalNews::run())->everyFifteenMinutes()->name('rental-news')->withoutOverlapping();

// M44.06 (batch 28): groups that leave soon, one notice a day for each travel agency; SMS to customers who agreed, 9 AM to 9 PM, off until the agency switches them on; at night old rows go.
Schedule::call(fn () => \App\Modules\TravelReminders\Support\AheadNews::run())->dailyAt((string) \App\Modules\TravelReminders\Support\ReminderSettings::get('notice_time'))->timezone('Asia/Dhaka')->name('travel-ahead')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\TravelReminders\Support\TellSms::run())->everyFiveMinutes()->name('travel-reminders-sms')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\TravelReminders\Support\Told::purge())->dailyAt('03:40')->timezone('Asia/Dhaka')->name('travel-reminders-purge')->withoutOverlapping();
// M48.01 (batch 29): the planned end of a committee is near, one notice in the morning, no names.
Schedule::call(fn () => \App\Modules\Committees\Support\CommitteeEnd::run())->hourlyAt(14)->name('committee-end')->withoutOverlapping();
// M49.06 (batch 31): decisions of meetings whose last day has come, one notice in the morning, only how many.
Schedule::call(fn () => \App\Modules\Meetings\Support\DecisionNews::run())->hourlyAt(19)->name('meeting-decisions')->withoutOverlapping();

// M46.01 (batch 28): jobs of a printing press to hand over today and late ones, one notice in the morning.
Schedule::call(fn () => \App\Modules\PressJobs\Support\PressDay::run())->hourlyAt(9)->name('press-day')->withoutOverlapping();
// M44.03 (batch 27): instalments of travellers that are due today or late, one notice a day for each travel agency.
Schedule::call(fn () => \App\Modules\TravelBookings\Support\DueNews::run())->dailyAt((string) \App\Modules\TravelBookings\Support\BookingSettings::get('notice_time'))->timezone('Asia/Dhaka')->name('travel-instalments')->withoutOverlapping();
// M45.05 (batch 28): bank guarantees of contractors that end soon, and once a month retention and security that should have come back; in the app only.
Schedule::call(fn () => \App\Modules\ConBills\Support\BillNews::run())->dailyAt((string) \App\Modules\ConBills\Support\BillSettings::get('job_time'))->timezone('Asia/Dhaka')->name('contractor-securities')->withoutOverlapping();
// M47.05 (batch 29): domains and hosting of clients that end soon; in the app only, nothing goes to the client.
Schedule::call(fn () => \App\Modules\FreeRenewals\Support\RenewalNews::run())->dailyAt((string) \App\Modules\FreeRenewals\Support\RenewalSettings::get('notice_time'))->timezone('Asia/Dhaka')->name('freelance-renewals')->withoutOverlapping();
// M47.01 (batch 29): a clock of a freelancer that runs longer than 12 hours; the person is asked once, in the app only.
Schedule::call(fn () => \App\Modules\FreeTime\Support\ClockNews::run())->hourlyAt(17)->name('free-clock-forgotten')->withoutOverlapping();
// M47.02 (batch 29): invoices of freelancers that were due the day before; in the app only.
Schedule::call(fn () => \App\Modules\FreeInvoices\Support\InvoiceNews::run())->dailyAt((string) config('hisabdali.freelance.late_time', '09:10'))->timezone('Asia/Dhaka')->name('freelance-late-invoices')->withoutOverlapping();
// Batch 21 (M37.02): NID, licence number and pictures of drivers who left long ago.
Schedule::call(fn () => \App\Modules\Drivers\Support\Drivers::run())->dailyAt((string) \App\Modules\Drivers\Support\Drivers::setting('job_time'))->timezone('Asia/Dhaka')->name('driver-papers-purge')->withoutOverlapping();
// Batch 24 (M39.02): pictures of rented vehicles, some months after they came back.
Schedule::call(fn () => \App\Modules\RentalHandovers\Support\HandoverPhotos::purge())->dailyAt((string) \App\Modules\RentalHandovers\Support\HandoverSettings::get('job_time'))->timezone('Asia/Dhaka')->name('rental-photos-purge')->withoutOverlapping();
// Batch 24 (M38.06): looks of drivers at the own account whose reason is over, after the links of the night; old ones go.
Schedule::call(fn () => \App\Modules\DriverLedger\Support\DriverViews::run())->dailyAt((string) \App\Modules\DriverLedger\Support\LedgerSettings::get('job_time'))->timezone('Asia/Dhaka')->name('driver-views')->withoutOverlapping();
// Batch 24 (M37.06): fines whose last day to pay comes near.
Schedule::call(fn () => \App\Modules\VehicleIncidents\Support\FineNews::run())->dailyAt((string) \App\Modules\VehicleIncidents\Support\IncidentSettings::get('job_time'))->timezone('Asia/Dhaka')->name('vehicle-fines')->withoutOverlapping();
// Batch 23 (M81.14): the fee of providers of services for the month that begins, off until the admin switches it on; the later runs of that night only find what the first one missed.
Schedule::call(fn () => \App\Modules\ServiceBills\Support\MonthlyFees::run())->cron('20 0-4 1 * *')->timezone('Asia/Dhaka')->name('service-month-fees')->withoutOverlapping();
// Batch 48 (M81.16): requests inside an office whose time came without an answer, and one calm line some days before a monthly account is to be paid.
Schedule::call(fn () => \App\Modules\ServiceOffices\Support\OfficeRequests::run())->everyFifteenMinutes()->name('service-office-requests')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\ServiceOffices\Support\OfficeMonthly::remind())->dailyAt((string) \App\Modules\ServiceOffices\Support\OfficeRules::get('remind_time'))->timezone('Asia/Dhaka')->name('service-office-pay-days')->withoutOverlapping();
// Batch 24 (M81.12): ratings of services whose time is over open, and pauses of providers whose day has come end.
Schedule::call(fn () => \App\Modules\ServiceRatings\Support\RatingJob::run())->hourlyAt(7)->name('service-ratings')->withoutOverlapping();
// Batch 25 (M29.01): prices of a service, when the admin has one on (none is built in); names of who told a price are taken off after some months.
Schedule::call(fn () => \App\Modules\MarketPrices\Support\Sources\PriceService::fetch())->dailyAt('18:30')->timezone('Asia/Dhaka')->name('market-prices-service')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Parties\Support\StatementLinks::purge())->dailyAt('04:20')->timezone('Asia/Dhaka')->name('statement-links-purge')->withoutOverlapping(); // batch 50 (M10.05)
Schedule::call(fn () => \App\Modules\MarketPrices\Support\Prices::forgetOld())->dailyAt('04:40')->timezone('Asia/Dhaka')->name('market-prices-forget')->withoutOverlapping();
// Batch 25 (M28.01): the weather: which places are needed, the forecast of those that have none or an old one, and what was told long ago. Asks nobody while the service is off.
Schedule::call(fn () => \App\Modules\Weather\Support\Places::collect())->hourlyAt(3)->name('weather-places')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Weather\Support\Fetching::run())->everyMinute()->name('weather-fetch')->withoutOverlapping(5);
Schedule::call(fn () => \App\Modules\Weather\Support\Fetching::purge())->dailyAt((string) \App\Modules\Weather\Support\WeatherSettings::get('purge_time'))->timezone('Asia/Dhaka')->name('weather-purge')->withoutOverlapping();
// Batch 22 (M81.04, M81.05): bookings of services nobody answered in time or whose time came, and SMS about them (off until the admin switches them on); old pictures.
Schedule::call(fn () => \App\Modules\ServiceBookings\Support\Bookings::run())->everyMinute()->name('service-bookings')->withoutOverlapping();
// Batch 23 (M81.08): questions for another time that got no answer end, and the slot they held is free again.
Schedule::call(fn () => \App\Modules\ServiceChanges\Support\Moves::run())->everyMinute()->name('service-moves')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\ServiceBookings\Support\BookingPhotos::purge())->dailyAt((string) \App\Modules\ServiceBookings\Support\BookingRules::get('purge_time'))->timezone('Asia/Dhaka')->name('service-booking-photos-purge')->withoutOverlapping();
// Batch 24 (M81.13): providers that did not answer a buyer under the warranty in time; old pictures of that and of lists of goods.
Schedule::call(fn () => \App\Modules\ServiceWarranty\Support\Claims::run())->everyFiveMinutes()->name('service-warranty')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\ServiceWarranty\Support\Goods::purge())->dailyAt('04:35')->timezone('Asia/Dhaka')->name('service-warranty-photos-purge')->withoutOverlapping();
// Batch 26 (M13.19): the day somebody chose for zakat has come.
Schedule::call(fn () => \App\Modules\Zakat\Support\Reminders::run())->dailyAt((string) \App\Modules\Zakat\Support\ZakatSettings::get('job_time'))->timezone('Asia/Dhaka')->name('zakat-reminders')->withoutOverlapping();
// Batch 23 (M23.07): budgets of the month that are nearly or fully spent, in case the look after an entry missed one.
// M54.03 (batch 33): the evening before a bazar turn, one notice in the app; looks every half hour of the evening and tells once.
Schedule::call(fn () => \App\Modules\MessMeals\Support\TurnNews::run())->everyThirtyMinutes()->timezone('Asia/Dhaka')->between(...(array) \App\Modules\Mess\Support\MessSettings::get('turn_news'))->name('mess-turn-news')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Budgets\Support\Alerts::run())->dailyAt((string) \App\Modules\Budgets\Support\BudgetSettings::get('job_time'))->timezone('Asia/Dhaka')->name('budget-alerts')->withoutOverlapping();
// Batch 34 (M55.03): time to make the bills of the month, and rent that is late; in the app only, once a month each.
Schedule::call(fn () => \App\Modules\RentBills\Support\BillNotices::run())->dailyAt((string) config('hisabdali.rent.bill_notice_time', '09:05'))->timezone('Asia/Dhaka')->name('rent-bill-notices')->withoutOverlapping();
// Batch 33 (M53.03): budgets of a year of a family that are nearly or fully used, in case the look after an entry missed one.
Schedule::call(fn () => \App\Modules\FamilyYear\Support\YearAlerts::run())->dailyAt((string) config('hisabdali.family.year_job_time', '20:40'))->timezone('Asia/Dhaka')->name('family-year-alerts')->withoutOverlapping();
// Batch 33 (M53.05): on the 1st, in the app only: the summary of last month of a family is ready; once for a month and person.
Schedule::call(fn () => \App\Modules\FamilySummary\Support\SummaryNews::run())->monthlyOn(1, (string) config('hisabdali.family.summary_time', '09:10'))->timezone('Asia/Dhaka')->name('family-summary-news')->withoutOverlapping();
// Batch 34 (M55.02): rent agreements whose term ends and rents that may rise; in the app only, once each.
Schedule::call(fn () => \App\Modules\RentTerms\Support\TermNews::run())->dailyAt((string) config('hisabdali.rent.term_news_time', '09:20'))->timezone('Asia/Dhaka')->name('rent-term-news')->withoutOverlapping();
// Batch 34 (M55.06): days of holding tax and land tax of a landlord, 15 and 3 days before and the day after, each once, in the app only.
Schedule::call(fn () => \App\Modules\RentTaxes\Support\TaxNews::run())->dailyAt((string) config('hisabdali.rent.tax_time', '09:20'))->timezone('Asia/Dhaka')->name('rent-tax-news')->withoutOverlapping();
// Batch 25 (M33.05): a period is over and its depreciation is not written. Only a notice; nobody posts but a person.
Schedule::call(fn () => \App\Modules\Depreciation\Support\PeriodNews::run())->dailyAt((string) \App\Modules\Depreciation\Support\DepreciationSettings::get('news_time'))->timezone('Asia/Dhaka')->name('depreciation-news')->withoutOverlapping();
// Batch 51 (M07.02, NTF-20): the pay day of farm workers, how many are owed; in the app only, once, for farms that set a day.
Schedule::call(fn () => \App\Modules\Labour\Support\PayDay::run())->dailyAt((string) \App\Modules\Labour\Support\LabourSettings::get('pay_day_time'))->timezone('Asia/Dhaka')->name('labour-pay-day')->withoutOverlapping();
// Batch 35 (M57.02): a flock of a poultry farm without a line of today, in the app only, once.
Schedule::call(fn () => \App\Modules\PoultryDaily\Support\EveningNotice::run())->dailyAt((string) \App\Modules\PoultryFlocks\Support\PoultrySettings::get('notice_time'))->timezone('Asia/Dhaka')->name('poultry-evening')->withoutOverlapping();
// Batch 47 (M85.01): the lease of a pond ends within 30 days, in the app only, once for each lease.
Schedule::call(fn () => \App\Modules\FishPonds\Support\LeaseNews::run())->dailyAt((string) \App\Modules\FishPonds\Support\PondSettings::get('news_time'))->timezone('Asia/Dhaka')->name('fish-lease-news')->withoutOverlapping();
// Batch 47 (M85.03): the same for a fish farm, when nothing is written today for a pond with fish.
Schedule::call(fn () => \App\Modules\FishDaily\Support\EveningNotice::run())->dailyAt((string) \App\Modules\FishDaily\Support\FishDailySettings::get('notice_time'))->timezone('Asia/Dhaka')->name('fish-evening')->withoutOverlapping();
// Batch 35 (M58.02): the milk of this morning or evening is not written yet, in the app only, once a day.
Schedule::call(fn () => \App\Modules\DairyMilk\Support\MilkNews::run())->dailyAt((string) \App\Modules\DairyCows\Support\DairySettings::get('news_time'))->timezone('Asia/Dhaka')->name('dairy-milk-news')->withoutOverlapping();
// Batch 51 (M58.05): a round to daily customers that nobody wrote.
Schedule::call(fn () => \App\Modules\MilkRounds\Support\RoundNews::run())->dailyAt((string) \App\Modules\DairyCows\Support\DairySettings::get('round_news_time'))->timezone('Asia/Dhaka')->name('dairy-round-news')->withoutOverlapping();
// Batch 34 (M56.02, M56.04): papers that come to their last day and special days, in the app only, each step once.
Schedule::call(fn () => \App\Modules\MyPapers\Support\PaperNews::run())->dailyAt((string) \App\Modules\MyPapers\Support\Papers::get('job_time'))->timezone('Asia/Dhaka')->name('my-paper-news')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\MyDays\Support\DayNews::run())->dailyAt((string) \App\Modules\MyDays\Support\Days::get('job_time'))->timezone('Asia/Dhaka')->name('my-day-news')->withoutOverlapping();
// Batch 26 (M79.10): the last day to deposit tax kept from salaries.
Schedule::call(fn () => \App\Modules\StaffFunds\Support\TaxNews::run())->dailyAt((string) \App\Modules\StaffFunds\Support\FundSettings::get('news_time'))->timezone('Asia/Dhaka')->name('staff-tax-news')->withoutOverlapping();
// Batch 26 (M79.11): the last day to pay somebody who left comes near or is over.
Schedule::call(fn () => \App\Modules\StaffLeaving\Support\LeavingNews::run())->dailyAt((string) \App\Modules\StaffLeaving\Support\LeavingSettings::get('job_time'))->timezone('Asia/Dhaka')->name('staff-leaving-news')->withoutOverlapping();
// Batch 24 (M36.06): what looks unusual in the books; every ten minutes of the night a piece, each business once and only when something was written since.
Schedule::call(fn () => \App\Modules\BookWarnings\Support\Looks::run())->everyTenMinutes()->timezone('Asia/Dhaka')->between((string) \App\Modules\BookWarnings\Support\WarningSettings::get('job_from'), (string) \App\Modules\BookWarnings\Support\WarningSettings::get('job_until'))->name('book-warnings')->withoutOverlapping();
// Batch 34 (M56.03): a task of the to-do list whose time has come.
Schedule::call(fn () => \App\Modules\MyTasks\Support\Reminders::run())->everyFiveMinutes()->name('my-tasks-reminders')->withoutOverlapping();
// Batch 23 (M81.11): job cards and entries in the books of providers that could not be written at once.
Schedule::call(fn () => \App\Modules\ServiceBooks\Support\JobBooks::run())->everyMinute()->name('service-books')->withoutOverlapping();
// M81.16 (batch 48): yearly contracts: late answers, visits that are due or late, the last days and the end, and what is still to be written in the books.
Schedule::call(fn () => \App\Modules\ServicePlans\Support\Contracts::run())->everyFifteenMinutes()->name('service-contracts')->withoutOverlapping();
// Batch 11 (M32.07): AI credit orders nobody paid.
// Batch 19 (M01.01): old rows about codes by SMS, and the alert of a day that is over.
Schedule::call(fn () => \App\Modules\AccountSecurity\Support\CodeSms::tidy())->hourly()->name('code-sms-tidy')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\AiCredits\Support\AiCreditOrders::cancelStale())->dailyAt('03:05')->timezone('Asia/Dhaka')->name('ai-credit-orders-cancel-stale')->withoutOverlapping();

// M26.09 (batch 16): the security test before real money; exit code 1 while a "must" is not right.
Artisan::command('hisab:payment-check {--lang= : bn or en}', function () {
    if (in_array($this->option('lang'), ['bn', 'en'], true)) {
        app()->setLocale($this->option('lang'));
    }

    $run = \App\Modules\PaymentSecurity\Support\PaymentSecurity::run('command', null);

    foreach (\App\Modules\PaymentSecurity\Support\Report::lines($run) as $line) {
        $this->line($line);
    }

    return $run->passed ? 0 : 1;
})->purpose('Run the security test before taking real money online');

// Batch 35 (M57.03): one notice a day to a farm about vaccines and medicine that are due.
Schedule::call(fn () => \App\Modules\CarePlans\Support\CareNews::run())->dailyAt((string) \App\Modules\CarePlans\Support\CareSettings::get('notice_time'))->timezone('Asia/Dhaka')->name('care-plans')->withoutOverlapping();
// Batch 37 (M61.04): the day before advances against sacks are to be paid back, one notice in the app for all.
Schedule::call(fn () => \App\Modules\SackAdvances\Support\AdvanceNews::run())->dailyAt((string) \App\Modules\SackAdvances\Support\AdvanceSettings::get('notice_time'))->timezone('Asia/Dhaka')->name('sack-advances')->withoutOverlapping();
// Batch 36 (M60.03): purchases that come to their last day to pay a company in so many days, one notice in the app for all.
Schedule::call(fn () => \App\Modules\CompanyDues\Support\CompanyNews::run())->dailyAt((string) \App\Modules\CompanyDues\Support\CompanySettings::get('notice_time'))->timezone('Asia/Dhaka')->name('company-dues')->withoutOverlapping();
// Batch 36 (M60.02, M59.04): collection days of farmers in the morning, and booked animals that are taken tomorrow; one notice each for all.
Schedule::call(fn () => \App\Modules\FarmerCredits\Support\CollectDays::run())->dailyAt((string) \App\Modules\FarmerCredits\Support\FarmerSettings::get('notice_time'))->timezone('Asia/Dhaka')->name('farmer-collect-days')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\BuyerAdvances\Support\BookingNews::run())->dailyAt((string) \App\Modules\FatSales\Support\FatSaleSettings::get('notice_time'))->timezone('Asia/Dhaka')->name('buyer-advances-tomorrow')->withoutOverlapping();
// Batch 37 (M61.03): the last day of a season of a cold storage comes or has gone, and sacks are still there; one notice for all.
Schedule::call(fn () => \App\Modules\ColdLots\Support\SeasonNews::run())->dailyAt((string) \App\Modules\ColdRooms\Support\ColdSettings::get('news_time'))->timezone('Asia/Dhaka')->name('cold-season')->withoutOverlapping();
// Batch 36 (M59.03): a fattening farm that weighed nobody for so many days, in the app only, once after each weighing.
Schedule::call(fn () => \App\Modules\FatWeights\Support\WeighNews::run())->dailyAt((string) \App\Modules\FatCattle\Support\FatSettings::get('news_time'))->timezone('Asia/Dhaka')->name('fat-weigh')->withoutOverlapping();
// Batch 35 (M58.03): days of cows that come (heat, check, stopping the milk, calving), one notice each.
Schedule::call(fn () => \App\Modules\DairyBreeding\Support\BreedingNews::run())->dailyAt(sprintf('%02d:10', (int) \App\Modules\DairyBreeding\Support\BreedingSettings::get('news_hour')))->timezone('Asia/Dhaka')->name('dairy-breeding')->withoutOverlapping();

// M26.02: run the configured backup command once (off until hisabdali.system_health.backup_command is set),
// or record a backup that the hosting made.
Artisan::command('hisab:backup-run', fn () => $this->line(json_encode(\App\Modules\SystemHealth\Support\BackupRuns::runCommand())))->purpose('Run the configured backup command once (off by default)');
Artisan::command('hisab:backup-record {kind} {label} {--status=ok} {--size=} {--checksum=} {--location=} {--started=} {--finished=} {--error=}', function () {
    $run = \App\Modules\SystemHealth\Support\BackupRuns::record(['kind' => $this->argument('kind'), 'backup_label' => $this->argument('label'), 'status' => $this->option('status'), 'size_bytes' => $this->option('size'), 'checksum' => $this->option('checksum'), 'location_label' => $this->option('location'), 'started_at' => $this->option('started'), 'finished_at' => $this->option('finished'), 'error_code' => $this->option('error'), 'source' => 'hosting']);
    $this->line($run->getKey());
})->purpose('Record a backup run reported by the hosting');

// Batch 38 (M63.02): things that are long at a service centre, one notice in the app in the morning.
Schedule::call(fn () => \App\Modules\Warranties\Support\ClaimNews::run())->dailyAt((string) \App\Modules\PhoneGoods\Support\ShopSettings::get('news_time'))->timezone('Asia/Dhaka')->name('warranty-claims')->withoutOverlapping();

// Batch 38 (M63.04): papers of who sold a used phone to a shop, some months after the buying. (M63.05): instalments of customers, how many are due today or late, one notice in the app in the morning.
Schedule::call(fn () => \App\Modules\UsedPhones\Support\SellerPapers::run())->dailyAt((string) \App\Modules\UsedPhones\Support\UsedSettings::get('job_time'))->timezone('Asia/Dhaka')->name('used-phone-papers-purge')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\SalePlans\Support\PlanNews::run())->dailyAt((string) \App\Modules\SalePlans\Support\PlanSettings::get('news_time'))->timezone('Asia/Dhaka')->name('sale-plan-news')->withoutOverlapping();

// Batch 39 (M65.02): an agent wrote entries today and has not matched the day yet: one notice in the app in the evening.
Schedule::call(fn () => \App\Modules\MfsDays\Support\DayNews::run())->dailyAt((string) \App\Modules\MfsFloats\Support\MfsSettings::get('remind_time'))->timezone('Asia/Dhaka')->name('mfs-day-evening')->withoutOverlapping();

// Batch 43 (M73.02, M74.02): the monthly fees of students on the first of the month (or in the next two days when the server slept), where a monthly fee has a sum and the switch is on. Before the SMS on dues.
Schedule::call(fn () => \App\Modules\EduFees\Support\MonthRun::run())->hourlyAt(2)->timezone('Asia/Dhaka')->between('0:00', '6:00')->name('edu-fee-months')->withoutOverlapping();

// Batch 43 (M73.01, M74.02): names of students who left long ago and owe nothing any more are taken off.
Schedule::call(fn () => \App\Modules\EduStudents\Support\Wiping::run())->dailyAt('02:40')->timezone('Asia/Dhaka')->name('edu-names')->withoutOverlapping();

// Batch 43 (M74.01): batches of a coaching centre whose first day has come begin.
Schedule::call(fn () => \App\Modules\EduBatches\Support\Batches::startDue())->dailyAt('00:05')->timezone('Asia/Dhaka')->name('edu-batches-begin')->withoutOverlapping();

// Batch 44 (M76.01): SMS on the evening before a booked visit to a chamber, where that is switched on; names of patients whose last visit is longer ago than the lawyer's opinion allows are taken off.
Schedule::call(fn () => \App\Modules\ChamberSerials\Support\SerialSms::run())->everyFifteenMinutes()->name('chamber-evening-sms')->withoutOverlapping();
// Batch 45 (M77.05): "your papers are ready", some minutes after the last tick, where a diagnostic centre switched it on; names of its patients go with the line below.
Schedule::call(fn () => \App\Modules\DiagReady\Support\PaperSms::run())->everyFiveMinutes()->name('diag-ready-sms')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\ChamberPatients\Support\Patients::wipeOld())->dailyAt('02:45')->timezone('Asia/Dhaka')->name('chamber-names')->withoutOverlapping();

// Batch 45 (M78.03): a vet clinic hears in the morning how many vaccines are due; SMS to the owners before the day where the clinic switched them on; who was told long ago is taken off.
Schedule::call(fn () => \App\Modules\VetVaccines\Support\VaccineNews::run())->dailyAt((string) \App\Modules\VetVaccines\Support\SmsRules::get('notice_time'))->timezone('Asia/Dhaka')->name('vet-vaccine-day')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\VetVaccines\Support\VaccineSms::run())->everyFiveMinutes()->name('vet-vaccine-sms')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\VetVaccines\Support\VaccineSms::purge())->dailyAt('02:50')->timezone('Asia/Dhaka')->name('vet-messages-purge')->withoutOverlapping();

// Batch 47 (M84.05): next services of customers' vehicles: the guesses by km are worked out anew at night, the garage hears in the morning how many are due; SMS ("ready" some minutes after the press, a next service days before) where the garage switched them on; who was told long ago is taken off.
Schedule::call(fn () => \App\Modules\GarageReminders\Support\Reminders::refresh())->dailyAt((string) \App\Modules\GarageReminders\Support\SmsRules::get('refresh_time'))->timezone('Asia/Dhaka')->name('garage-service-guess')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\GarageReminders\Support\ServiceNews::run())->dailyAt((string) \App\Modules\GarageReminders\Support\SmsRules::get('notice_time'))->timezone('Asia/Dhaka')->name('garage-service-day')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\GarageReminders\Support\GarageSms::run())->everyFiveMinutes()->name('garage-sms')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\GarageReminders\Support\GarageSms::purge())->dailyAt('02:55')->timezone('Asia/Dhaka')->name('garage-messages-purge')->withoutOverlapping();

// Batch 49 (M26.06): what is past the keeping period of its class of data: counted every night, deleted only once a super admin has switched that on.
Schedule::call(fn () => \App\Modules\DataRetention\Support\RetentionJob::run())->dailyAt((string) \App\Modules\DataRetention\Support\RetentionSettings::get('job_time'))->timezone('Asia/Dhaka')->name('data-retention')->withoutOverlapping(180);
