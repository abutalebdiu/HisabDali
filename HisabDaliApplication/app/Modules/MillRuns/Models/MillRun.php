<?php

namespace App\Modules\MillRuns\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M61.01 Paddy that was dried or milled on a day, or is planned to be. What came out stands on the lines of its voucher. Written only by Support\Runs. Added by hand (batch 37). */
class MillRun extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DRY = 'dry';

    public const MILL = 'mill';

    public const KINDS = [self::DRY, self::MILL];

    /** How it was done, in words of the language file; nothing is reckoned with it. */
    public const WAYS = [self::DRY => ['sun', 'machine'], self::MILL => ['parboiled', 'raw']];

    public const PLANNED = 'planned';

    public const DONE = 'done';

    public const UNDONE = 'undone';

    /** Planned and then not done. */
    public const DROPPED = 'dropped';

    protected $table = 'mill_runs';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'days' => 'integer', 'undone_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDone(): bool
    {
        return $this->state === self::DONE;
    }

    public function isPlanned(): bool
    {
        return $this->state === self::PLANNED;
    }

    public function auditType(): string
    {
        return 'mill_run';
    }

    public function auditLabel(): string
    {
        return (string) $this->operation?->code;
    }
}
