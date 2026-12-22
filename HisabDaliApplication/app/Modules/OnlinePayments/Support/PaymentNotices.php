<?php

namespace App\Modules\OnlinePayments\Support;

use App\Models\PlatformAdmin;
use App\Modules\Notifications\Support\Notify;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Support\Access\PlatformRoles;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M18.03 Tells the admins who settle money about a payment they must look at. A notice that fails undoes nothing. Added by hand (batch 15). */
final class PaymentNotices
{
    public static function review(OnlinePayment $payment): void
    {
        try {
            $roles = PlatformRoles::rolesFor('admin.online_payment.settle');
            $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
                ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();
            $texts = [];

            foreach (['bn', 'en'] as $locale) {
                foreach (['title', 'body'] as $part) {
                    $texts[$part][$locale] = (string) __('online_payment.notice.review.'.$part, ['number' => $payment->number], $locale);
                }
            }

            if ($admins !== []) {
                Notify::send(null, $admins, 'payment.for_finance', $texts + ['_dedupe' => 'payment.review:'.$payment->getKey()], route('admin.online_payments.show', $payment->number, absolute: false));
            }
        } catch (Throwable $e) {
            Log::warning('online_payments.notice failed', ['payment' => $payment->number, 'error' => $e->getMessage()]);
        }
    }
}
