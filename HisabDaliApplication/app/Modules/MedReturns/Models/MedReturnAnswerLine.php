<?php

namespace App\Modules\MedReturns\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M83.04 What an answer meant for one line of the paper. Written only by Support\Returns. Added by hand (batch 46). */
class MedReturnAnswerLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const HOW = ['money', 'goods', 'lost', 'back'];

    protected $table = 'med_return_answer_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['cost_paisa' => 'integer', 'came_paisa' => 'integer', 'came_expires_on' => 'date:Y-m-d'];
    }

    public function answer(): BelongsTo
    {
        return $this->belongsTo(MedReturnAnswer::class)->withoutGlobalScope('business');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(MedReturnLine::class)->withoutGlobalScope('business');
    }
}
