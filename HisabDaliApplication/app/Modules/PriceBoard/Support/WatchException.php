<?php

namespace App\Modules\PriceBoard\Support;

use RuntimeException;

/** M29.02 A followed price that could not be kept, said in the language of the page. Added by hand (batch 25). */
final class WatchException extends RuntimeException
{
    public function __construct(string $key, array $fill = [], public readonly string $field = 'watch')
    {
        parent::__construct((string) __('price_board.errors.'.$key, $fill));
    }
}
