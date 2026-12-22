<?php

namespace App\Modules\Complaints\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M20.01 A private picture of a complaint; the file is on the private disk (ComplaintPhotos). Added by hand (batch 15). */
class ComplaintPhoto extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'complaint_photos';

    protected $guarded = ['*'];

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(ComplaintMessage::class, 'complaint_message_id');
    }
}
