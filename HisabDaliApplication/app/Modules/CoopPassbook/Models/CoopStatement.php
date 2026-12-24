<?php

namespace App\Modules\CoopPassbook\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M49.04 One SMS with the account of one member. Written by Support\Statements only. Added by hand (batch 30). */
class CoopStatement extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $table = 'coop_statements';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'monthly' => 'boolean'];
    }
}
