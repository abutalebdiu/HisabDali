<?php

namespace App\Modules\DairyCosts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Livestock\Models\LivestockRecord;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M58.04 One feed for several cows, as it was typed. It stands as long as its
 * records stand. Written only by Support\Feedings. Added by hand (batch 35).
 */
class DairyFeeding extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const WHO = ['all', 'milking', 'chosen'];

    /** All of one lot of a fattening farm (batch 36). */
    public const LOT = 'lot';

    protected $table = 'dairy_feedings';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['done_on' => 'date:Y-m-d', 'qty' => 'float', 'paid_paisa' => 'integer', 'shares' => 'array', 'alike' => 'boolean', 'by_weight' => 'boolean'];
    }

    /** What each cow got; the same form_key, and only of the open business. */
    public function records(): HasMany
    {
        return $this->hasMany(LivestockRecord::class, 'form_key', 'form_key')->where('kind', 'feed')->whereNull('cancelled_at')->orderBy('line_no');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function auditType(): string
    {
        return 'dairy_feeding';
    }

    public function auditLabel(): string
    {
        return $this->name.' '.$this->done_on?->toDateString();
    }
}
