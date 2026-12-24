<?php

namespace App\Modules\Meetings\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M49.06 A decision of a meeting: words, votes as numbers, who does it until when, and whether it is done; written by Support\Decisions only. Added by hand (batch 31). */
class MeetingDecision extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const DONE = 'done';

    public const DROPPED = 'dropped';

    public const STATES = [self::OPEN, self::DONE, self::DROPPED];

    protected $table = 'meeting_decisions';

    protected $fillable = ['words', 'who_words', 'until_on'];

    protected $attributes = ['all_agreed' => true, 'state' => self::OPEN];

    protected function casts(): array
    {
        return ['year' => 'integer', 'serial' => 'integer', 'all_agreed' => 'boolean', 'votes_for' => 'integer', 'votes_against' => 'integer', 'votes_none' => 'integer', 'until_on' => 'date:Y-m-d', 'state_on' => 'date:Y-m-d', 'told_until' => 'date:Y-m-d'];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    /** "২০২৬/৩". */
    public function numberLabel(): string
    {
        return Display::digits($this->year.'/'.$this->serial);
    }

    /** Who carries it out. */
    public function whoName(): string
    {
        return $this->party_id !== null ? (string) ($this->party?->name ?? __('meetings.gone')) : (string) $this->who_words;
    }

    /** "সবাই একমত", or the numbers. */
    public function votesLabel(): string
    {
        return $this->all_agreed ? (string) __('meetings.votes.all')
            : (string) __('meetings.votes.counted', ['for' => Display::number($this->votes_for), 'against' => Display::number($this->votes_against), 'none' => Display::number($this->votes_none)]);
    }

    public function isLate(string $today): bool
    {
        return $this->state === self::OPEN && $this->until_on !== null && $this->until_on->toDateString() < $today;
    }

    public function auditType(): string
    {
        return 'meeting_decision';
    }

    public function auditLabel(): string
    {
        return $this->numberLabel();
    }
}
