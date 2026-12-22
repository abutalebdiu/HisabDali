<?php

namespace App\Modules\BankRecon\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\JournalLine;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M13.16 Statement lines and ledger lines that are the same money; their sums are equal. Added by hand (batch 15). */
class BankReconMatch extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SUGGESTED = 'suggested';

    public const HAND = 'hand';

    public const MADE = 'made';

    protected $table = 'bank_recon_matches';

    protected $guarded = ['*'];

    public function lines(): HasMany
    {
        return $this->hasMany(BankReconLine::class, 'bank_recon_match_id')->withoutGlobalScope('business')->orderBy('happened_on')->orderBy('line_no');
    }

    public function ledgerLines(): BelongsToMany
    {
        return $this->belongsToMany(JournalLine::class, 'bank_recon_match_entries', 'bank_recon_match_id', 'ledger_line_id')->withoutGlobalScope('business');
    }
}
