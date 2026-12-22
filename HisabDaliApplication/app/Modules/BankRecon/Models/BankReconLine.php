<?php

namespace App\Modules\BankRecon\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M13.16 One line of a statement: plus = money came in, minus = money went out. Added by hand (batch 15). */
class BankReconLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'bank_recon_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'happened_on' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'balance_paisa' => 'integer', 'is_double' => 'boolean'];
    }

    public function recon(): BelongsTo
    {
        return $this->belongsTo(BankRecon::class, 'bank_recon_id')->withoutGlobalScope('business');
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(BankReconMatch::class, 'bank_recon_match_id')->withoutGlobalScope('business');
    }

    public function isMatched(): bool
    {
        return $this->bank_recon_match_id !== null;
    }

    /** What the statement says of it, with the reference when it has its own. */
    public function text(): string
    {
        return implode(' · ', array_filter([$this->details, $this->ref])) ?: '-';
    }
}
