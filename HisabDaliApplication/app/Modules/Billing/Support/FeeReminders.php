<?php

namespace App\Modules\Billing\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Billing\Models\BillingReminder;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Models\PlatformInvoice;
use App\Modules\Billing\Models\PlatformInvoiceLine;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Notifications\Support\Render;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsGateways;
use App\Modules\Sms\Support\SmsSettings;
use App\Modules\Sms\Support\SmsText;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M32.12 The owner hears of the end of the trial 7, 3 and 1 days before, and
 * what happens then; M32.06 of the extra time and of the limit; M32.11 of a
 * new price before it counts. Added by hand.
 *
 *  - run(): once a day at 09:10, after the status and invoice jobs of the
 *    night. Nothing while the fee system is off;
 *  - every message goes in the app and by push (Notify). Those about the
 *    trial, the extra time and the limit also go by SMS, sent and paid by
 *    HisabDali itself: the business's own SMS balance is never touched;
 *  - each step once per end date (billing_reminders). A day the job did not
 *    run is made up for with the step that is due now, never with several;
 *  - a business whose payment waits to be checked is left in peace, and one
 *    whose plan costs nothing gets one notice in the app, no SMS.
 *
 * One owner that fails (a wrong number, a gateway error) is logged and the
 * others go on. The SMS text and the number are not kept.
 */
final class FeeReminders
{
    /** @return array{sent: int, sms: int, failed: int} */
    public static function run(?CarbonInterface $day = null): array
    {
        $done = ['sent' => 0, 'sms' => 0, 'failed' => 0];

        if (! FeeSettings::enabled()) {
            return $done;
        }

        Prices::flush();
        $today = $day === null ? BillingSettings::today() : CarbonImmutable::parse($day->toDateString(), 'Asia/Dhaka')->startOfDay();

        BusinessSubscription::query()->with('business.owner')
            ->whereIn('status', [BusinessSubscription::TRIAL, BusinessSubscription::ACTIVE, BusinessSubscription::GRACE, BusinessSubscription::LIMITED])
            ->whereHas('business', fn ($q) => $q->where('status', '!=', 'closed'))
            ->lazyById(200)
            ->each(function (BusinessSubscription $row) use ($today, &$done) {
                try {
                    $message = $row->business?->owner ? self::due($row, $today) : null;

                    if ($message !== null) {
                        self::send($row->business, $row->business->owner, $message, $done);
                    }
                } catch (Throwable $e) {
                    $done['failed']++;
                    Log::warning('billing.reminder_failed', ['business_id' => (string) $row->business_id, 'error' => $e->getMessage()]);
                }
            });

        return $done;
    }

    /**
     * What this owner should hear today about this business, sent before or not.
     *
     * @return array{kind: string, date: string, step: int, type: string, text: string, sms: bool, data: array<string, mixed>}|null
     */
    public static function due(BusinessSubscription $row, CarbonImmutable $today): ?array
    {
        return match ($row->status) {
            BusinessSubscription::TRIAL => self::trial($row, $today),
            BusinessSubscription::GRACE => self::grace($row, $today),
            BusinessSubscription::LIMITED => self::limited($row),
            BusinessSubscription::ACTIVE => self::newPrice($row, $today),
            default => null,
        };
    }

    private static function trial(BusinessSubscription $row, CarbonImmutable $today): ?array
    {
        if ($row->trial_ends_on === null) {
            return null;
        }

        $left = self::daysTo($today, $row->trial_ends_on->toDateString());
        $steps = (array) FeeSettings::get('trial_remind_days');
        $step = PriceRuleMath::dueStep($left, $steps);
        $plan = Plans::billed($row->business, $row);

        if ($step === null || $plan === null || PlatformInvoices::openFor($row->business)?->pendingPayment()) {
            return null;
        }

        $data = ['business' => (string) $row->business->name, 'date' => $row->trial_ends_on, 'days' => $left];
        $start = PlatformInvoices::nextStart($row, $today);

        if (Prices::isFree($row->business, $plan, $start)) {
            return $step !== max($steps) ? null
                : self::message(BillingReminder::TRIAL, $row->trial_ends_on->toDateString(), $step, 'billing.trial_free', 'trial_free', false, $data);
        }

        return self::message(BillingReminder::TRIAL, $row->trial_ends_on->toDateString(), $step, 'billing.trial_ending', $left === 0 ? 'trial_today' : 'trial', true, $data + [
            'amount' => self::amount($row->business, $plan, $start),
            // What happens on the last day: everything goes on for the extra days, then only viewing.
            'until' => $row->trial_ends_on->copy()->addDays(FeeSettings::graceDays()),
        ]);
    }

