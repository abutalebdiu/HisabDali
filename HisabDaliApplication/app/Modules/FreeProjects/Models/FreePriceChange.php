<?php

namespace App\Modules\FreeProjects\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M47.01 A price that was agreed anew, and why. Added by hand (batch 29). */
class FreePriceChange extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'free_price_changes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['on_day' => 'date:Y-m-d', 'old_minor' => 'integer', 'new_minor' => 'integer'];
    }
}
