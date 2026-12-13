<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M02.03 One permission key given to one role. */
class RolePermission extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['role_id', 'permission'];
}
