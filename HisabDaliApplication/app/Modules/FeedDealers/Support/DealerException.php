<?php

namespace App\Modules\FeedDealers\Support;

use RuntimeException;

/** Something the pages of feed dealers refuse; the words are lang feed_dealers.errors.<reason>. Added by hand (batch 35). */
final class DealerException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('feed_dealers.errors.'.$this->reason, $this->values);
    }
}
