<?php

namespace App\Modules\Harvests\Support;

use RuntimeException;

/** A harvest request the server refuses; the message is lang harvests.errors.<reason>. */
class HarvestException extends RuntimeException
{
    public const CYCLE_CLOSED = 'cycle_closed';                     // MSG-M41.01-05

    public const CYCLE_CLOSED_REVERSE = 'cycle_closed_reverse';     // MSG-M08.01-11

    public const OTHER_VARIETY = 'other_variety';                   // MSG-M08.01-05

    public const MAIN_AS_BYPRODUCT = 'main_as_byproduct';

    public const STORE_ARCHIVED = 'store_archived';                 // MSG-M08.03-06

    public const ALREADY_REVERSED = 'already_reversed';

    public const NO_CROP = 'no_crop';

    public const ITEM_REQUIRED = 'item_required';

    public const UNIT = 'unit';

    public function __construct(public readonly string $reason, public readonly array $values = [])
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return __('harvests.errors.'.$this->reason, $this->values);
    }

    /** The form field the message belongs under. */
    public function field(): string
    {
        return match ($this->reason) {
            self::STORE_ARCHIVED => 'store_id',
            self::OTHER_VARIETY, self::MAIN_AS_BYPRODUCT, self::ITEM_REQUIRED => 'item_name',
            self::UNIT => 'unit_id',
            default => 'operation_id',
        };
    }
}
