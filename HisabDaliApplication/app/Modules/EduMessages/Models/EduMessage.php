<?php

namespace App\Modules\EduMessages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M73.03 One SMS to one guardian: what is owed, or a receipt. Without sum, name and text. Written by Support\GuardianSms only. Added by hand (batch 43). */
class EduMessage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DUES = 'dues';

    public const RECEIPT = 'receipt';

    /** Batch 44 (M74.03): was not in a lesson. */
    public const ABSENT = 'absent';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $table = 'edu_messages';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'by_itself' => 'boolean', 'students' => 'array'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }
}
