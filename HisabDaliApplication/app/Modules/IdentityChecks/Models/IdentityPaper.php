<?php

namespace App\Modules\IdentityChecks\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M80.13 One picture of a check: the NID front and back, and the person holding it. The file is encrypted; read it only through IdentityPapers. Added by hand (batch 22). */
class IdentityPaper extends Model
{
    use HasUuids;

    public const KINDS = ['front', 'back', 'selfie'];

    public const UPDATED_AT = null;

    protected $table = 'identity_papers';

    protected $guarded = ['*'];

    protected $hidden = ['file_path'];
}
