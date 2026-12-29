<?php

namespace App\Modules\ExpiryWatch\Support;

use App\Modules\FeedGoods\Support\ClinicWords;
use App\Modules\Lots\Support\LotException;

/**
 * M60.04 Goods that are out of date are not sold. A LotException, so every
 * page that shows a refusal of the stock shows this one too. $field is the
 * box of the sale form where feed may be sold knowingly; null when nothing
 * helps. Added by hand (batch 37).
 */
final class ExpiredSaleException extends LotException
{
    public const FIELD = 'expired_note';

    public ?string $field = null;

    public static function of(string $reason, array $values, ?string $field = null): self
    {
        $e = new self($reason, $values);
        $e->field = $field;

        return $e;
    }

    public function userMessage(): string
    {
        return ClinicWords::say('expiry_watch.errors.'.$this->reason, $this->values);
    }
}
