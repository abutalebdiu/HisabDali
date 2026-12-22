<?php

namespace App\Modules\ShopReviews\Support;

use RuntimeException;

/** Something Reviews refuses; the words are lang shop_review.errors.<reason>. Added by hand (batch 17). */
final class ReviewException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'review')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('shop_review.errors.'.$this->reason, $this->values);
    }
}
