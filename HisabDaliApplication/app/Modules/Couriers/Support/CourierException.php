<?php

namespace App\Modules\Couriers\Support;

use RuntimeException;

/** Something Couriers refuses; the words are lang parcel.errors.<reason>. Added by hand (batch 17). */
final class CourierException extends RuntimeException
{
    /** Nobody answered, or oddly: nothing is known. */
    public const DOWN = 'down';

    /** The courier said a clear no. */
    public const REFUSED = 'refused';

    /** The courier does not let us in with these keys. */
    public const KEYS = 'keys';

    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'courier_id')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('parcel.errors.'.$this->reason, $this->values);
    }
}
