<?php

namespace App\Modules\ConLabour\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M45.03 An advance given to a worker or gang leader, taken off his wages, or come back in money. Written only by Support\WorkerAdvances; what is left is read from the ledger (1110). Added by hand (batch 29). */
class ConLabourAdvance extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const GIVEN = 'given';

    public const TAKEN = 'taken';

    public const BACK = 'back';

    protected $table = 'con_labour_advances';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ConProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }
}
