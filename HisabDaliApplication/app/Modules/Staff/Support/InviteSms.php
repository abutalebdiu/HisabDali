<?php

namespace App\Modules\Staff\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\Family\Support\Family;
use App\Modules\Notifications\Support\Render;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\Templates\Models\NotificationTemplate;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M02.02 The SMS of an invitation (NTF-02), paid from the SMS the business
 * bought (the owner's rule), never by HisabDali. The invitation stands with
 * or without it: when there is no balance, or the server cannot send, the
 * page shows the text to copy. The text is the template staff.invite of the
 * admin, at most 2 parts (BR-M02.02-03: the business name is shortened); it
 * names the business and the role, never the invited person, and holds no
 * password. Call send() after the invitation is saved, not inside its
 * transaction. Added by hand (batch 49).
 */
final class InviteSms
{
    public const PURPOSE = 'staff_invite';

    public const MAX_SEGMENTS = 2;

    /** What came of it: SENT, FAILED, EMPTY (no balance) or OFF (the server cannot send). */
    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const EMPTY = 'empty';

    public const OFF = 'off';

    /** This number got it often enough: two whole invitations with all their repeats within the days of one. */
    public const OFTEN = 'often';

    /**
     * For the form: can it go now, most parts it may take, what is left, and
     * the text for the first role. For $membership exactly its SMS; without
     * one, $account says that the person may have an account and read another
     * language than whoever invites: then the longer of the two counts.
     *
     * @return array{state: string, segments: int, balance: int, text: string}
     */
    public static function plan(Business $business, ?Membership $membership = null, bool $account = true): array
    {
        $locale = self::locale(null);
        $roles = $membership !== null || Family::on($business) ? collect([null]) : Role::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where(fn ($q) => $q->whereNull('key')->orWhere('key', '!=', Role::OWNER))
                ->orderByDesc('is_system')->orderBy('name_bn')->get();
        $texts = $membership !== null ? [self::of($business, $membership)]
            : collect($account ? [$locale, $locale === 'en' ? 'bn' : 'en'] : [$locale])->flatMap(fn (string $l) => $roles->map(fn (?Role $role) => self::text($business, $role, $l)))->all();
        $segments = max(1, ...array_map(SmsText::segments(...), $texts ?: ['']));
        $balance = SmsWallet::balance($business);

        return ['state' => match (true) {
            ! CodeSms::canSend() => self::OFF,
            $balance < $segments => self::EMPTY,
            default => 'ready',
        }, 'segments' => $segments, 'balance' => $balance, 'text' => $texts[0] ?? ''];
    }

    /** Sends it once; what does not go is written in the SMS log and costs nothing. */
    public static function send(Business $business, Membership $membership, User $by): string
    {
        if (! CodeSms::canSend()) {
            return self::OFF;
        }

        // Taking an invitation back and making it again starts the repeats anew; the number itself is not told without end.
        if (self::told($business, (string) $membership->mobile) >= 2 * (1 + (int) config('hisabdali.staff.max_resends'))) {
            return self::OFTEN;
        }

        return match (BusinessSms::send($business, (string) $membership->mobile, self::of($business, $membership), self::PURPOSE, null, $membership, (string) $by->getKey())->status) {
            SmsMessage::SENT, SmsMessage::DELIVERED, SmsMessage::QUEUED => self::SENT,
            SmsMessage::NO_BALANCE => self::EMPTY,
            default => self::FAILED,
        };
    }

    private static function told(Business $business, string $mobile): int
    {
        return SmsMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('purpose', self::PURPOSE)->where('mobile', BusinessSms::normalizeMobile($mobile))
            ->whereIn('status', [SmsMessage::QUEUED, SmsMessage::SENT, SmsMessage::DELIVERED])->where('created_at', '>', now()->subDays((int) config('hisabdali.staff.invite_days')))->count();
    }

    /** The words for one invitation: also to copy and send by hand. */
    public static function of(Business $business, Membership $membership): string
    {
        return self::text($business, $membership->role()->withoutGlobalScope('business')->first(), self::locale($membership));
    }

    /** The last SMS of this invitation, in the log of the business. */
    public static function last(Membership $membership): ?SmsMessage
    {
        return SmsMessage::query()->withoutGlobalScope('business')->where('business_id', $membership->business_id)->forRef($membership)->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    /** Role name for somebody who reads $locale. */
    public static function role(?Role $role, string $locale): string
    {
        return (string) ($locale === 'en' && $role?->name_en ? $role->name_en : $role?->name_bn);
    }

    private static function text(Business $business, ?Role $role, string $locale): string
    {
        $values = ['app' => __('breaches.app_name', [], $locale), 'role' => self::short(self::role($role, $locale), 30), 'days' => Render::digits((string) config('hisabdali.staff.invite_days'), $locale)];
        $family = Family::on($business);

        for ($room = 30; ; $room -= 2) {
            $text = self::render($values + ['business' => self::short((string) $business->name, $room)], $locale, $family);

            if ($room <= 8 || SmsText::segments($text) <= self::MAX_SEGMENTS) {
                return $text;
            }
        }
    }

    /** @param array<string, string> $values */
    private static function render(array $values, string $locale, bool $family): string
    {
        $body = null;

        if (! $family) {
            try {
                $body = DB::transaction(fn () => NotificationTemplate::render('staff.invite', 'sms', $locale, $values)['body'] ?? null);
            } catch (Throwable) {
                // The words below.
            }
        }

        // Whatever the admin wrote, the person must see who invites.
        return is_string($body) && str_contains($body, $values['business']) ? trim($body) : __($family ? 'staff.sms_family' : 'staff.sms_text', $values, $locale);
    }

    /** The person's own language when there is an account, else the one of whoever invites. */
    private static function locale(?Membership $membership): string
    {
        $locale = $membership?->user_id === null ? app()->getLocale() : User::query()->whereKey($membership->user_id)->value('locale');

        return $locale === 'en' ? 'en' : 'bn';
    }

    private static function short(string $text, int $max): string
    {
        return mb_strlen($text) <= $max ? $text : rtrim(mb_substr($text, 0, $max - 1)).'…';
    }
}
