<?php

namespace App\Modules\FarmKnowledge\Models;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M27.03 "Something is wrong here", told by a farmer about an entry. Written by Support\Reports. Added by hand (batch 25). */
class KnowledgeReport extends Model
{
    use HasUuids;

    public const NEW = 'new';

    public const DONE = 'done';

    protected $table = 'farm_knowledge_reports';

    protected $guarded = ['*'];

    protected $casts = ['done_at' => 'datetime'];

    public function entry(): BelongsTo
    {
        return $this->belongsTo(KnowledgeEntry::class, 'entry_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function doer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }
}
