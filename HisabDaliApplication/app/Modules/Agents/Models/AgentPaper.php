<?php

namespace App\Modules\Agents\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M19.05 One private picture of an agent; the file is encrypted, read it only through AgentPapers. Added by hand (batch 17). */
class AgentPaper extends Model
{
    use HasUuids;

    public const KINDS = ['photo', 'nid_front', 'nid_back'];

    public const UPDATED_AT = null;

    protected $table = 'agent_papers';

    protected $guarded = ['*'];

    protected $hidden = ['file_path'];
}
