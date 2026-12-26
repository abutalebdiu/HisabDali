<?php

namespace App\Modules\TailorWages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M62.04 One reckoning of one tailor up to a day, with its voucher tailor_wage. Written by App\Modules\TailorWages\Support\Reckon. Added by hand (batch 38). */
class TailorWageRun extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d', 'pieces' => 'integer', 'pieces_paisa' => 'integer', 'hand_paisa' => 'integer', 'total_paisa' => 'integer', 'undone_at' => 'immutable_datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(TailorWageLine::class, 'run_id')->withoutGlobalScope('business')->orderBy('kind', 'desc')->orderBy('done_on')->orderBy('tag');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('tailor_wage_runs.undone_at');
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }

    /** "১৯-১২-২০২৬ – ২৪-১২-২০২৬" */
    public function days(): string
    {
        return $this->from_on->equalTo($this->to_on) ? Display::date($this->to_on) : Display::date($this->from_on).' – '.Display::date($this->to_on);
    }

    public function auditLabel(): string
    {
        return $this->party?->name.', '.$this->to_on->format('d-m-Y');
    }
}
