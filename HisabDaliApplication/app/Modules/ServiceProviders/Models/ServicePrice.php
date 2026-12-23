<?php

namespace App\Modules\ServiceProviders\Models;

use App\Modules\ServiceCatalog\Models\ServiceOption;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.02 The provider's own price of one option (for an hour where the service goes by the hour). Added by hand (batch 22). */
class ServicePrice extends Model
{
    use HasUuids;

    protected $table = 'service_prices';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer'];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(ServiceOffer::class, 'service_offer_id');
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(ServiceOption::class, 'service_option_id');
    }
}
