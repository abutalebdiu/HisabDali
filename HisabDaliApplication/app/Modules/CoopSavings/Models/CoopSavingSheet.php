<?php

namespace App\Modules\CoopSavings\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M49.02 One press of the sheet: a collection (kind collect), or savings from before HisabDali (kind old). Written only by Support\Collect. Added by hand (batch 30). */
class CoopSavingSheet extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'coop_saving_sheets';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date', 'counted_paisa' => 'integer'];
    }

    public const COLLECT = 'collect';

    public const OLD = 'old';

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(CoopSavingRow::class, 'sheet_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function auditType(): string
    {
        return 'coop_saving_sheet';
    }

    public function auditLabel(): string
    {
        return $this->day->toDateString();
    }
}
