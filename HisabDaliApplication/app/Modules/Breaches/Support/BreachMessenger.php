<?php

namespace App\Modules\Breaches\Support;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Notice;
use App\Modules\Breaches\Models\BreachIncident;
use App\Modules\SystemHealth\Support\MonitorSettings;
use App\Support\Display;
use Illuminate\Support\Facades\Log;

/**
 * M26.08 Notices to admins (NTF-34) and to people (NTF-33). Added by hand.
 *
 * STAND-IN: there are no admin in-app notices, no push and no
 * notifications table yet (M22). So:
 *  - admin in-app notice: Notice::inApp() to each admin who holds the view
 *    key (written to the log locally, kept in Notice::$sent in tests);
 *  - admin SMS (MSG-M26.08-02): Notice::sms() to every active Super admin
 *    and the on-call admins of M26.03 (monitor.oncall_admin_ids);
 *  - a person's notice: Notice::inApp() with the title and body of
 *    MSG-M26.08-07/-08 (the "pinned" flag comes with M22.02), the push text
 *    MSG-M26.08-09 in self::$push, and the SMS MSG-M26.08-10 through
 *    Notice::sms(). When M22 lands, these methods send template
 *    security.breach_notice in group security instead.
 */
final class BreachMessenger
{
    /** @var list<array{to: string, text: string}> push lines "sent" in this process (tests read them) */
    public static array $push = [];

    public static function appName(): string
    {
        return __('breaches.app_name', [], 'bn');
    }

    public static function supportPhone(): string
    {
        $class = \App\Modules\Help\Support\HelpSettings::class;

        return class_exists($class) ? trim((string) $class::get('support.phone')) : '';
    }

    /** Active admins whose roles hold the logical key. @return list<User> */
    public static function adminsHolding(string $logical): array
    {
        $roles = BreachAccess::roles($logical);

        return PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->with('user')->get()
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [] && $a->user !== null)
            ->map(fn (PlatformAdmin $a) => $a->user)->values()->all();
    }

    /** Every active Super admin and the on-call admins, once each. @return list<User> */
    public static function smsAdmins(): array
    {
        $users = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->with('user')->get()
            ->filter(fn (PlatformAdmin $a) => in_array('super', (array) $a->roles, true) && $a->user !== null)
            ->map(fn (PlatformAdmin $a) => $a->user)->keyBy(fn (User $u) => (string) $u->getKey());

        if (class_exists(MonitorSettings::class)) {
            foreach (User::query()->whereIn('id', MonitorSettings::oncall())->get() as $user) {
                $users->put((string) $user->getKey(), $user);
            }
        }

        return $users->values()->all();
    }

    /** NTF-34 in-app to holders of view (MSG-M26.08-01, -16 or another text). Returns how many. */
    public static function adminsInApp(string $text, string $logical = 'view'): int
    {
        $admins = self::adminsHolding($logical);

        foreach ($admins as $admin) {
            Notice::inApp($admin, $text);
        }

        return count($admins);
    }

    /** MSG-M26.08-02 by SMS to every Super admin and the on-call admins. Returns how many. */
    public static function adminsSms(BreachIncident $incident): int
    {
        $text = __('breaches.msg.sms_admin', [
            'app' => self::appName(),
            'ref' => $incident->ref,
            'severity' => $incident->severity ? __('breaches.options.severity.'.$incident->severity, [], 'bn') : __('breaches.not_set', [], 'bn'),
        ], 'bn');
        $admins = self::smsAdmins();

        foreach ($admins as $admin) {
            Notice::sms($admin->mobile, $text);
        }

        Log::warning('breach.sms_admins', ['ref' => $incident->ref, 'admins' => count($admins)]);

        return count($admins);
    }

    /** The in-app title and body for a person, in their language (MSG-M26.08-07, -08). @return array{0: string, 1: string} */
    public static function personText(BreachIncident $incident, string $locale): array
    {
        $vars = (array) $incident->notice_vars;
        $l = $locale === 'en' ? 'en' : 'bn';

        return [
            __('breaches.msg.notice_in_app_title', [], $l),
            __('breaches.msg.notice_in_app_body', [
                'what_happened' => (string) ($vars['what_happened_'.$l] ?? ''),
                'what_data' => (string) ($vars['what_data_'.$l] ?? ''),
                'what_we_did' => (string) ($vars['what_we_did_'.$l] ?? ''),
                'what_you_can_do' => (string) ($vars['what_you_can_do_'.$l] ?? ''),
                'support_phone' => Display::digits(self::supportPhone()),
            ], $l),
        ];
    }

    public static function pushText(string $locale): string
    {
        return __('breaches.msg.notice_push', ['app' => __('breaches.app_name', [], $locale)], $locale === 'en' ? 'en' : 'bn');
    }

    public static function smsText(string $locale): string
    {
        $l = $locale === 'en' ? 'en' : 'bn';

        return __('breaches.msg.notice_sms', ['app' => __('breaches.app_name', [], $l), 'support_phone' => self::supportPhone()], $l);
    }

    /** In-app (and push) to one person. */
    public static function person(BreachIncident $incident, User $user, array $channels): void
    {
        $locale = in_array($user->locale, ['bn', 'en'], true) ? $user->locale : 'bn';
        [$title, $body] = self::personText($incident, $locale);
        Notice::inApp($user, $title."\n\n".$body);

        if (in_array('push', $channels, true)) {
            self::$push[] = ['to' => (string) $user->getKey(), 'text' => self::pushText($locale)];

            if (app()->environment('local')) {
                Log::info('Breach push stand-in (not sent) to '.$user->getKey().': '.self::pushText($locale));
            }
        }
    }

    public static function sms(?string $mobile, string $locale): void
    {
        Notice::sms($mobile, self::smsText($locale));
    }

    /**
     * SMS segments of a text (UCS-2 for Bangla: 70 one part, 67 per part;
     * GSM-7: 160 / 153), for the preview of workflow step 7.2.
     */
    public static function segments(string $text): int
    {
        $len = mb_strlen($text);
        $unicode = preg_match('/[^\x00-\x7F]/u', $text) === 1;
        [$single, $multi] = $unicode ? [70, 67] : [160, 153];

        return $len <= $single ? 1 : (int) ceil($len / $multi);
    }
}
