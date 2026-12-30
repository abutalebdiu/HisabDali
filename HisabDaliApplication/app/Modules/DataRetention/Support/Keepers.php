<?php

namespace App\Modules\DataRetention\Support;

use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\AdChats\Support\AdChatRules;
use App\Modules\AdWriter\Support\AdWriterSettings;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\AiDrafts\Support\AiDraftSettings;
use App\Modules\AiQuestions\Support\AiQuestionSettings;
use App\Modules\BigListings\Support\BigSettings;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\CropAlerts\Support\AlertSettings;
use App\Modules\CropPhotos\Support\PlantPictures;
use App\Modules\DataRetention\Models\DataClass;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\DriverLedger\Support\LedgerSettings;
use App\Modules\FarmCases\Models\FarmCase;
use App\Modules\FarmCases\Support\CaseSettings;
use App\Modules\FarmKnowledge\Support\KnowledgeSettings;
use App\Modules\Imports\Support\ImportSettings;
use App\Modules\Notifications\Support\NotifySettings;
use App\Modules\QrMessages\Support\QrMessageSettings;
use App\Modules\SalonReminders\Support\ReminderSettings as SalonSettings;
use App\Modules\Sellers\Support\SellerSettings;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ShopChats\Support\ChatSettings;
use App\Modules\SiteMessages\Support\SiteMessages;
use App\Modules\Sync\Support\SyncQueueSettings;
use App\Modules\Sync\Support\SyncSettings;
use App\Modules\SystemHealth\Support\HealthSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M26.06 The register: class of data → table → what happens when its rows
 * are old, and who does it. Tests\KeepersTest proves that every table named
 * in a class has a line here.
 *
 *  - A class with a period (messages, codes, AI texts, sync, exports, logs)
 *    names every table. A new table of such a class without a line is
 *    "unknown": it is never touched and the page says so.
 *  - A class whose rows live as long as their account, business or record,
 *    and the books, have one line for the whole class (WHOLE); only tables
 *    with a job of their own are named. So a table that joins the books is
 *    never touched by itself.
 *
 * To add a table: its name in DataClassSeeder and a line here. If a job of
 * the module deletes by age, that job asks Retention::before() for the day
 * and Holds::free() what stays. Added by hand (batch 49).
 */
final class Keepers
{
    /** class => [kind, reason] for every table of it that has no line of its own. */
    private const WHOLE = [
        'account' => ['record', 'account'],
        'mobile_numbers' => ['record', 'record'],
        'location_gps' => ['record', 'record'],
        'documents' => ['record', 'record'],
        'service_bookings' => ['record', 'record'],
        'public_lists' => ['record', 'public'],
        'financial_records' => ['law', 'books'],
    ];

    /**
     * Least months of a class, a shorter period is refused: jobs that tell once a month look back in the messages, and a phone that was
     * away for up to tombstone_days asks what was deleted meanwhile (it would keep rows that are gone).
     */
    private const LEAST = ['messages' => 2, 'sync_changes' => 3];

    public static function leastMonths(string $class): int
    {
        return self::LEAST[$class] ?? 1;
    }

    /** Does the job of the night delete whole rows of this class? */
    public static function deletesRows(string $class): bool
    {
        return collect(self::lines()[$class] ?? [])->contains(fn (Keeper $k) => $k->kind === 'night' && $k->what === 'delete');
    }

    public static function of(string $class, string $table): Keeper
    {
        if ($line = self::lines()[$class][$table] ?? null) {
            return $line;
        }

        return isset(self::WHOLE[$class]) ? new Keeper(self::WHOLE[$class][0], $class, $table, by: self::WHOLE[$class][1]) : new Keeper('unknown', $class, $table);
    }

