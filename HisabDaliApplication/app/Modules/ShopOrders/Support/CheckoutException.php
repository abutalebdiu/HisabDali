<?php

namespace App\Modules\ShopOrders\Support;

use App\Modules\SellerOrders\Support\SellerOrderException;
use RuntimeException;

/** Something the checkout refuses: lang shop_order.errors.<reason>. Added by hand (batch 13). */
final class CheckoutException extends RuntimeException
{
    /** Something in the bag has to be put right first: back to the bag, not to the form. */
    public const BAG = ['empty', 'blocked', 'problems', 'samples', 'deal_gone', 'coupon'];

    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'order', private readonly ?string $text = null)
    {
        parent::__construct($reason);
    }

    public function isBag(): bool
    {
        return in_array($this->reason, self::BAG, true);
    }

    public function userMessage(): string
    {
        return $this->text ?? (string) __('shop_order.errors.'.$this->reason, $this->values);
    }

    /** What a seller's own order service said, in its words. */
    public static function from(SellerOrderException $e, string $seller): self
    {
        $field = match ($e->field) {
            'name', 'mobile', 'district', 'address' => $e->field,
            'payment_method' => 'payment',
            default => 'order',
        };

        return new self($e->reason, field: $field, text: $field === 'order' ? $seller.': '.$e->userMessage() : $e->userMessage());
    }
}
