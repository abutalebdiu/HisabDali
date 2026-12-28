<?php

namespace App\Modules\MfsCommissions\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\MfsFloats\Models\MfsFloat;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M65.03, M65.04 How the commission of a company comes, and whether recharge is sold out of this float. Written by Support\RateBook. Added by hand (batch 39). */
class MfsFloatRule extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** With every transaction. */
    public const AT_ONCE = 'at_once';

    /** Later in one sum. */
    public const LATER = 'later';

    /** He does not reckon it. */
    public const NONE = 'none';

    public const WAYS = [self::AT_ONCE, self::LATER, self::NONE];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sells_recharge' => 'boolean'];
    }

    public function float(): BelongsTo
    {
        return $this->belongsTo(MfsFloat::class, 'float_id')->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'mfs_float_rule';
    }

    public function auditLabel(): string
    {
        return (string) $this->float?->name;
    }
}