    /**
     * Lines of every class as the admin has it now: only tables that are still named in the class. For a class with one line
     * for all, the rest is not repeated table by table (that is what $rest counts).
     *
     * @return list<array{class: DataClass, lines: list<Keeper>, rest: int, whole: ?array{0: string, 1: string}}>
     */
    public static function plan(): array
    {
        $there = array_flip(DB::table('information_schema.tables')->whereRaw('table_schema = current_schema()')->pluck('table_name')->all());
        $out = [];

        foreach (DataClass::query()->orderBy('sort')->orderBy('key')->get() as $class) {
            $lines = [];
            $rest = 0;

            foreach ($class->tableList() as $table) {
                if (! isset($there[$table])) {
                    $lines[] = new Keeper('absent', $class->key, $table);
                } elseif (! isset(self::lines()[$class->key][$table]) && isset(self::WHOLE[$class->key])) {
                    $rest++;
                } else {
                    $lines[] = self::of($class->key, $table);
                }
            }

            $out[] = ['class' => $class, 'lines' => $lines, 'rest' => $rest, 'whole' => self::WHOLE[$class->key] ?? null];
        }

        return $out;
    }

    /** @return array<string, array<string, Keeper>> */
    public static function lines(): array
    {
        static $lines = null;

        if ($lines !== null) {
            return $lines;
        }

        $lines = [];

        foreach ([...self::messages(), ...self::logs(), ...self::ai(), ...self::records()] as $line) {
            $lines[$line->class][$line->table] = $line;
        }

        return $lines;
    }

    // -------------------------------------------------------------- messages

