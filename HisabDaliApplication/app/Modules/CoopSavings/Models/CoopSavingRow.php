<?php

namespace App\Modules\CoopSavings\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M49.02 What moved for one member and one kind of saving; it stands while its voucher stands. Written only by Support\Collect and Support\PayBacks. Added by hand (batch 30). */
class CoopSavingRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'coop_saving_rows';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date', 'fined_until' => 'date', 'loose' => 'boolean', 'saving_paisa' => 'integer', 'fine_paisa' => 'integer', 'fine_asked_paisa' => 'integer'];
    }

    public const IN = 'in';

    public const OLD = 'old';

    public const OUT = 'out';

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function stands(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(CoopSavingSheet::class, 'sheet_id')->withoutGlobalScope('business');
    }

    /** Only those whose voucher was not taken back. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('vouchers')->whereColumn('vouchers.id', 'coop_saving_rows.voucher_id')->where('vouchers.status', Voucher::POSTED));
    }

    public function auditType(): string
    {
        return 'coop_saving_row';
    }

    public function auditLabel(): string
    {
        return (string) $this->party?->name;
    }
}
