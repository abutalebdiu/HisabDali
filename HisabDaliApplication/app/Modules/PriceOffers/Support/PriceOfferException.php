<?php

namespace App\Modules\PriceOffers\Support;

use App\Modules\ShopChats\Support\ChatException;
use RuntimeException;

/** Something a price offer refuses; the words are lang price_offer.errors.<reason>. Added by hand (batch 17). */
final class PriceOfferException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'offer', private readonly ?string $text = null)
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return $this->text ?? (string) __('price_offer.errors.'.$this->reason, $this->values);
    }

    /** What the chat's rules said about the words or the two people (M20.04). */
    public static function from(ChatException $e, string $field): self
    {
        return new self($e->reason, field: $field, text: $e->userMessage());
    }
}