    /** @return list<Keeper> */
    private static function messages(): array
    {
        $c = 'messages';
        $months = fn (callable $get) => fn () => ['months', (int) $get()];
        $told = fn (string $table) => (new Keeper('night', $c, $table, 'created_at'))->of('business_id');

        return [
            (new Keeper('job', $c, 'notifications', 'created_at', 'notifications-purge'))->own(fn () => ['days', (int) NotifySettings::get('retention_days')])->of('business_id', ['user_id']),
            // The SMS itself; what it cost stays in sms_wallet_entries. One that still waits to go is left alone.
            (new Keeper('night', $c, 'sms_messages', 'created_at'))->only(fn (Builder $q) => $q->where('status', '<>', 'queued'))->of('business_id', [], ['mobile' => 'plain']),
            // Who was told what, beside such an SMS.
            $told('mess_messages'), $told('rent_messages'), $told('chamber_messages'), $told('diag_messages'), $told('edu_messages'), $told('flat_messages'), $told('meeting_messages'), $told('coop_statements'), $told('coop_saving_reminders'),
            // A notice of a building goes after its last day; one without a last day stays until somebody takes it down.
            (new Keeper('night', $c, 'flat_notices', "least(until_on, (taken_down_at at time zone 'Asia/Dhaka')::date)", isDate: true))->of('business_id'),

            (new Keeper('job', $c, 'crop_alerts', 'day', 'crop-alerts-purge', true))->own($months(fn () => AlertSettings::get('keep_months')))->of('business_id'),
            new Keeper('with', $c, 'crop_alert_sms', by: 'crop_alerts'),
            new Keeper('record', $c, 'crop_alert_people', by: 'consent'),
            (new Keeper('job', $c, 'salon_reminders', 'day', 'salon-reminders-purge', true))->own($months(fn () => SalonSettings::get('keep_months')))->of('business_id'),
            new Keeper('record', $c, 'salon_reminder_rules', by: 'setting'),

            new Keeper('record', $c, 'area_messages', by: 'nobody'),
            new Keeper('job', $c, 'area_message_people', by: 'area-messages-purge'),
            new Keeper('record', $c, 'area_message_stops', by: 'wish'),

            (new Keeper('job', $c, 'listing_viewings', 'over_at', 'listing-viewings'))->own($months(fn () => BigSettings::get('keep_months')))->of('business_id', ['user_id']),
            (new Keeper('job', $c, 'shop_chats', 'last_at', 'shop-chats-purge'))->own($months(fn () => ChatSettings::get('keep_months')))->of('business_id', ['user_id']),
            new Keeper('with', $c, 'shop_chat_messages', by: 'shop_chats'),
            new Keeper('with', $c, 'shop_chat_photos', by: 'shop_chats'),
            (new Keeper('job', $c, 'ad_chats', 'last_at', 'ad-chats-purge'))->own($months(fn () => AdChatRules::get('chat_months')))->of(null, ['poster_id', 'buyer_id']),
            new Keeper('with', $c, 'ad_chat_messages', by: 'ad_chats'),
            new Keeper('with', $c, 'ad_chat_photos', by: 'ad_chats'),
            new Keeper('with', $c, 'ad_offers', by: 'ad_chats'),
            new Keeper('with', $c, 'ad_chat_reports', by: 'ad_chats'),
            new Keeper('record', $c, 'ad_chat_blocks', by: 'wish'),
            (new Keeper('job', $c, 'ad_calls', 'created_at', 'ad-chats-purge'))->own($months(fn () => AdChatRules::get('chat_months')))->of(null, ['poster_id', 'user_id']),
            (new Keeper('job', $c, 'ad_looks', 'created_at', 'ad-chats-purge'))->own($months(fn () => AdChatRules::get('chat_months')))->of(null, ['user_id']),
            new Keeper('record', $c, 'ad_saves', by: 'wish'),
            // A disagreement about a safe deal belongs to the money of the deal.
            new Keeper('law', $c, 'safe_deal_troubles', by: 'deal'),
            new Keeper('law', $c, 'safe_deal_photos', by: 'deal'),

            (new Keeper('job', $c, 'site_messages', 'closed_at', 'site-messages-purge'))->own($months(fn () => SiteMessages::setting('keep_months')))->of(null, ['user_id']),
            new Keeper('with', $c, 'site_message_notes', by: 'site_messages'),
            (new Keeper('job', $c, 'qr_messages', 'closed_at', 'qr-messages-purge'))->only(fn (Builder $q) => $q->where('state', 'closed'))->own($months(fn () => QrMessageSettings::get('keep_months')))->of('business_id', ['user_id']),
            new Keeper('with', $c, 'qr_message_lines', by: 'qr_messages'),
            new Keeper('with', $c, 'qr_message_reports', by: 'qr_messages'),
            new Keeper('record', $c, 'qr_message_blocks', by: 'wish'),

            (new Keeper('job', $c, 'crop_photos', 'created_at', 'crop-photos-purge'))->own(fn () => ['days', (int) CaseSettings::get('photo_keep_days')])->of('business_id', ['user_id']),
            new Keeper('with', $c, 'crop_photo_files', by: 'crop_photos'),
            // Questions to the farm expert that are over; their pictures go earlier, by the job of the module.
            (new Keeper('night', $c, 'farm_cases', 'closed_at'))->only(fn (Builder $q) => $q->whereIn('state', FarmCase::ENDED))->of('business_id', ['user_id', 'expert_id'])
                ->files(function (array $ids) {
                    $paths = DB::table('farm_case_photos')->whereIn('farm_case_id', $ids)->pluck('path')->all();

                    return fn () => PlantPictures::remove($paths);
                }),
            new Keeper('with', $c, 'farm_case_messages', by: 'farm_cases'),
            new Keeper('with', $c, 'farm_case_entries', by: 'farm_cases'),
            new Keeper('with', $c, 'farm_case_photos', by: 'farm_cases'),
            (new Keeper('job', $c, 'farm_knowledge_reports', 'done_at', 'farm-knowledge'))->only(fn (Builder $q) => $q->where('state', 'done'))->own($months(fn () => KnowledgeSettings::get('report_months')))->of('business_id', ['user_id']),

            (new Keeper('job', $c, 'driver_views', 'closed_at', 'driver-views'))->own($months(fn () => LedgerSettings::get('keep_months')))->of('business_id'),
            (new Keeper('job', $c, 'driver_notes', 'closed_at', 'driver-views'))->only(fn (Builder $q) => $q->where('state', 'closed'))->own($months(fn () => LedgerSettings::get('keep_months')))->of('business_id', ['user_id']),
        ];
    }

    // --------------------------------------------- codes, sync, exports, logs

