<?php

namespace App\Modules\RestKitchen\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M82.02 A dish on a slip of the kitchen; qty_off of it was called off since. Written by App\Modules\RestKitchen\Support\Slips only. Added by hand (batch 46). */
class RestSlipLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'rest_slip_lines';

    protected $guarded = ['*'];

    protected $attributes = ['qty_off' => 0];

    protected function casts(): array
    {
        return ['position' => 'integer', 'qty' => 'integer', 'qty_off' => 'integer'];
    }

    public function left(): int
    {
        return $this->qty - $this->qty_off;
    }
}
