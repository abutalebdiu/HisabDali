<?php

namespace App\Modules\BakeBatches\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\BakeRecipes\Models\BakeRecipe;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M67.02 One good made on a day. What went into it stands on the lines of its voucher (bake_run). Written only by Support\Batches. Added by hand (batch 40). */
class BakeBatch extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DONE = 'done';

    public const UNDONE = 'undone';

    protected $table = 'bake_batches';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(BakeRecipe::class, 'recipe_id')->withoutGlobalScope('business');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'maker_party_id')->withoutGlobalScope('business');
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

    public function auditType(): string
    {
        return 'bake_batch';
    }

    public function auditLabel(): string
    {
        return (string) $this->item?->name;
    }
}
