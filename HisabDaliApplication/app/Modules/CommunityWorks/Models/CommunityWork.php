<?php

namespace App\Modules\CommunityWorks\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Modules\Funds\Models\Fund;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M50.04, M51.03 A piece of work with its own accounts: a big repair of a
 * building, or a project or event of a club, NGO or trust. Its id is the id
 * of its operation (type building_work, BW-…, or club_program, KP-…), which
 * holds the number and the state:
 *
 *     planned ⇄ active ⇄ paused ─▶ completed ─▶ active
 *     planned, active, paused ─▶ cancelled ─▶ planned
 *
 * Load "operation" with it. Written only by Support\Works. The building
 * work of a mosque (M48.04) has its own older table. Added by hand (batch 31).
 */
class CommunityWork extends Model
{
    use BelongsToBusiness;

    public const PLANNED = 'planned';

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PLANNED, self::ACTIVE, self::PAUSED, self::COMPLETED, self::CANCELLED];

    protected $attributes = ['is_event' => false];

    public $incrementing = false;

    protected $table = 'community_works';

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['budget_paisa' => 'integer', 'is_event' => 'boolean', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class)->withoutGlobalScope('business');
    }

    /** By name or number, Bangla digits too. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $latin = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($term)), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(community_works.name) like ?', [$like])->orWhereHas('operation', fn ($o) => $o->whereRaw('lower(code) like ?', [$latin])));
    }

    public function state(): string
    {
        return (string) $this->operation?->status;
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('operations.status.'.$this->type.'.'.$this->state(), [], $locale);
    }

    /** "KP-26-K3T7-0001". */
    public function number(): string
    {
        return (string) $this->operation?->code;
    }

    /** Still going on, or not begun. */
    public function isOpen(): bool
    {
        return in_array($this->state(), [self::PLANNED, self::ACTIVE, self::PAUSED], true);
    }

    public function auditType(): string
    {
        return 'community_work';
    }

    public function auditLabel(): string
    {
        return trim($this->number().' '.$this->name);
    }
}
