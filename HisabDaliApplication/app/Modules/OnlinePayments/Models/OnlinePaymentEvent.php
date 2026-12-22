<?php

namespace App\Modules\OnlinePayments\Models;

use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M18.03 What was said about a payment, by whom; only added to. Never holds a key, a token or a card number. Added by hand (batch 15). */
class OnlinePaymentEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'online_payment_events';

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        $no = fn () => throw new \LogicException('A payment event is final.');
        static::updating($no);
        static::deleting($no);
    }

    protected function casts(): array
    {
        return ['data' => JsonObject::class];
    }
}
