<?php

namespace App\Modules\PlatformPay\Support;

use RuntimeException;

/** M32.05 The transaction ID of an online payment was already used for something else by hand: an admin looks (OnlinePayments::settle puts it in review). Added by hand (batch 16). */
final class TxnUsed extends RuntimeException {}
