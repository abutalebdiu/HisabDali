<?php

namespace App\Modules\Listings\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M15.11 One photo of a listing; the first is the main one. Files are kept by ListingPhotos. Added by hand (batch 12). */
class OnlineListingPhoto extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'online_listing_photos';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['bytes' => 'integer', 'sort' => 'integer'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(OnlineListing::class, 'online_listing_id')->withoutGlobalScope('business');
    }
}
