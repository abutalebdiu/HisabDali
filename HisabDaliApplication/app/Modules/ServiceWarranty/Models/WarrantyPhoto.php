<?php

namespace App\Modules\ServiceWarranty\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.13 A picture of what is wrong after the work; on the private disk, drawn again like the pictures of a booking (BookingPhotos). Added by hand (batch 24). */
class WarrantyPhoto extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'service_warranty_photos';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'created_at' => 'datetime'];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(WarrantyClaim::class, 'service_warranty_claim_id');
    }
}
