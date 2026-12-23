<?php

namespace App\Modules\FreeProjects\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Membership;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M47.01 Somebody who works on a project: a member with a login, or a person of M10. Added by hand (batch 29). */
class FreeProjectPerson extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'free_project_people';

    protected $guarded = ['*'];

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function name(): string
    {
        return (string) ($this->membership?->name ?? $this->party?->name);
    }
}
