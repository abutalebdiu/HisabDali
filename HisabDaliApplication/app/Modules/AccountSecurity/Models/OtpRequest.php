<?php

namespace App\Modules\AccountSecurity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M01.01 One SMS with a code, or one security notice: when and whether it went, never what it said. Added by hand (batch 19). */
class OtpRequest extends Model
{
    use HasUuids;

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const CODE = 'code';

    public const NOTICE = 'notice';

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'segments' => 'integer'];
    }
}
