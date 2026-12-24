<?php

namespace App\Modules\HomeMoney\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M52.01 Where the encrypted picture of a receipt lies (HomeMoney\Support\Receipts writes it). Added by hand (batch 32). */
class HomeReceipt extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'home_receipts';

    protected $guarded = ['*'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
