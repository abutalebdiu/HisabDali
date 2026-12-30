<?php

namespace App\Modules\Breaches\Support;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Notice;
use App\Modules\Breaches\Models\BreachIncident;
use App\Modules\Notifications\Support\LogPushGateway;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Notifications\Support\Render;
use App\Modules\Sms\Support\SmsText;
use App\Modules\SystemHealth\Support\MonitorSettings;
use Illuminate\Support\Facades\Log;

/**
 * M26.08 Notices to admins (NTF-34) and to people (NTF-33). Added by hand;
 * really sent since batch 49:
 *  - admins in the app: Notice::inApp() to each admin who holds the key, with
 *    a link to the incident; by SMS (MSG-M26.08-02, purpose breach_admin) to
 *    every active Super admin and the on-call admins of M26.03;
 *  - a person: Notice::inApp() with MSG-M26.08-07/-08, pinned until opened,
 *    without any link; the push says "open the app" only (MSG-M26.08-09, a
 *    template of that name). The push service itself is still the log
 *    (Notify::gateway): pushWorks() says so and the page does too;
 *  - the SMS MSG-M26.08-10 (purpose breach) and the guardian's: sms() and
 *    guardianSms() tell whether the gateway took it. HisabDali pays.
 * BreachNotices alone calls the parts for people.
 */
final class BreachMessenger
{
    /** @var list<array{to: string, text: string}> push texts of this process, for tests only */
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

    /** NTF-34 in-app to holders of view (MSG-M26.08-01, -16 or another text), once for the same key. Returns how many. */
    public static function adminsInApp(string $text, string $logical = 'view', ?BreachIncident $incident = null, ?string $dedupe = null): int
    {
        $admins = self::adminsHolding($logical);

        foreach ($admins as $admin) {
            self::admin($admin, $text, $incident, $dedupe);
        }

        return count($admins);
    }

    public static function admin(User $admin, string $text, ?BreachIncident $incident = null, ?string $dedupe = null): void
    {
        Notice::inApp($admin, $text, ['type' => 'security.breach_admin', 'title' => __('breaches.admin_title', [], 'bn'), 'dedupe' => $dedupe,
            'url' => $incident === null ? null : route('admin.breach_incidents.show', $incident, false)]);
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
            Notice::security($admin->mobile, $text, 'breach_admin');
        }

        Log::warning('breach.sms_admins', ['ref' => $incident->ref, 'admins' => count($admins)]);

        return count($admins);
    }

    /** The in-app title and body for a person, in their language (MSG-M26.08-07, -08). @return array{0: string, 1: string} */
    public static function personText(BreachIncident $incident, string $locale): array
    {
        $vars = (array) $incident->notice_vars;
        $l = $locale === 'en' ? 'en' : 'bn';
        $body = __('breaches.msg.notice_in_app_body', [
            'what_happened' => (string) ($vars['what_happened_'.$l] ?? ''),
            'what_data' => (string) ($vars['what_data_'.$l] ?? ''),
            'what_we_did' => (string) ($vars['what_we_did_'.$l] ?? ''),
            'what_you_can_do' => (string) ($vars['what_you_can_do_'.$l] ?? ''),
        ], $l);

        // Without a helpline number (settings of M01.07) there is no "call us".
        $phone = self::supportPhone();

        return [__('breaches.msg.notice_in_app_title', [], $l), $phone === '' ? $body : $body."\n\n".__('breaches.msg.notice_in_app_phone', ['support_phone' => Render::digits($phone, $l)], $l)];
    }

    public static function pushText(string $locale): string
    {
        return __('breaches.msg.notice_push', ['app' => __('breaches.app_name', [], $locale)], $locale === 'en' ? 'en' : 'bn');
    }

    /** False while phones get no push at all (the log stands in, M22.02). */
    public static function pushWorks(): bool
    {
        return ! Notify::gateway() instanceof LogPushGateway;
    }

    public static function smsText(?string $locale): string
    {
        return self::short('notice_sms', $locale);
    }

    /** To the guardian of a minor: that it is about somebody of the family, not who (the number may have changed hands). */
    public static function guardianText(?string $locale = 'bn'): string
    {
        return self::short('notice_sms_guardian', $locale);
    }

    /**
     * In-app (and push) to one person. False: the account is not in use
     * (locked), so nobody would read it there.
     */
    public static function person(BreachIncident $incident, User $user, array $channels, bool $test = false): bool
    {
        if ($user->status !== 'active') {
            return false;
        }

        $locale = in_array($user->locale, ['bn', 'en'], true) ? $user->locale : 'bn';
        [$title, $body] = self::personText($incident, $locale);
        $push = in_array('push', $channels, true);

        // One notice for a person who stands in the list twice (as a user and as an owner).
        $new = Notice::inApp($user, $body, ['type' => 'security.breach_notice', 'title' => ($test ? __('breaches.test_mark', [], $locale).' ' : '').$title,
            'pinned' => true, 'push' => $push, 'dedupe' => $test ? null : $incident->ref]);

        if ($new && $push && app()->runningUnitTests()) {
            self::$push[] = ['to' => (string) $user->getKey(), 'text' => self::pushText($locale)];
        }

        return true;
    }

    /** True when the gateway took it. */
    public static function sms(?string $mobile, ?string $locale, string $purpose = BreachNotices::PURPOSE): bool
    {
        return Notice::securityNow($mobile, self::smsText($locale), $purpose);
    }

    public static function guardianSms(string $mobile): bool
    {
        return Notice::securityNow($mobile, self::guardianText(), BreachNotices::PURPOSE);
    }

    /** SMS segments of a text (M22.03 counts them). */
    public static function segments(string $text): int
    {
        return SmsText::segments($text);
    }

    private static function short(string $key, ?string $locale): string
    {
        $l = $locale === 'en' ? 'en' : 'bn';
        $phone = self::supportPhone();

        return __('breaches.msg.'.$key.($phone === '' ? '_no_phone' : ''), ['app' => __('breaches.app_name', [], $l), 'support_phone' => $phone], $l);
    }
}
