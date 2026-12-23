<?php

namespace App\Modules\ServiceProviders\Models;

use App\Modules\ServiceCatalog\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.02 A line of the provider's list of labour or parts, open to everybody; a quote starts from it (M81.07). Added by hand (batch 22). */
class ServiceRate extends Model
{
    use HasUuids;

    public const KINDS = ['labour', 'part'];

    protected $table = 'service_rates';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'position' => 'integer'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'service_provider_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }
}
