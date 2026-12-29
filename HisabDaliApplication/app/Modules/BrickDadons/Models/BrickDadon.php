<?php

namespace App\Modules\BrickDadons\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\Loans\Models\Loan;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M72.03 Money given ahead once: which loan of M13.05 it is, for which season and whom. Day, sum and what is left are read from the loan. Written by App\Modules\BrickDadons\Support\Dadons only. Added by hand (batch 42). */
class BrickDadon extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['contract' => 'boolean'];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    /** The season, by its operation. */
    public function season(): BelongsTo
    {
        return $this->belongsTo(BrickSeason::class, 'operation_id', 'operation_id')->withoutGlobalScope('business');
    }

    /** False when the money was written by mistake and taken back: then it never was. */
    public function stands(): bool
    {
        return $this->loan?->firstVoucher?->isPosted() ?? false;
    }

    /** Who was given money ahead is not for everybody who reads the change log: the number only. */
    public function auditLabel(): string
    {
        return (string) $this->loan?->code;
    }
}
