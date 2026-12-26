<?php

namespace App\Modules\MilkRounds\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M58.05 One round (a time of a day), and what was said about the milk of cows in their days after a medicine. Written only by Support\Deliveries. Added by hand (batch 36). */
class MilkRoundDay extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KEPT = 'kept';

    public const MIXED = 'mixed';

    protected $table = 'milk_round_days';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d'];
    }
}
