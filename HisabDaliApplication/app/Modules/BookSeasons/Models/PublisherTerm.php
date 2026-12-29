<?php

namespace App\Modules\BookSeasons\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M66.04 On what terms a publisher or supplier takes books back, as the shop typed it. Added by hand (batch 40): written by App\Modules\BookSeasons\Support\Terms only. */
class PublisherTerm extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['return_days' => 'integer', 'most_percent_bp' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function auditLabel(): string
    {
        return (string) $this->party?->name;
    }
}
