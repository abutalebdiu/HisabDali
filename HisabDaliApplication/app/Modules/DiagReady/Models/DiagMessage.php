<?php

namespace App\Modules\DiagReady\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\DiagBills\Models\DiagBill;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M77.05 One SMS on the papers of one bill. Without mobile, name, test and text. Written by Support\PaperSms only. Added by hand (batch 45). */
class DiagMessage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** All papers of the bill are ready. */
    public const READY = 'ready';

    /** Some of them: by hand only. */
    public const PART = 'part';

    /** Ready since some days and not collected. */
    public const AGAIN = 'again';

    public const KINDS = [self::READY, self::PART, self::AGAIN];

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $table = 'diag_messages';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['by_itself' => 'boolean'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(DiagBill::class, 'bill_id')->withoutGlobalScope('business');
    }
}
