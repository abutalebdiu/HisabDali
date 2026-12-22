<?php

namespace App\Modules\Instalments\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M13.10 A change of the rest of a plan: terms before and after, why and by whom. Added by hand (batch 21). */
class InstalmentChange extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'instalment_changes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
