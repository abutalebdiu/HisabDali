<?php

namespace App\Modules\ChamberSerials\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M76.01 One SMS on one serial. Without mobile, name and text. Written by Support\SerialSms only. Added by hand (batch 44). */
class ChamberMessage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** The number, when it is given. */
    public const GIVEN = 'given';

    /** Only a few are before him. */
    public const NEAR = 'near';

    /** The evening before a booked visit. */
    public const BEFORE = 'before';

    public const KINDS = [self::GIVEN, self::NEAR, self::BEFORE];

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $table = 'chamber_messages';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['by_itself' => 'boolean'];
    }

    public function serial(): BelongsTo
    {
        return $this->belongsTo(ChamberSerial::class, 'serial_id')->withoutGlobalScope('business');
    }
}
