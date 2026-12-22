<?php

namespace App\Modules\Complaints\Support;

use App\Models\PlatformAdmin;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Models\ComplaintMessage;
use App\Modules\Notifications\Support\Notify;
use App\Modules\SellerOrders\Support\OrderNotices;
use App\Support\Access\PlatformRoles;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M20.01 Who hears of a complaint: the seller's people who see orders
 * (complaint.for_seller), the one who complained when they have an account
 * (complaint.for_buyer), and HisabDali's admins (complaint.for_support; the
 * one who took it alone). What was written is never in the notice. A notice
 * that fails never undoes anything. Added by hand (batch 15).
 */
final class ComplaintNotices
{
    public static function opened(Complaint $complaint): void
    {
        $complaint->waits_on === Complaint::SELLER ? self::seller($complaint, 'opened') : self::support($complaint, 'opened');
    }

    /** The one who must answer now, and the buyer whenever somebody else wrote. */
    public static function wrote(Complaint $complaint, ComplaintMessage $message): void
    {
        $subject = (string) $message->message_no;

        match ($complaint->waits_on) {
            Complaint::SELLER => self::seller($complaint, 'wrote', $subject),
            Complaint::SUPPORT => self::support($complaint, 'wrote', $subject),
            default => null,
        };

        if ($message->side !== Complaint::BUYER) {
            self::buyer($complaint, $complaint->waits_on === Complaint::BUYER ? 'asked' : 'wrote', $subject);
        }
    }

    /** Settled or decided: whoever did not do it hears it. */
    public static function over(Complaint $complaint): void
    {
        $subject = $complaint->state.$complaint->reopened;

        if ($complaint->business_id !== null) {
            self::seller($complaint, $complaint->state, $subject);
        }

        if ($complaint->closed_by !== Complaint::BUYER) {
            self::buyer($complaint, $complaint->closed_by === Complaint::SYSTEM ? 'fell_silent' : 'decided', $subject);
        }
    }

    public static function support(Complaint $complaint, string $key, string $subject = ''): void
    {
        $admins = $complaint->taken_by !== null && $key !== 'late' ? [(string) $complaint->taken_by] : self::admins();
        self::send($complaint, null, $admins, 'complaint.for_support', 'support.'.$key, $subject, route('admin.complaints.show', $complaint->number, absolute: false));
    }

    private static function seller(Complaint $complaint, string $key, string $subject = ''): void
    {
        self::send($complaint, $complaint->business()->first(), null, 'complaint.for_seller', 'seller.'.$key, $subject, route('panel.complaints.show', $complaint->number, absolute: false));
    }

    private static function buyer(Complaint $complaint, string $key, string $subject): void
    {
        if ($complaint->user_id !== null) {
            self::send($complaint, null, [(string) $complaint->user_id], 'complaint.for_buyer', 'buyer.'.$key, $subject, route('complaints.show', $complaint->number, absolute: false));
        }

        // M22.04: by SMS where it is on; for a visitor the only way to hear it.
        if (($order = $complaint->order()->first()) !== null) {
            OrderNotices::sms($order, 'complaint_answered', $complaint->getKey().$subject);
        }
    }

    /** Everybody who may answer complaints. @return list<string> */
    private static function admins(): array
    {
        $roles = PlatformRoles::rolesFor('admin.complaint.answer');

        return PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();
    }

    /** @param list<string>|null $userIds */
    private static function send(Complaint $complaint, ?\App\Models\Business $business, ?array $userIds, string $type, string $key, string $subject, string $url): void
    {
        if ($business === null && ($userIds === null || $userIds === [])) {
            return;
        }

        $texts = [];
        foreach (['bn', 'en'] as $locale) {
            $fill = ['number' => $complaint->number, 'kind' => $complaint->kindLabel($locale)];
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('complaint.notice.'.$key.'.'.$part, $fill, $locale), '{}', '()');
            }
        }

        try {
            Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr($complaint->getKey().':'.$key.':'.$subject, 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('complaints.notice failed', ['type' => $type, 'complaint' => $complaint->number, 'error' => $e->getMessage()]);
        }
    }
}
