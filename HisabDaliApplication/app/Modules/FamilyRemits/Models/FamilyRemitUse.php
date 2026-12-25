<?php

namespace App\Modules\FamilyRemits\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M53.04 A part of an outgoing entry that was paid from money from abroad. Written by Support\RemitUses only. Added by hand (batch 33). */
class FamilyRemitUse extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'family_remit_uses';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['paisa' => 'integer'];
    }
}
