<?php

namespace App\Modules\LocationReports\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * M23.04 One cell of the platform report by area: a period, an area, a
 * business type, a metric and a dimension (crop, crop and season, or
 * none), with the value and how many businesses made it. Holds no business
 * id. Written only by LocationStatsJob. Added by hand.
 */
class LocationStat extends Model
{
    public const KINDS = ['month', 'season', 'crop_year'];

    public const LEVELS = ['division', 'district', 'upazila', 'union'];

    public $timestamps = false;

    protected $table = 'report_location_stats';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:4',
            'business_count' => 'integer',
            'computed_at' => 'datetime',
        ];
    }
}
