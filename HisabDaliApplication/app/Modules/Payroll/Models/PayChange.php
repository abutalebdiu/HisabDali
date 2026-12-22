<?php

namespace App\Modules\Payroll\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.05 More or less money by hand on one line of a run, with why; taken away it stays as history. Written only by PayRuns. Added by hand (batch 19). */
class PayChange extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['plus', 'minus', 'fine'];

    protected $table = 'pay_changes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'removed_at' => 'datetime'];
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
