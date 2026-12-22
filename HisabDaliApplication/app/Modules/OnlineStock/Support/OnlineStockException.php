<?php

namespace App\Modules\OnlineStock\Support;

use App\Modules\Stock\Support\StockException;

/**
 * A rule of online stock the server refuses (M09.05). Extends
 * StockException so every screen that already shows a stock refusal (sale,
 * POS, transfer, sync) shows this one too; the message comes from lang
 * online_stock.errors.<reason>. Added by hand (batch 11).
 */
class OnlineStockException extends StockException
{
    /** The shop would take goods given to online sale. */
    public const GIVEN = 'given';

    /** The shop would take goods kept for orders. */
    public const RESERVED = 'reserved';

    /** The owner gives more to online than the store has open. */
    public const TOO_MUCH = 'too_much';

    /** An order asks for more than is free online. */
    public const NOT_ENOUGH = 'not_enough';

    /** The reservation was already let go, timed out or handed over. */
    public const CLOSED = 'closed';

    /** The same key came again with other goods. */
    public const KEY_USED = 'key_used';

    /** The item or the store cannot be used for online stock. */
    public const NOT_ONLINE = 'not_online';

    /** Nothing of this order is on the way. */
    public const NOT_ON_WAY = 'not_on_way';

    /** The line of the caller's list it is about, when there is one. */
    public ?string $rowKey = null;

    public function at(string|int $line): static
    {
        $this->rowKey = (string) $line;

        return $this;
    }

    public function userMessage(): string
    {
        return __('online_stock.errors.'.$this->reason, $this->values);
    }
}