    private static function grace(BusinessSubscription $row, CarbonImmutable $today): ?array
    {
        $plan = Plans::billed($row->business, $row);

        if ($row->grace_ends_on === null || $plan === null || PlatformInvoices::openFor($row->business)?->pendingPayment()
            || Prices::isFree($row->business, $plan, $today)) {
            return null;
        }

        $end = $row->grace_ends_on->toDateString();
        $left = self::daysTo($today, $end);
        $step = PriceRuleMath::dueStep($left, (array) FeeSettings::get('grace_remind_days'));
        $data = ['business' => (string) $row->business->name, 'date' => $row->grace_ends_on, 'days' => $left, 'amount' => self::amount($row->business, $plan, PlatformInvoices::nextStart($row, $today))];

        if ($left < 0) {
            return null;
        }

        return $step !== null
            ? self::message(BillingReminder::GRACE_END, $end, $step, 'billing.grace', $left === 0 ? 'grace_today' : 'grace_end', true, $data)
            // Once, on the first day the job sees it; more time from the admin has another end and is told again.
            : self::message(BillingReminder::GRACE, $end, 0, 'billing.grace', 'grace', true, $data);
    }

    private static function limited(BusinessSubscription $row): ?array
    {
        if ($row->grace_ends_on === null || PlatformInvoices::openFor($row->business)?->pendingPayment()) {
            return null;
        }

        return self::message(BillingReminder::LIMITED, $row->grace_ends_on->toDateString(), 0, 'billing.limited', 'limited', true, ['business' => (string) $row->business->name]);
    }

    /** A paid business whose next period costs something else, or a free one that will not be free for long. */
    private static function newPrice(BusinessSubscription $row, CarbonImmutable $today): ?array
    {
        $notice = (int) BillingSettings::get('price_notice_days');

        if ($row->paid_until === null) {
            $plan = Plans::find($row->plan);

            for ($i = 1; $plan !== null && $i <= $notice; $i++) {
                $day = $today->addDays($i);

                if (! Prices::isFree($row->business, $plan, $day)) {
                    return self::message(BillingReminder::FREE_END, $day->toDateString(), 0, 'billing.price_changed', 'free_end', false, [
                        'business' => (string) $row->business->name, 'date' => $day, 'price' => self::taka(Prices::monthly($row->business, $plan, $day)),
                    ]);
                }
            }

            return null;
        }

        $start = PlatformInvoices::nextStart($row, $today);
        $left = self::daysTo($today, $start->toDateString());
        $plan = Plans::billed($row->business, $row);

        if ($left < 0 || $left > $notice || $plan === null) {
            return null;
        }

        $old = self::lastPaidMonthly($row, $plan->key);
        $new = Prices::monthly($row->business, $plan, $start);

        return $old === null || $old === $new ? null : self::message(BillingReminder::PRICE, $start->toDateString(), 0, 'billing.price_changed', 'price', false, [
            'business' => (string) $row->business->name, 'date' => $start, 'old' => self::taka($old), 'price' => self::taka($new),
        ]);
    }

    /** Monthly price on the last paid bill of this business, when it was for the same plan. */
    private static function lastPaidMonthly(BusinessSubscription $row, string $planKey): ?int
    {
        $last = PlatformInvoiceLine::query()
            ->where('business_id', $row->business_id)->where('kind', PlatformInvoiceLine::PLAN)
            ->whereHas('invoice', fn ($q) => $q->where('status', PlatformInvoice::PAID))
            ->orderByDesc('period_start')->first();

        if ($last === null || $last->item_key !== $planKey) {
            return null;
        }

        return (int) PlatformInvoiceLine::query()->where('invoice_id', $last->invoice_id)->where('business_id', $row->business_id)
            ->whereIn('kind', [PlatformInvoiceLine::PLAN, PlatformInvoiceLine::MODULE])->sum('unit_price_paisa');
    }

