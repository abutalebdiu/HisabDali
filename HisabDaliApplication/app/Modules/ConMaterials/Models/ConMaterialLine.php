<?php

namespace App\Modules\ConMaterials\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M45.04 One item on a paper of materials. Written only by Support\Materials. Added by hand (batch 28). */
class ConMaterialLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const MOVED = 'moved';

    public const USE = 'use';

    public const LOSS = 'loss';

    public const SAME = 'same';

    protected $table = 'con_material_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'qty_base' => 'decimal:3', 'book_base' => 'decimal:3', 'counted_base' => 'decimal:3', 'cost_paisa' => 'integer', 'line_no' => 'integer'];
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(ConMaterialPaper::class, 'paper_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
