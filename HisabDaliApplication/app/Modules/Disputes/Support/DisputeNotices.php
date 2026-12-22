<?php

namespace App\Modules\Disputes\Support;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Modules\Disputes\Models\Dispute;
use App\Modules\Disputes\Models\DisputeMessage;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Modules\SellerOrders\Support\OrderNotices;
use App\Support\Access\PlatformRoles;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M20.02 Who hears of a dispute: the seller's people who see orders
 * (dispute.for_seller), the buyer in the app when they have an account and
 * by SMS where it is on (dispute.for_buyer), and HisabDali's admins who may
 * decide one (dispute.for_support). What was written is never in it. A
 * notice that fails never undoes anything. Added by hand (batch 16).
 */
final class DisputeNotices
{
    public static function opened(Dispute $dispute): void
    {
        self::seller($dispute, 'opened');

        if ($dispute->opened_side === 'support') {
            self::buyer($dispute, 'opened');
        }
    }

    /** Somebody wrote: the other side reads it, and HisabDali when it has to decide. */
    public static function wrote(Dispute $dispute, DisputeMessage $message, bool $answered = false): void
    {
        $subject = (string) $message->message_no;

        if ($message->side !== 'seller') {
            self::seller($dispute, 'wrote', $subject);
        }

        if ($message->side !== 'buyer') {
            self::buyer($dispute, 'wrote', $subject);
        }

        if ($answered) {
            self::support($dispute, 'answered');
        }
    }

    public static function decided(Dispute $dispute, bool $second): void
    {
        $subject = $second ? '2' : '1';
        self::seller($dispute, 'decided', $subject);
        self::buyer($dispute, 'decided', $subject);
    }

    public static function appealed(Dispute $dispute): void
    {
        self::support($dispute, 'appealed');
        $dispute->appeal_side === 'buyer' ? self::seller($dispute, 'appealed') : self::buyer($dispute, 'appealed');
    }

    /** The seller has to give the money back by a day. */
    public static function mustPay(Dispute $dispute, string $subject = ''): void
    {
        self::seller($dispute, 'must_pay', $subject);
        self::buyer($dispute, 'must_pay', $subject);
    }

    public static function unpaid(Dispute $dispute): void
    {
        $subject = (string) $dispute->late_at?->timestamp;
        self::seller($dispute, 'unpaid', $subject);
        self::support($dispute, 'unpaid', $subject);
    }

    public static function paid(Dispute $dispute): void
    {
        self::buyer($dispute, 'paid', (string) $dispute->paid_at?->timestamp);
    }

    public static function notCome(Dispute $dispute): void
    {
        $subject = (string) $dispute->not_come_at?->timestamp;
        self::support($dispute, 'not_come', $subject);
        self::seller($dispute, 'not_come', $subject);
    }

    /** Over; whoever did it knows. */
    public static function over(Dispute $dispute): void
    {
        self::seller($dispute, 'over');

        if (! in_array($dispute->closed_how, ['buyer', 'withdrawn'], true)) {
            self::buyer($dispute, 'over');
        }
    }

    public static function support(Dispute $dispute, string $key, string $subject = ''): void
    {
        self::send($dispute, null, self::admins(), 'dispute.for_support', 'support.'.$key, $subject, route('admin.disputes.show', $dispute->number, absolute: false));
    }

    private static function seller(Dispute $dispute, string $key, string $subject = ''): void
    {
        self::send($dispute, $dispute->business()->first(), null, 'dispute.for_seller', 'seller.'.$key, $subject, route('panel.disputes.show', $dispute->number, absolute: false));
    }

    private static function buyer(Dispute $dispute, string $key, string $subject = ''): void
    {
        if ($dispute->user_id !== null) {
            self::send($dispute, null, [(string) $dispute->user_id], 'dispute.for_buyer', 'buyer.'.$key, $subject, route('disputes.show', $dispute->number, absolute: false));
        }

        // M22.04: by SMS where it is on; for a visitor the only way to hear it. The seller's lines while they talk are not worth one.
        if ($key !== 'wrote' && ($order = $dispute->order()->first()) !== null) {
            OrderNotices::sms($order, 'dispute_news', $dispute->getKey().$key.$subject);
        }
    }

    /** Everybody who may decide, about goods or money. @return list<string> */
    private static function admins(): array
    {
        $roles = [...PlatformRoles::rolesFor('admin.dispute.decide'), ...PlatformRoles::rolesFor('admin.dispute.money')];

        return PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();
    }

    /** @param list<string>|null $userIds */
    private static function send(Dispute $dispute, ?Business $business, ?array $userIds, string $type, string $key, string $subject, string $url): void
    {
        if ($business === null && ($userIds === null || $userIds === [])) {
            return;
        }

        try {
            $texts = [];

            foreach (['bn', 'en'] as $locale) {
                $fill = self::fill($dispute, $locale);

                foreach (['title', 'body'] as $part) {
                    $texts[$part][$locale] = strtr((string) __('dispute.notice.'.$key.'.'.$part, $fill, $locale), '{}', '()');
                }
            }

            Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr($dispute->getKey().':'.$key.':'.$subject, 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('disputes.notice failed', ['type' => $type, 'dispute' => $dispute->number, 'error' => $e->getMessage()]);
        }
    }

    /** The places of the words, in the reader's own language and digits. @return array<string, string> */
    private static function fill(Dispute $dispute, string $locale): array
    {
        $was = app()->getLocale();
        app()->setLocale($locale);

        try {
            $day = fn (?Carbon $at) => $at === null ? '' : Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'));

            return [
                'number' => $dispute->number, 'wants' => $dispute->wantsLabel($locale), 'decision' => $dispute->decisionLabel($locale), 'amount' => Money::show((int) $dispute->given_paisa),
                'answer_by' => $day($dispute->answer_by), 'pay_by' => $day($dispute->pay_by), 'appeal_by' => $day($dispute->appeal_by), 'end' => (string) __('dispute.ends.'.($dispute->closed_how ?? 'settled')),
            ];
        } finally {
            app()->setLocale($was);
        }
    }
}