    /** What the owner is asked to pay: the open bill for this business, else what the next one comes to. */
    private static function amount(Business $business, \App\Modules\Billing\Models\BillingPlan $plan, CarbonImmutable $start): float
    {
        $lines = PlatformInvoices::openFor($business)?->lines->where('business_id', (string) $business->getKey())->sum('amount_paisa');

        return self::taka((int) ($lines ?: array_sum(array_column(PlatformInvoices::feeLines($business, $plan, $start), 'amount_paisa'))));
    }

    /** @param  array{kind: string, date: string, step: int, type: string, text: string, sms: bool, data: array<string, mixed>}  $m */
    private static function send(Business $business, User $owner, array $m, array &$done): void
    {
        $id = (string) Str::uuid7();
        // The unique key decides: only the run that wrote the row sends.
        $new = DB::table('billing_reminders')->insertOrIgnore([
            'id' => $id, 'business_id' => $business->getKey(), 'user_id' => $owner->getKey(), 'kind' => $m['kind'],
            'for_date' => $m['date'], 'step' => $m['step'], 'in_app' => false, 'sms_status' => BillingReminder::SMS_NONE,
            'sms_segments' => 0, 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($new === 0) {
            return;
        }

        $written = Notify::send(null, [(string) $owner->getKey()], $m['type'], $m['data'] + [
            'title_key' => 'billing_reminders.'.$m['text'].'.title',
            'body_key' => 'billing_reminders.'.$m['text'].'.body',
            '_dedupe' => implode(':', [$business->getKey(), $m['kind'], $m['date'], $m['step']]),
        ], route('panel.subscription.show', ['business' => $business->getKey()], false));

        $update = ['in_app' => $written > 0];
        $done['sent']++;

        if ($m['sms'] && FeeSettings::get('remind_sms')) {
            $update += self::sms($owner, $m);
            $done[$update['sms_status'] === BillingReminder::SMS_SENT ? 'sms' : 'failed']++;
        }

        BillingReminder::query()->whereKey($id)->update($update);
    }

    /** HisabDali's own SMS (Plan/01 M32.12): straight to the gateway, no wallet. @return array<string, mixed> */
    private static function sms(User $owner, array $m): array
    {
        $number = BusinessSms::normalizeMobile($owner->mobile);
        $locale = $owner->locale === 'en' ? 'en' : 'bn';
        $body = __('billing_reminders.'.$m['text'].'.sms', Render::values($m['data'], $locale), $locale);

        if ($number === null) {
            return ['sms_status' => BillingReminder::SMS_FAILED, 'sms_error' => 'invalid_mobile'];
        }

        try {
            $result = SmsGateways::current()->send($number, $body, SmsSettings::get('sender_id'));
        } catch (Throwable $e) {
            report($e);
            $result = ['ok' => false, 'error' => 'gateway_error'];
        }

        return ($result['ok'] ?? false)
            ? ['sms_status' => BillingReminder::SMS_SENT, 'sms_segments' => SmsText::segments($body)]
            : ['sms_status' => BillingReminder::SMS_FAILED, 'sms_error' => mb_substr((string) ($result['error'] ?? 'gateway_failed'), 0, 100)];
    }

    /** @param  array<string, mixed>  $data */
    private static function message(string $kind, string $date, int $step, string $type, string $text, bool $sms, array $data): array
    {
        return ['kind' => $kind, 'date' => $date, 'step' => $step, 'type' => $type, 'text' => $text, 'sms' => $sms, 'data' => $data];
    }

    private static function daysTo(CarbonImmutable $today, string $date): int
    {
        return (int) $today->startOfDay()->diffInDays(CarbonImmutable::parse($date, 'Asia/Dhaka')->startOfDay(), false);
    }

    /** Render writes a decimal number as money, in each person's own digits. */
    private static function taka(int $paisa): float
    {
        return $paisa / 100 + 0.0;
    }
}
