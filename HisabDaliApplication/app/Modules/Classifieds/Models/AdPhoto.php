<?php

namespace App\Modules\Classifieds\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.03 One picture of an ad on the private disk; the first in "sort" is the main one. Written only by AdPhotos. Added by hand (batch 19). */
class AdPhoto extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'ad_photos';

    protected $guarded = ['*'];

    protected $hidden = ['path', 'thumb_path', 'file_hash', 'look_hash'];

    protected function casts(): array
    {
        return ['sort' => 'integer', 'width' => 'integer', 'height' => 'integer', 'warnings' => 'array', 'created_at' => 'datetime'];
    }

    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }
}
