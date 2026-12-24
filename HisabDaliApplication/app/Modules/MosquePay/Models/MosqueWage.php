<?php

namespace App\Modules\MosquePay\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M48.03 The pay of one person for one month; it stands while its voucher stands. Written only by Support\Wages. Added by hand (batch 30). */
class MosqueWage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mosque_wages';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['days' => 'integer', 'of_days' => 'integer', 'pay_paisa' => 'integer', 'add_paisa' => 'integer', 'less_paisa' => 'integer', 'total_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(MosqueStaff::class, 'staff_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** Only those whose voucher was not taken back. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('undone_at'));
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }

    public function isPart(): bool
    {
        return $this->days < $this->of_days;
    }

    public function auditType(): string
    {
        return 'mosque_wage';
    }

    public function auditLabel(): string
    {
        return (string) $this->staff?->name();
    }
}
