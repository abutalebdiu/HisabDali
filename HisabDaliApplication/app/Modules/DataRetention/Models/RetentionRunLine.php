<?php

namespace App\Modules\DataRetention\Models;

use Illuminate\Database\Eloquent\Model;

/** M26.06 What one run found in one table, and what it removed there. Added by hand (batch 49). */
class RetentionRunLine extends Model
{
    public $timestamps = false;

    protected $table = 'retention_run_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['cutoff' => 'immutable_datetime', 'oldest' => 'date:Y-m-d', 'due' => 'integer', 'held' => 'integer', 'soon' => 'integer', 'removed' => 'integer'];
    }
}
