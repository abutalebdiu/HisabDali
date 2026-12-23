<?php

namespace App\Modules\ServiceProviders\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.03 Where a provider goes: a whole district (upazila null) or one upazila. Added by hand (batch 22). */
class ProviderArea extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'service_provider_areas';

    protected $guarded = ['*'];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'service_provider_id');
    }
}
