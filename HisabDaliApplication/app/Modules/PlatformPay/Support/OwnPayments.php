<?php

namespace App\Modules\PlatformPay\Support;

use App\Models\PlatformAdmin;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\OnlinePayments\Support\OnlinePayments;
use App\Support\Access\PlatformRoles;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M32.05 Paying HisabDali's own bills online: which ways the page offers,
 * starting a payment, and what the bills' own modules ask before they
 * cancel one. Added by hand (batch 16).
 */
final class OwnPayments
{
    /** Tables of the bills, for the lists that cancel by age. */
    public const OPEN = [OnlinePayment::STARTED, OnlinePayment::WAITING, OnlinePayment::REVIEW];

    /**
     * To the payment company. A try that is still open is asked about first,
     * so that nobody pays a second time what has just arrived.
     *
     * @param  Model  $bill  PlatformInvoice, SmsOrder or AiCreditOrder
     * @param  Closure(Model): bool  $payable  may it be paid now (open, and nothing sent by hand waits)
     * @return string|null the company's page; null when the bill turned out to be paid
     *
     * @throws OnlinePaymentException bill_closed, in_review, gateway_off, gateway_down, gateway_refused
     */
    public static function begin(string $purpose, Model $bill, Closure $payable, string $gateway, ?string $businessId, ?string $userId): ?string
    {
        foreach (self::of($purpose, (string) $bill->getKey())->where('state', OnlinePayment::WAITING) as $open) {
            try {
                OnlinePayments::settle($open);
            } catch (Throwable $e) {
                // No answer: the job asks again. Money that comes twice goes back.
                Log::info('platform_pay.ask without an answer', ['payment' => $open->number, 'error' => $e::class]);
            }
        }

        if (self::inReview($purpose, (string) $bill->getKey())) {
            throw new OnlinePaymentException('in_review');
        }

        $bill = $bill->newQueryWithoutScopes()->findOrFail($bill->getKey());

        if (! $payable($bill)) {
            if (self::of($purpose, (string) $bill->getKey())->contains(fn (OnlinePayment $p) => $p->isPaid())) {
                return null;
            }

            throw new OnlinePaymentException('bill_closed');
        }

        if (! in_array($gateway, Gateways::forFees((int) $bill->total_paisa), true)) {
            throw new OnlinePaymentException('gateway_off');
        }

        return OnlinePayments::beginOwn($purpose, (string) $bill->getKey(), (int) $bill->total_paisa, $gateway, $businessId, $userId)[1];
    }

    /** Every online try for one bill, the newest first. @return Collection<int, OnlinePayment> */
    public static function of(string $purpose, string $billId): Collection
    {
        return OnlinePayment::query()->where('purpose', $purpose)->where('about_id', $billId)->with('refunds')->orderByDesc('created_at')->orderByDesc('number')->get();
    }

    /** Money came and an admin has to look: until then the bill is not cancelled, nor paid again. */
    public static function inReview(string $purpose, string $billId): bool
    {
        return OnlinePayment::query()->where('purpose', $purpose)->where('about_id', $billId)->where('state', OnlinePayment::REVIEW)->exists();
    }

    /** Somebody may be paying right now. */
    public static function isOpen(string $purpose, string $billId): bool
    {
        return OnlinePayment::query()->where('purpose', $purpose)->where('about_id', $billId)->whereIn('state', self::OPEN)->exists();
    }

    /** For whereNotExists in the lists of old orders. */
    public static function openQuery(string $purpose, string $billTable): Closure
    {
        return fn ($q) => $q->select(DB::raw(1))->from('online_payments')->where('online_payments.purpose', $purpose)
            ->whereColumn('online_payments.about_id', $billTable.'.id')->whereIn('online_payments.state', self::OPEN);
    }

    public static function money(int $paisa, string $locale): string
    {
        $was = app()->getLocale();
        app()->setLocale($locale);

        try {
            return Money::show($paisa);
        } finally {
            app()->setLocale($was);
        }
    }

    /**
     * Tells the admins who check these payments. A notice that fails undoes nothing.
     *
     * @param  array<string, string>  $values
     */
    public static function tellAdmins(string $permission, string $text, array $values, string $dedupe, string $path): void
    {
        DB::afterCommit(function () use ($permission, $text, $values, $dedupe, $path) {
            try {
                $roles = PlatformRoles::rolesFor($permission);
                $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
                    ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();

                if ($admins !== []) {
                    Notify::send(null, $admins, 'payment.for_finance', $values + ['title_key' => 'platform_pay.notice.'.$text.'_title', 'body_key' => 'platform_pay.notice.'.$text.'_body', '_dedupe' => $text.':'.$dedupe], $path);
                }
            } catch (Throwable $e) {
                Log::warning('platform_pay.notice failed', ['text' => $text, 'error' => $e->getMessage()]);
            }
        });
    }
}
