<?php

namespace App\Modules\ConProjects\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M45.01 How much of the work of a project is done, in percent, on a day. Written only by Support\Progress. Added by hand (batch 28). */
class ConProgress extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'con_progress';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['on_day' => 'date:Y-m-d', 'percent' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ConProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
