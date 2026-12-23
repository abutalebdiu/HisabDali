<?php

namespace App\Modules\ServiceProviders\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.04 A day, or some slots of it (null = the whole day), on which a provider does not work. Added by hand (batch 22). */
class ProviderDayOff extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'service_days_off';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'slots' => 'array'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'service_provider_id');
    }
}
