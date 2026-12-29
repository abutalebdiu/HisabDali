<?php

namespace App\Modules\EduPay\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\EduBatches\Models\EduTeacher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M74.04 What one teacher earned in a month; it stands while its voucher stands. Written only by Support\Slips. Added by hand (batch 44). */
class EduPaySlip extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** What a sum by hand is for. */
    public const MORE = ['festival', 'extra_work', 'travel', 'before', 'other'];

    public const LESS = ['agreed', 'before', 'other'];

    protected $table = 'edu_pay_slips';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['until_on' => 'date:Y-m-d', 'lines_paisa' => 'integer', 'more_paisa' => 'integer', 'less_paisa' => 'integer', 'total_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(EduTeacher::class, 'teacher_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(EduPayLine::class, 'slip_id')->withoutGlobalScope('business');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('undone_at'));
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }

    public function auditType(): string
    {
        return 'edu_pay_slip';
    }

    public function auditLabel(): string
    {
        return (string) $this->teacher?->name();
    }
}
