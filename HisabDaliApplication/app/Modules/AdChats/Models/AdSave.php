<?php

namespace App\Modules\AdChats\Models;

use App\Modules\Classifieds\Models\Ad;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.05 An ad somebody keeps for later, with its title and price of that day. Written only by SavedAds. Added by hand (batch 20). */
class AdSave extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'ad_saves';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'created_at' => 'datetime'];
    }

    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }
}
