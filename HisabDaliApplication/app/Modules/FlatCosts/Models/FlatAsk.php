<?php

namespace App\Modules\FlatCosts\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M50.04 Money for a big repair asked from the flats in one press. Written by Support\FlatAsks only. Added by hand (batch 31). */
class FlatAsk extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'flat_asks';

    protected $guarded = ['*'];

    public function auditType(): string
    {
        return 'flat_ask';
    }

    public function auditLabel(): string
    {
        return (string) $this->title;
    }
}
