<?php

namespace App\Modules\ServicePlans\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M81.16 One thing a contract is for, in the buyer's words: "বসার ঘর, দেড় টন". Added by hand (batch 48). */
class ContractUnit extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'service_contract_units';

    protected $guarded = ['*'];
}
