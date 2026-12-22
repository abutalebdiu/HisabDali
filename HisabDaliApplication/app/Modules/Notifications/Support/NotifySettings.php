<?php

namespace App\Modules\Notifications\Support;

/**
 * M22.02 / M22.03 settings from config('hisabdali.notifications.*'), with the
 * defaults below used until that block is added to config/hisabdali.php
 * (batch 7 report, CONFIG). Added by hand.
 *
 *     NotifySettings::get('daily_push_limit')     // 10
 *     NotifySettings::type('stock.shortage')      // ['ntf' => 'NTF-15', 'group' => 'stock', ...]
 *
 * "types" is the R1 stand-in for the NTF catalogue of the module manifests
 * (BR-M22.02-01, SRS Part 6a §7.4): per type (= template key of the in-app
 * text) its NTF ID, group, audience permission (null = the owner only),
 * module key (must be on for the business), urgent (BR-NTF-03), whether it
 * may push, and the push template key. A type not listed uses default_type.
 */
final class NotifySettings
{
    public const DEFAULTS = [
        // BR-M22.02-04 [PROPOSED, OI-68]: non-urgent pushes raised in this window wait until its end (Dhaka time).
        'timezone' => 'Asia/Dhaka',
        'quiet_hours' => ['start' => '22:00', 'end' => '07:00'],
        // BR-M22.02-05: non-urgent pushes per user per Dhaka day; then in-app only and one summary push.
        'daily_push_limit' => 10,
        'summary_delay_minutes' => 30,
        // FR-M22.02-05 step 5 [PROPOSED]: time-to-live of a push, and retries after 1, 5 and 15 minutes.
        'push_ttl_hours' => 24,
        'push_retry_minutes' => [1, 5, 15],
        // M22.03 field table: push text ≤ 120 characters after rendering; in-app ≤ 500 (2,000 for the breach notices).
        'push_max_chars' => 120,
        'in_app_max_chars' => 500,
        'in_app_long_types' => ['security.breach_notice', 'security.breach_owner_parties'],
        'title_max_chars' => 120,
        // BR-M22.02-06 / M22.03: variables a push (lock-screen) text may use. Stand-in for the per-variable
        // lock_safe flag of notification_templates.variables, which the Templates module does not keep yet.
        'lock_safe_vars' => ['app', 'n', 'count', 'days'],
        // "log" = the stand-in until FCM exists (writes one log line per device, sends nothing).
        'push_driver' => 'log',
        // Fan-out in chunks of this many users (edge case "very large values").
        'fanout_chunk' => 100,
        // FR-M22.02-13: kept 1 year (retention.notifications_days, M26.06).
        'retention_days' => 365,
        // Inbox page, bell and the JSON twin of GET /me/notifications.
        'per_page' => 30,
        'bell_items' => 5,
        'api_limit' => 30,
        'api_max_limit' => 100,
        // M22.03: groups on the preferences page; these cannot be switched off (FR-M22.03-08).
        'groups' => ['reminders', 'stock', 'team', 'system', 'security'],
        'locked_groups' => ['security'],
        'default_type' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
        'types' => [
            // NTF-03 security alert (password, number change, deletion …): urgent, to the named person.
            'security.notice' => ['ntf' => 'NTF-03', 'group' => 'security', 'permission' => null, 'module' => 'core.notification', 'urgent' => true, 'push' => true, 'push_template' => null],
            // NTF-05 removed from a business: to the removed person, stored with business_id NULL (FR-NTF-09).
            'team.removed' => ['ntf' => 'NTF-05', 'group' => 'team', 'permission' => null, 'module' => 'core.business', 'urgent' => true, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'staff.invite' => ['ntf' => 'NTF-04', 'group' => 'team', 'permission' => null, 'module' => 'core.business', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // NTF-11 business suspended or restored: owner and active members, urgent.
            'business.suspended' => ['ntf' => 'NTF-11', 'group' => 'system', 'permission' => 'core.business.profile.view', 'module' => 'core.business', 'urgent' => true, 'push' => true, 'push_template' => null],
            // NTF-14 task reminder (M41.03): in-app per occurrence, push per business and day.
            'reminder.task_due' => ['ntf' => 'NTF-14', 'group' => 'reminders', 'permission' => 'core.operation.reminder.view', 'module' => 'core.operation', 'urgent' => false, 'push' => true, 'push_template' => 'reminder.task_push'],
            // NTF-14 as one count per business and day (what the M41.03 ReminderJob stand-in knows today); push the same count.
            'reminder.tasks_today' => ['ntf' => 'NTF-14', 'group' => 'reminders', 'permission' => 'core.operation.reminder.view', 'module' => 'core.operation', 'urgent' => false, 'push' => true, 'push_template' => 'reminder.task_push'],
            // NTF-15 / NTF-21 / NTF-22: holders of core.inventory.movement.create in the SRS; that key does not exist yet,
            // core.inventory.stock.adjust is the nearest (batch 7 report).
            'stock.shortage' => ['ntf' => 'NTF-15', 'group' => 'stock', 'permission' => 'core.inventory.stock.adjust', 'module' => 'core.inventory', 'urgent' => false, 'push' => true, 'push_template' => 'stock.news_push'],
            'stock.lot_expiring' => ['ntf' => 'NTF-21', 'group' => 'stock', 'permission' => 'core.inventory.stock.adjust', 'module' => 'core.inventory', 'urgent' => false, 'push' => true, 'push_template' => 'stock.news_push'],
            'stock.lot_expired' => ['ntf' => 'NTF-21', 'group' => 'stock', 'permission' => 'core.inventory.stock.adjust', 'module' => 'core.inventory', 'urgent' => false, 'push' => true, 'push_template' => 'stock.news_push'],
            'stock.low' => ['ntf' => 'NTF-22', 'group' => 'stock', 'permission' => 'core.inventory.stock.adjust', 'module' => 'core.inventory', 'urgent' => false, 'push' => true, 'push_template' => 'stock.news_push'],
            // NTF-18 payment due: loan or দাদন instalment to pay (holders of core.ledger.loan.create).
            'reminder.payment_due' => ['ntf' => 'NTF-18', 'group' => 'reminders', 'permission' => 'core.ledger.loan.create', 'module' => 'core.ledger', 'urgent' => false, 'push' => true, 'push_template' => 'reminder.payment_push'],
            // NTF-18-like for a recurring bill (M13.16): holders of core.ledger.bill.view.
            'recurring_bills.due_soon' => ['ntf' => 'NTF-18', 'group' => 'reminders', 'permission' => 'core.ledger.bill.view', 'module' => 'core.ledger', 'urgent' => false, 'push' => true, 'push_template' => 'reminder.payment_push'],
            // NTF-25-like: dues SMS that could not go (Parties M10.05, BR-M10.05-01), to holders of the dues SMS key.
            'party.dues_not_sent' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'core.party.reminder.create', 'module' => 'core.party', 'urgent' => false, 'push' => true, 'push_template' => null],
            // M13.17 petty cash below its alert (BR-M13.17-03): the keeper and the owner, named by the caller.
            'petty_cash.low' => ['ntf' => null, 'group' => 'system', 'permission' => 'core.ledger.petty.view', 'module' => 'core.ledger', 'urgent' => false, 'push' => true, 'push_template' => null],
            // M22.07 SMS balance (MSG-M22.07-01, -02): the owner.
            'sms.balance_low' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            'sms.balance_empty' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            // M32 billing (Templates seed: billing.trial_ending in-app and push).
            'billing.trial_ending' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => 'billing.trial_ending'],
            'billing.payment_received' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 10: M14.05 a drawer short or over by more than the tolerance; M14.06 an offline bill sold more than the stock.
            'pos.shift_difference' => ['ntf' => 'NTF-38', 'group' => 'system', 'permission' => 'commerce.pos.shift.reopen', 'module' => 'commerce.pos', 'urgent' => false, 'push' => true, 'push_template' => null],
            'pos.stock_conflict' => ['ntf' => 'NTF-39', 'group' => 'stock', 'permission' => 'commerce.pos.stock_conflict.view', 'module' => 'commerce.pos', 'urgent' => false, 'push' => true, 'push_template' => null],
            // M15.01, M15.02 seller verification and licences (batch 10). Decisions always arrive; permission null = owner only.
            'seller.decision' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            'seller.licence_decision' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            'seller.licence_expiring' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.seller.licence.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            'seller.licence_expired' => ['ntf' => null, 'group' => 'reminders', 'permission' => 'commerce.seller.licence.view', 'module' => 'commerce.seller', 'urgent' => false, 'push' => true, 'push_template' => null],
            // M32.03 fee invoices, M32.01 plan prices (batch 10): the owner.
            'billing.invoice_issued' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => null],
            'billing.invoice_paid' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => null],
            'billing.payment_rejected' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => null],
            'billing.price_changed' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 11: the extra time, the limit, and a free plan after the trial (M32.06, M32.12).
            'billing.trial_free' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => false, 'push_template' => null],
            'billing.grace' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => null],
            'billing.limited' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.billing', 'urgent' => false, 'push' => true, 'push_template' => null],
            // Batch 11: paper expiry (M34.02), online stock (M09.05), AI credit (M32.07).
            'document.expiring' => ['ntf' => null, 'group' => 'reminders', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            'document.expired' => ['ntf' => null, 'group' => 'reminders', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            // M09.05 (batch 11): the online quantity shrank because the store fell; goods kept for an order are short.
            'online_stock.cut' => ['ntf' => null, 'group' => 'stock', 'permission' => 'core.inventory.online.update', 'module' => 'core.inventory', 'urgent' => false, 'push' => true, 'push_template' => 'stock.news_push'],
            'online_stock.reserved_short' => ['ntf' => null, 'group' => 'stock', 'permission' => 'core.inventory.online.update', 'module' => 'core.inventory', 'urgent' => false, 'push' => true, 'push_template' => 'stock.news_push'],
            'ai.credit_low' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            'ai.credit_added' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            'ai.credit_payment_problem' => ['ntf' => null, 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            // NTF-28 feedback answered, NTF-32 data export ready: to the named person.
            'feedback.replied' => ['ntf' => 'NTF-28', 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'sync.conflict_waiting' => ['ntf' => 'NTF-16', 'group' => 'system', 'permission' => null, 'module' => 'core.business', 'urgent' => false, 'push' => true, 'push_template' => null],
            'party.link_request' => ['ntf' => 'NTF-23', 'group' => 'team', 'permission' => null, 'module' => 'core.party', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            'party.link_accepted' => ['ntf' => 'NTF-23', 'group' => 'team', 'permission' => 'core.party.party.link', 'module' => 'core.party', 'urgent' => false, 'push' => true, 'push_template' => null],
            'ai.limit_warning' => ['ntf' => 'NTF-36', 'group' => 'system', 'permission' => 'ai.assistant.usage.view_members', 'module' => 'ai.assistant', 'urgent' => false, 'push' => true, 'push_template' => null],
            'privacy.export_ready' => ['ntf' => 'NTF-32', 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
            // FR-M22.03-05: test sends from the template page are stored with ntf_id TEST.
            'test' => ['ntf' => 'TEST', 'group' => 'system', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null, 'allow_non_member' => true],
        ],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.notifications.'.$key, data_get(self::DEFAULTS, $key));
    }

    /**
     * The catalogue entry of a type, filled from default_type.
     *
     * @return array{ntf: ?string, group: string, permission: ?string, module: string, urgent: bool, push: bool, push_template: ?string, allow_non_member: bool}
     */
    public static function type(string $type): array
    {
        // A type set in config is added to (or replaces one of) the catalogue above.
        $types = array_replace(self::DEFAULTS['types'], (array) config('hisabdali.notifications.types', []));
        $entry = is_array($types[$type] ?? null) ? $types[$type] : [];
        $entry += (array) self::get('default_type') + ['allow_non_member' => false];

        if (! in_array($entry['group'], self::groups(), true)) {
            $entry['group'] = 'system';
        }

        $entry['urgent'] = (bool) $entry['urgent'];
        $entry['push'] = (bool) $entry['push'];
        $entry['allow_non_member'] = (bool) $entry['allow_non_member'];

        return $entry;
    }

    /** @return list<string> */
    public static function groups(): array
    {
        return array_values((array) self::get('groups'));
    }

    /** Groups a person may switch (every group but the locked ones). @return list<string> */
    public static function switchableGroups(): array
    {
        return array_values(array_diff(self::groups(), (array) self::get('locked_groups')));
    }
}
