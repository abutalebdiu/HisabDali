<?php

namespace App\Modules\FreeMoney\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\FreeProjects\Support\Fx;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M47.03 A rate the person wrote down for a day: taka for one unit. Written only by Support\Rates. Added by hand (batch 29). */
class FreeRate extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['on_day' => 'date:Y-m-d'];
    }

    public function plain(): string
    {
        return Fx::clean((string) $this->rate);
    }

    public function auditType(): string
    {
        return 'free_rate';
    }

    public function auditLabel(): string
    {
        return $this->currency;
    }
}
