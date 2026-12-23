<?php

namespace App\Modules\AdPackages\Models;

use App\Models\Business;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.12 The page of a shop among the ads (/ads/shop/{slug}): its address and its own words. Shown only while a package with such a page runs. Written only by App\Modules\AdPackages\Support\AdShops. Added by hand (batch 22). */
class AdShop extends Model
{
    use HasUuids;

    protected $table = 'ad_shops';

    protected $guarded = ['*'];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function auditLabel(): string
    {
        return (string) $this->slug;
    }
}
