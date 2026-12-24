<?php

namespace App\Modules\Flats\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M50.01 Who owns or rents a flat, from and until which day; without a last
 * day the person is there now. Written by Support\FlatPeople only. Added by
 * hand (batch 31).
 */
class FlatPerson extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OWNER = 'owner';

    public const TENANT = 'tenant';

    public const KINDS = [self::OWNER, self::TENANT];

    protected $table = 'flat_people';

    protected $fillable = [];

    protected $attributes = ['sms_ok' => false];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'until_on' => 'date:Y-m-d', 'sms_ok' => 'boolean', 'sms_ok_on' => 'date:Y-m-d'];
    }

    public function flat(): BelongsTo
    {
        return $this->belongsTo(Flat::class, 'asset_id', 'asset_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function kindLabel(): string
    {
        return (string) __('flats.people.kinds.'.$this->kind);
    }
}