    /** @return list<Keeper> */
    private static function logs(): array
    {
        return [
            (new Keeper('job', 'otp', 'otp_requests', 'created_at', 'code-sms-tidy'))->own(fn () => ['months', CodeSms::keepMonths()])->of(null, [], ['mobile_hash' => 'hash']),

            // A trigger refuses every change of the audit log, for the app too.
            new Keeper('guarded', 'audit_log', 'audit_logs', 'created_at'),

            (new Keeper('job', 'sync_results', 'sync_receipts', 'created_at', 'sync-purge'))->own(fn () => ['days', (int) SyncQueueSettings::get('receipt_days')])->of('business_id', ['user_id']),
            (new Keeper('job', 'sync_results', 'sync_failures', 'updated_at', 'sync-purge'))->only(fn (Builder $q) => $q->where('status', '<>', 'open'))->own(fn () => ['days', (int) SyncQueueSettings::get('closed_keep_days')])->of('business_id', ['user_id']),
            (new Keeper('job', 'sync_results', 'sync_conflicts', 'updated_at', 'sync-purge'))->only(fn (Builder $q) => $q->where('status', '<>', 'open'))->own(fn () => ['days', (int) SyncQueueSettings::get('closed_keep_days')])->of('business_id', ['user_id']),
            new Keeper('record', 'sync_results', 'sync_device_states', by: 'device'),
            (new Keeper('job', 'sync_changes', 'sync_tombstones', 'deleted_at', 'sync-tombstones-prune'))->own(fn () => ['days', (int) SyncSettings::get('tombstone_days')])->of('business_id'),

            // The file goes some days after it was made; who took it and when stays.
            (new Keeper('job', 'export_files', 'data_exports', by: 'data-exports-purge'))->clears(),

            (new Keeper('job', 'system_logs', 'system_alerts', 'resolved_at', 'system-alerts-purge'))->only(fn (Builder $q) => $q->where('status', 'resolved'))->own(fn () => ['days', (int) HealthSettings::get('alerts_keep_days')]),
        ];
    }

    // -------------------------------------------------------------------- AI

    /** @return list<Keeper> */
    private static function ai(): array
    {
        $c = 'ai_inputs';

        return [
            (new Keeper('job', $c, 'ai_calls', 'created_at', 'ai-log-purge'))->only(fn (Builder $q) => $q->whereNull('text_purged_at')->where(fn ($w) => $w->whereNotNull('masked_input')->orWhereNotNull('masked_output')))
                ->own(fn () => ['days', (int) AiSettings::get('log_days')])->of('business_id', ['user_id'])->clears(),
            new Keeper('record', $c, 'ai_person_usage', by: 'numbers'),
            (new Keeper('job', $c, 'ai_drafts', 'created_at', 'ai-draft-retention'))->only(fn (Builder $q) => $q->whereNull('text_cleared_at')->where('status', '<>', 'drafted'))
                ->own(fn () => ['days', (int) AiDraftSettings::get('log_days')])->of('business_id', ['user_id'])->clears(),
            (new Keeper('job', $c, 'ai_review_items', 'week_start', 'ai-draft-retention', true))->only(fn (Builder $q) => $q->where(fn ($w) => $w->whereNotNull('note')->orWhereNotNull('eval_suggestion')))
                ->own(fn () => ['days', (int) AiDraftSettings::get('log_days')])->of('business_id')->clears(),
            (new Keeper('job', $c, 'ai_questions', 'created_at', 'ai-questions-purge'))->own(fn () => ['days', (int) AiQuestionSettings::get('history_days')])->of('business_id', ['user_id']),
            (new Keeper('job', $c, 'ad_ai_drafts', 'created_at', 'ad-ai-drafts-purge'))->own(fn () => ['days', (int) AdWriterSettings::get('keep_days')])->of('business_id', ['user_id']),
        ];
    }

    // ----------------------------- what lives with its record, but for these

