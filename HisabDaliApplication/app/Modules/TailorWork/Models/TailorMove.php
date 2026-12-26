<?php

namespace App\Modules\TailorWork\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M62.03 One step of one piece. Written by App\Modules\TailorWork\Support\Work. Added by hand (batch 37). */
class TailorMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['made_at' => 'immutable_datetime', 'undone_at' => 'immutable_datetime'];
    }

    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by');
    }
}
