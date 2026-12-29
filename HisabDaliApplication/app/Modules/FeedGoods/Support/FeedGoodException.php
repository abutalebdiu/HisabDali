<?php

namespace App\Modules\FeedGoods\Support;

use RuntimeException;

/** Something the pages of feed and medicine refuse; the words are lang feed_goods.errors.<reason>. Added by hand (batch 36). */
final class FeedGoodException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return ClinicWords::say('feed_goods.errors.'.$this->reason, $this->values);
    }
}
