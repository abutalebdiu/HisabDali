<?php

namespace App\Modules\BrickDadons\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\BrickSeasons\Models\BrickSeason;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M72.03 What was agreed with a sardar for a season: which work and how much for a thousand. Written by App\Modules\BrickDadons\Support\Deals only. Added by hand (batch 42). */
class BrickDeal extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Taka are for so many bricks. */
    public const PER = 1000;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['rate_paisa' => 'integer', 'people' => 'integer', 'agreed_on' => 'date:Y-m-d', 'words' => 'encrypted'];
    }

    public function sardar(): BelongsTo
    {
        return $this->belongsTo(BrickSardar::class, 'sardar_id')->withoutGlobalScope('business');
    }

    /** The season, by its operation. */
    public function season(): BelongsTo
    {
        return $this->belongsTo(BrickSeason::class, 'operation_id', 'operation_id')->withoutGlobalScope('business');
    }

    public function workLabel(?string $locale = null): string
    {
        return (string) __('brick_sardars.options.works.'.$this->work, [], $locale);
    }

    public function auditLabel(): string
    {
        return $this->sardar?->party?->name.', '.$this->workLabel('bn');
    }
}
