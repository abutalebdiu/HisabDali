<?php

namespace App\Modules\BrickGoods\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\BrickSeasons\Models\BrickOut;
use App\Modules\BrickSeasons\Models\BrickSeason;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M72.04 Ready bricks of a season sorted by class into the stock on one day; what they are worth stands on the voucher. Written only by Support\Sortings. Added by hand (batch 43). */
class BrickSorting extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'brick_sortings';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected $attributes = ['put_right_paisa' => 0];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'good' => 'integer', 'broken' => 'integer', 'basis' => 'array', 'put_right_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(BrickSeason::class, 'season_id')->withoutGlobalScope('business');
    }

    public function out(): BelongsTo
    {
        return $this->belongsTo(BrickOut::class, 'out_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BrickSortingLine::class, 'sorting_id')->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStanding(Builder $query): void
    {
        $query->whereNull('brick_sortings.undone_at');
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }

    public function auditType(): string
    {
        return 'brick_sorting';
    }
}