    /** @return list<Keeper> */
    private static function records(): array
    {
        $m = 'mobile_numbers';
        $s = 'service_bookings';

        return [
            // Files of papers somebody threw away. No other job did this before batch 49.
            (new Keeper('night', 'documents', 'documents', 'archived_at'))->only(fn (Builder $q) => $q->where('status', 'archived')->whereNull('purged_at'))->own(fn () => ['days', (int) config('hisabdali.documents.restore_days')])
                ->of('business_id')->clears()->way(fn (CarbonImmutable $before) => DocumentStore::purge($before->min(now()->subDays((int) config('hisabdali.documents.restore_days'))))),
            (new Keeper('job', 'documents', 'seller_papers', 'replaced_at', 'seller-licences'))->only(fn (Builder $q) => $q->where('status', 'replaced')->whereNull('purged_at'))->own(fn () => ['days', (int) SellerSettings::get('paper_keep_days')])->clears(),
            (new Keeper('job', 'documents', 'imports', 'created_at', 'import-files-purge'))->only(fn (Builder $q) => $q->whereNotNull('file_path'))->own(fn () => ['days', (int) ImportSettings::get('file_keep_days')])->of('business_id')->clears(),
            // Pictures of a draft nobody saved; those of a saved one belong to the voucher.
            (new Keeper('job', 'documents', 'ai_draft_photos', by: 'ai-draft-retention'))->clears(),

            (new Keeper('job', 'account', 'ads', 'touched_at', 'ad-drafts-purge'))->only(fn (Builder $q) => $q->where('state', 'draft'))->own(fn () => ['days', (int) AdSettings::get('draft_days')])->of('business_id', ['user_id']),
            (new Keeper('job', 'account', 'user_photos', by: 'profile-photo-cleanup'))->clears(),
            new Keeper('job', 'account', 'party_statement_links', by: 'statement-links-purge'), // batch 50 (M10.05)
            (new Keeper('job', 'account', 'market_prices', by: 'market-prices-forget'))->clears(),

            // Each business has its own number of months for these; the page of the module says it.
            ...array_map(fn (string $table, string $job) => new Keeper('job', $m, $table, by: $job), ...self::pairs([
                'laundry_messages' => 'laundry-sms-purge', 'tailor_messages' => 'tailor-sms-purge', 'repair_messages' => 'repair-sms-purge', 'travel_messages' => 'travel-reminders-purge', 'vet_messages' => 'vet-messages-purge',
                'garage_messages' => 'garage-messages-purge', 'tailor_measures' => 'tailor-measures-purge', 'hotel_guest_papers' => 'hotel-guest-papers', 'used_phone_papers' => 'used-phone-papers-purge',
                'laundry_photos' => 'laundry-photos-purge', 'rental_handover_photos' => 'rental-photos-purge', 'identity_papers' => 'identity-purge', 'gate_visits' => 'gate-visits-purge',
            ])),
            ...array_map(fn (string $table, string $job) => (new Keeper('job', $m, $table, by: $job))->clears(), ...self::pairs([
                'drivers' => 'driver-papers-purge', 'driver_papers' => 'driver-papers-purge', 'identity_checks' => 'identity-purge', 'laundry_trips' => 'laundry-trips-purge', 'laundry_claims' => 'laundry-claims-purge', 'repair_tickets' => 'repair-imei-trim',
            ])),

            new Keeper('job', $s, 'service_booking_photos', by: 'service-booking-photos-purge'),
            (new Keeper('job', $s, 'service_warranty_photos', 'created_at', 'service-warranty-photos-purge'))->own(fn () => ['months', (int) BookingRules::get('photos_months')]),
            (new Keeper('job', $s, 'service_goods_lines', 'created_at', 'service-warranty-photos-purge'))->only(fn (Builder $q) => $q->whereNotNull('photo_path'))->own(fn () => ['months', (int) BookingRules::get('photos_months')])->clears(),
            (new Keeper('job', $s, 'service_provider_papers', by: 'service-provider-checks'))->clears(),
        ];
    }

    /** @param array<string, string> $rows @return array{0: list<string>, 1: list<string>} */
    private static function pairs(array $rows): array
    {
        return [array_keys($rows), array_values($rows)];
    }
}
