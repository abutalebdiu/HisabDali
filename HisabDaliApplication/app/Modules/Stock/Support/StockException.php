<?php

namespace App\Modules\Stock\Support;

use RuntimeException;

/**
 * A stock request the server refuses. The reason is a short code (the API
 * error of the SRS) and the message comes from lang stock.errors.<reason>
 * with the given values, so controllers can show it under the right field.
 */
class StockException extends RuntimeException
{
    public const INSUFFICIENT_STOCK = 'insufficient_stock';     // FR-M09.02-03

    public const COST_REQUIRED = 'cost_required';               // MSG-M09.02-04

    public const SAME_STORE = 'same_store';                     // MSG-M09.02-03

    public const STORE_ARCHIVED = 'store_archived';             // MSG-M08.03-06

    public const NO_DIFFERENCE = 'no_difference';               // MSG-M09.02-06

    public const ALREADY_REVERSED = 'already_reversed';         // INVALID_TRANSITION

    public const NOT_STOCKED = 'not_stocked';                   // item without track_stock

    public const TRANSIT_STORE = 'transit_store';               // goods on the way move only with their order (M09.05)

    public const FOREIGN = 'foreign';                           // a record of another business

    public function __construct(public readonly string $reason, public readonly array $values = [], ?string $detail = null)
    {
        parent::__construct($detail ?? $reason);
    }

    /** The message for people, in the page language. */
    public function userMessage(): string
    {
        return __('stock.errors.'.$this->reason, $this->values);
    }
}
