<?php

namespace App\Modules\Disputes\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M20.02 A private picture of a dispute; the file is on the private disk (ComplaintPhotos). Added by hand (batch 16). */
class DisputePhoto extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'dispute_photos';

    protected $guarded = ['*'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(DisputeMessage::class, 'dispute_message_id');
    }
}
