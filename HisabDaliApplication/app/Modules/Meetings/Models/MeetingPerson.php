<?php

namespace App\Modules\Meetings\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Committees\Support\Posts;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M49.06 Somebody who was called to a meeting, and whether that person came; written by Support\Meetings only. Added by hand (batch 31). */
class MeetingPerson extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'meeting_people';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['came' => 'boolean', 'sort' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function name(): string
    {
        return $this->party?->name ?? (string) __('meetings.gone');
    }

    public function postLabel(): string
    {
        return $this->post === null ? '' : Posts::label((string) $this->post);
    }
}
