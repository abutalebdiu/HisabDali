<?php

namespace App\Modules\Livestock\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M30.02 One kind of fish in a cycle; how many are there is in the records. Written only by Heads. Added by hand (batch 25). */
class LivestockBatchKind extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'livestock_batch_kinds';

    protected $guarded = ['*'];
}
