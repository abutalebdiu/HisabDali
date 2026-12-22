<?php

namespace App\Modules\SellerOrders\Support;

use RuntimeException;

/**
 * Something the order service refuses. The message is lang
 * "seller_order.errors.<reason>"; field is the field it belongs to
 * ("lines.0", "district", "method" …), which the cart (M17) uses to mark
 * the line. Added by hand (batch 12).
 */
final class SellerOrderException extends RuntimeException
{
    /** The price or the delivery charge changed since the buyer saw it. */
    public const TOTAL_CHANGED = 'total_changed';

    /** Not as many left as the buyer wants. */
    public const STOCK = 'stock';

    /** Another person, or the buyer, moved the order in the meantime. */
    public const STATE = 'state';

    /** Its goods were let go by hand and must be kept again first. */
    public const LET_GO = 'let_go';

    public function __construct(
        public readonly string $reason,
        public readonly array $values = [],
        public readonly string $field = 'order',
    ) {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('seller_order.errors.'.$this->reason, $this->values);
    }
}
