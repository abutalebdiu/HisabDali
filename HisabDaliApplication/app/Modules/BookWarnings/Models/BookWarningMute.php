<?php

namespace App\Modules\BookWarnings\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M36.06 "Tell me no more of this until then." Written only by BookWarnings\Support\Warnings. Added by hand (batch 24). */
class BookWarningMute extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'book_warning_mutes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['until' => 'date:Y-m-d'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
