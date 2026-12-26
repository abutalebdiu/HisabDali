<?php

namespace App\Modules\SiteCredits\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M64.02 Which sale was for which site. Written only by SiteSales. Added by hand (batch 38). */
class SiteSale extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'site_sales';

    protected $guarded = ['*'];

    public function site(): BelongsTo
    {
        return $this->belongsTo(CustomerSite::class, 'customer_site_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }
}
