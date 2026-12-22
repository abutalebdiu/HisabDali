<?php

namespace App\Modules\ShopOrders\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M17.01 One line of a signed-in buyer's bag; read and written through App\Modules\ShopOrders\Support\Cart only. Added by hand (batch 13). */
class CartLine extends Model
{
    use HasUuids;

    protected $table = 'cart_lines';

    protected $fillable = ['user_id', 'line_key', 'qty'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3'];
    }
}
