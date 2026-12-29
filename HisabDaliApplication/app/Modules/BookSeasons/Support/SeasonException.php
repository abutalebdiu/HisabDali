<?php

namespace App\Modules\BookSeasons\Support;

use Illuminate\Support\Facades\Lang;
use RuntimeException;

/** Something the pages of the season and of returns to publishers refuse; the words are lang publisher_returns.errors.<reason> or book_seasons.errors.<reason>. Added by hand (batch 40). */
final class SeasonException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        $key = 'publisher_returns.errors.'.$this->reason;

        return (string) __(Lang::has($key) ? $key : 'book_seasons.errors.'.$this->reason, $this->values);
    }
}
