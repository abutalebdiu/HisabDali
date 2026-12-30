<?php

namespace App\Modules\SafeDeals\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M80.18 A picture of a parcel or of what is wrong, on the private disk. Added by hand (batch 48). */
class SafeDealPhoto extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'safe_deal_photos';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
