<?php

namespace App\Modules\Delivery\Support;

use App\Models\Business;
use App\Modules\Delivery\Models\DeliveryCode;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\Settings\ShopRules;
use App\Modules\Sms\Support\BusinessSms;
use App\Support\BanglaInput;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M19.02, M19.03 The proof that the right person got the goods: a code that
 * only the buyer sees, on their own order page. With the goods in hand they
 * say it, the seller types it and the order is finished.
 *
 * It is asked for while the admin has it on (shop.door_code), when the
 * seller's own man brings the goods or the buyer fetches them; a courier
 * has its own proof. Nobody is ever stuck: with a reason in place of the
 * code the order is finished too, and the admin sees it in a list.
 *
 * The code is encrypted in the database and never goes to the seller: not
 * on a page, in a notice, in their data copy or in their SMS log.
 * Added by hand (batch 14).
 */
final class DoorCodes
{
    /** Is a code asked for when this order is finished now? */
    public static function needed(SellerOrder $order): bool
    {
        return (bool) ShopRules::get('door_code') && self::applies($order);
    }

    /** A fresh code: the goods left with the seller's own man, or wait at the counter. */
    public static function make(SellerOrder $order): void
    {
        if (! self::applies($order)) {
            DeliveryCode::withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->whereNull('proof')->delete();

            return;
        }

        $row = self::renew($order);

        if (ShopRules::get('door_code')) {
            DB::afterCommit(fn () => self::sms($order, (string) $row->code));
        }
    }

    /** The buyer takes another one: the old one was heard by somebody, or was typed wrong too often. */
    public static function again(SellerOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $row = SellerOrder::query()->withoutGlobalScope('business')->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! self::isWaiting($row) || ! self::needed($row)) {
                throw new SellerOrderException(SellerOrderException::STATE, ['number' => $row->number, 'state' => $row->stateLabel()]);
            }

