<?php

namespace App\Modules\SafeDeals\Requests;

use App\Modules\SellerPayouts\Requests\PayoutAccountRequest;

/** M80.18 Where the seller wants the money: the same boxes and rules as for a shop, with the password of the person. Added by hand (batch 48). */
class SafeDealAccountRequest extends PayoutAccountRequest {}
