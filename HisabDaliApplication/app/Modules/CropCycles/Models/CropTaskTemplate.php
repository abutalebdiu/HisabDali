<?php

namespace App\Modules\CropCycles\Models;

use App\Models\Crop;
use App\Models\CropVariety;
use App\Models\Season;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M06.04 A crop task list ("কাজের তালিকা"): the platform's (business_id
 * null) or one business's list of dated tasks for a crop, its variety and
 * season (SRS R1 Part 3b M06.04 "crop_task_templates"). Written by hand.
 *
 * Not scoped to the open business, because platform lists (business_id
 * null) are read by every farm: use visibleTo() to pick the lists a
 * business may use. A list never posts, moves stock or reminds by itself
 * (BR-M06.04-10); only the schedules made from it do.
 */
class CropTaskTemplate extends Model
{
    use \App\Modules\Sync\Support\HasSyncVersion;

    use HasUuids;

    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    public const ARCHIVED = 'archived';

    protected $table = 'crop_task_templates';

    protected $fillable = [
        'business_id', 'family_id', 'version', 'crop_id', 'crop_variety_id', 'season_key', 'name',
        'sowing_estimate_days', 'transplant_estimate_days', 'source_note', 'status',
    ];

    protected $attributes = [
        'version' => 1,
        'sowing_estimate_days' => 0,
        'status' => self::DRAFT,
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'sowing_estimate_days' => 'integer',
            'transplant_estimate_days' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function crop(): BelongsTo
    {
        return $this->belongsTo(Crop::class);
    }

    public function variety(): BelongsTo
    {
        return $this->belongsTo(CropVariety::class, 'crop_variety_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CropTaskTemplateLine::class, 'template_id')->orderBy('line_no');
    }

    public function isPlatform(): bool
    {
        return $this->business_id === null;
    }

    /** "আলু – রবি" with the season in the page language when the name has none. */
    public function label(): string
    {
        return (string) $this->name;
    }

    public function seasonLabel(): string
    {
        return $this->season_key ? Season::labelFor($this->season_key) : '';
    }

    /** Approved lists of the platform and of this business (business lists only for their owner, FR-M06.04-14). */
    public function scopeVisibleTo(Builder $query, ?string $businessId): Builder
    {
        return $query->where('status', self::APPROVED)
            ->where(fn (Builder $q) => $q->whereNull('business_id')->when($businessId, fn (Builder $b) => $b->orWhere('business_id', $businessId)));
    }
}
