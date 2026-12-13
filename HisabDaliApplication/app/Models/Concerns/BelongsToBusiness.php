<?php

namespace App\Models\Concerns;

use App\Models\Business;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Records that belong to one business (SRS M02.04 data isolation).
 *
 * Every query only sees the business open in the panel; with no business
 * open it sees nothing, so a missing check can never show another
 * business's data. A new record gets the open business by itself.
 * Seeders and admin reports call withoutGlobalScope('business') on purpose.
 */
trait BelongsToBusiness
{
    public static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope('business', function (Builder $query) {
            $id = CurrentBusiness::id();
            $column = $query->getModel()->qualifyColumn('business_id');

            $id === null ? $query->whereRaw('1 = 0') : $query->where($column, $id);
        });

        static::creating(function ($model) {
            if (empty($model->business_id)) {
                $model->business_id = CurrentBusiness::id();
            }
        });
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
