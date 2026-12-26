<?php

namespace App\Modules\Livestock\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M30.02 One thing that happened to an animal, a batch or a pond. Written
 * only by Records and Heads; a wrong one is cancelled with a reason, never
 * deleted. Added by hand (batch 25).
 */
class LivestockRecord extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Kinds that change how many there are (birth only in a group). */
    public const IN = 'in';

    public const OUT = 'out';

    public const DEATH = 'death';

    public const COUNT = 'count';

    /** Kinds the farmer writes on the record form. */
    public const WRITTEN = ['feed', 'treatment', 'vaccine', 'worming', 'weight', 'death', 'birth', 'breeding', 'milk', 'eggs', 'drink', 'water', 'note'];

    protected $table = 'livestock_records';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected $attributes = ['details' => '{}', 'heads' => 0];

    protected function casts(): array
    {
        return [
            'done_on' => 'date:Y-m-d', 'next_on' => 'date:Y-m-d', 'wait_until' => 'date:Y-m-d', 'heads' => 'integer', 'qty' => 'float', 'cost_paisa' => 'integer',
            'details' => JsonObject::class, 'cancelled_at' => 'datetime', 'next_dropped_at' => 'datetime',
        ];
    }

    public function unitRow(): BelongsTo
    {
        return $this->belongsTo(LivestockUnit::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(LivestockBatch::class, 'livestock_batch_id')->withoutGlobalScope('business');
    }

    public function batchKind(): BelongsTo
    {
        return $this->belongsTo(LivestockBatchKind::class, 'livestock_batch_kind_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('livestock_records.cancelled_at');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function detail(string $key, mixed $default = null): mixed
    {
        return data_get($this->details ?? [], $key, $default);
    }

    public function auditType(): string
    {
        return 'livestock_record';
    }

    public function auditLabel(): string
    {
        return (string) __('livestock.records.'.$this->kind).' '.$this->done_on?->toDateString();
    }
}