            self::renew($row);
        });
    }

    /** For the buyer's own order page only: the code, or null when none is asked for now. */
    public static function forBuyer(SellerOrder $order): ?string
    {
        if (! self::isWaiting($order) || ! self::needed($order)) {
            return null;
        }

        // Sent before the admin switched codes on: it is made at the first look.
        return (string) (self::of($order) ?? self::renew($order))->code;
    }

    public static function of(SellerOrder $order): ?DeliveryCode
    {
        return DeliveryCode::withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->first();
    }

    /** Too many wrong ones: only the buyer's new code, or a reason, helps now. */
    public static function isLocked(?DeliveryCode $row): bool
    {
        return $row !== null && $row->wrong_tries >= (int) ShopRules::get('door_code_tries');
    }

    /**
     * Before the step itself, outside its transaction: a wrong code is
     * counted for good even though the step does not happen.
     *
     * @param  array{code?: ?string, why?: ?string}|null  $proof  null = the caller did not ask for one
     *
     * @throws SellerOrderException code_needed, code_wrong, code_locked
     */
    public static function check(SellerOrder $order, ?array $proof, ?string $userId): void
    {
        $order = SellerOrder::query()->withoutGlobalScope('business')->find($order->getKey()) ?? $order;

        if ($proof === null || ! self::isWaiting($order) || ! self::needed($order)) {
            return;
        }

        $code = self::clean($proof['code'] ?? null);

        if ($code === '') {
            if (blank($proof['why'] ?? null)) {
                throw new SellerOrderException('code_needed', [], 'proof_code');
            }

            return;
        }

        $row = self::of($order);

        if (self::isLocked($row)) {
            throw new SellerOrderException('code_locked', [], 'proof_code');
        }

        if ($row !== null && hash_equals((string) $row->code, $code)) {
            return;
        }

        if ($row !== null) {
            DeliveryCode::withoutGlobalScope('business')->whereKey($row->getKey())->increment('wrong_tries');
            $row->refresh();
        }

        throw new SellerOrderException(self::isLocked($row) ? 'code_locked' : 'code_wrong', [], 'proof_code');
    }

    /** Inside the step's transaction: keep how it was proved; the code itself is not needed any more. */
    public static function close(SellerOrder $order, ?array $proof, ?string $userId): void
    {
        $needed = self::needed($order);
        $row = self::of($order);

        if (! $needed) {
            $row?->delete();

            return;
        }

        $code = self::clean($proof['code'] ?? null);

        // A new code was taken between check() and here.
        if ($code !== '' && ($row === null || ! hash_equals((string) $row->code, $code))) {
            throw new SellerOrderException('code_wrong', [], 'proof_code');
        }

        $row ??= self::blank($order);
        $row->forceFill([
            'code' => null,
            'proof' => match (true) {
                $code !== '' => DeliveryCode::CODE,
                filled($proof['why'] ?? null) => DeliveryCode::WHY,
                default => DeliveryCode::NONE,
            },
            'why' => $code === '' && filled($proof['why'] ?? null) ? mb_substr(trim((string) $proof['why']), 0, 300) : null,
            'proved_at' => now(),
            'proved_by' => $userId,
        ])->save();
    }

    // ------------------------------------------------ for the core's forms

    /** Rules of the fields of delivery::partials.proof. List proof_code among the numeric fields and proof_why among the text fields. */
    public static function rules(SellerOrder $order): array
    {
        if (! self::needed($order)) {
            return ['proof_code' => ['nullable', 'string', 'max:20'], 'proof_why' => ['nullable', 'string', 'max:300']];
        }

        [$min, $max] = DeliverySettings::why();
        $length = (int) DeliverySettings::get('code_length');

        return [
            'proof_code' => ['nullable', 'required_without:proof_why', 'digits:'.$length],
            'proof_why' => ['nullable', 'string', 'min:'.$min, 'max:'.$max],
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return ['proof_code' => (string) __('delivery.proof.code'), 'proof_why' => (string) __('delivery.proof.why')];
    }

    /** @return array{code: ?string, why: ?string} */
    public static function proofFrom(array $validated): array
    {
        return ['code' => filled($validated['proof_code'] ?? null) ? (string) $validated['proof_code'] : null, 'why' => filled($validated['proof_why'] ?? null) ? (string) $validated['proof_why'] : null];
    }

    // -------------------------------------------------------------- inside

    /** The kind of order that has a code: fetched from the shop, or brought by the seller's own man or a delivery agent (M19.06). */
    private static function applies(SellerOrder $order): bool
    {
        return $order->isPickup() || in_array($order->carrier_kind, ['own', 'agent'], true);
    }

    /** The goods can change hands now. */
    private static function isWaiting(SellerOrder $order): bool
    {
        return $order->state === ($order->isPickup() ? SellerOrder::PACKED : SellerOrder::HANDED_OVER);
    }

    private static function renew(SellerOrder $order): DeliveryCode
    {
        $row = self::of($order) ?? self::blank($order);
        $length = (int) DeliverySettings::get('code_length');
        $old = (string) $row->code;

        do {
            $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
        } while ($code === $old);

        $row->forceFill(['code' => $code, 'wrong_tries' => 0, 'made_at' => now(), 'proof' => null, 'why' => null, 'proved_at' => null, 'proved_by' => null])->save();

        return $row;
    }

    private static function blank(SellerOrder $order): DeliveryCode
    {
        return (new DeliveryCode)->forceFill(['business_id' => $order->business_id, 'seller_order_id' => $order->getKey(), 'made_at' => now()]);
    }

    private static function clean(?string $code): string
    {
        return (string) preg_replace('/\D/', '', (string) BanglaInput::digits((string) $code));
    }

    /** From the seller's own bought SMS, when they ticked it (M22.06). A message that fails never stops the order. */
    private static function sms(SellerOrder $order, string $code): void
    {
        try {
            $business = Business::query()->find($order->business_id);

            if ($business === null || ! DeliverySettings::sms($business)) {
                return;
            }

            $message = BusinessSms::send($business, (string) $order->buyer_mobile, (string) __('delivery.sms', [
                'number' => $order->number, 'code' => BanglaInput::digits($code), 'seller' => $business->name,
            ], 'bn'), 'door_code');
            // The seller reads their SMS log: the code is not for them.
            $message->forceFill(['body' => str_replace($code, str_repeat('•', strlen($code)), (string) $message->body)])->saveQuietly();
        } catch (Throwable $e) {
            Log::warning('delivery.code_sms failed', ['order' => (string) $order->getKey(), 'error' => $e::class]);
        }
    }
}
