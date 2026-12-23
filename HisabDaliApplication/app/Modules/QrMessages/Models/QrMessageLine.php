<?php

namespace App\Modules\QrMessages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M35.04 What one side wrote; only added, by QrMessages. Who of the business wrote is never on the sender's page. Added by hand (batch 23). */
class QrMessageLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const UPDATED_AT = null;

    public const SENDER = 'sender';

    public const OWNER = 'owner';

    protected $table = 'qr_message_lines';

    protected $guarded = ['*'];

    protected $hidden = ['photo_path'];

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'warnings' => 'array'];
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by');
    }
}
