<?php

namespace App\Modules\VetVaccines\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M78.03 One owner told of one vaccine day, by SMS or by a person. The words and the number of an SMS are in sms_messages. Written only by Support\VaccineSms. Added by hand (batch 45). */
class VetMessage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** By a person: called, or a message from the own phone. */
    public const TOLD = 'told';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    /** No SMS went out: the owner stays in the list. */
    public const FAILED = 'failed';

    protected $table = 'vet_messages';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'day' => 'date:Y-m-d', 'animals' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }
}
